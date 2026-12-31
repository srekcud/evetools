<?php

declare(strict_types=1);

use App\Kernel;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

const DEFAULT_PASSES = 4;
const DEFAULT_PERIOD_MILLISECONDS = 1.0;
const DEFAULT_READS = ['bom', 'place-actions', 'sourcing-decisions'];
const TOKEN_LIFETIME_SECONDS = 1800;
const IDENTIFIER_PREFIX_PATTERN = '/^[0-9a-fA-F][0-9a-fA-F-]{7,}$/';
const SQL_TEXT_LIMIT = 600;
const SQL_ROWS_KEPT = 200;
const NANOSECONDS_PER_MILLISECOND = 1_000_000;
const BYTES_PER_MEBIBYTE = 1_048_576;
const READ_PATHS = [
    'bom' => '/api/industry/projects/{project}/bom',
    'place-actions' => '/api/industry/projects/{project}/place-actions',
    'sourcing-decisions' => '/api/industry/projects/{project}/sourcing-decisions',
    'station-quantities' => '/api/industry/projects/{project}/station-quantities',
    'work-stations' => '/api/industry/projects/{project}/work-stations',
    'place-actions-all' => '/api/industry/place-actions',
    'overview' => '/api/industry/projects/overview',
    'slots' => '/api/industry/slots',
];
const HOSTS_THAT_MUST_BE_BLOCKED = ['login.eveonline.com', 'esi.evetech.net'];
const READS_WITHOUT_PROJECT = ['place-actions-all', 'overview', 'slots'];

final class StatementRecorder
{
    private static array $constructed = [];
    private static array $executed = [];

    public static function reset(): void
    {
        self::$constructed = [];
        self::$executed = [];
    }

    public static function constructed(string $sql): void
    {
        self::$constructed[$sql] = (self::$constructed[$sql] ?? 0) + 1;
    }

    public static function executed(string $sql, int $nanoseconds): void
    {
        $entry = self::$executed[$sql] ?? ['calls' => 0, 'nanoseconds' => 0];
        self::$executed[$sql] = ['calls' => $entry['calls'] + 1, 'nanoseconds' => $entry['nanoseconds'] + $nanoseconds];
    }

    public static function rows(): array
    {
        $rows = [];
        foreach (array_unique([...array_keys(self::$constructed), ...array_keys(self::$executed)]) as $sql) {
            $executed = self::$executed[$sql] ?? ['calls' => 0, 'nanoseconds' => 0];
            $rows[] = [
                'calls' => max($executed['calls'], self::$constructed[$sql] ?? 0),
                'milliseconds' => $executed['nanoseconds'] / NANOSECONDS_PER_MILLISECOND,
                'sql' => $sql,
            ];
        }
        usort($rows, static fn (array $left, array $right): int => $right['milliseconds'] <=> $left['milliseconds'] ?: $right['calls'] <=> $left['calls']);

        return array_slice($rows, 0, SQL_ROWS_KEPT);
    }
}

final class RecordedStatement extends PDOStatement
{
    protected function __construct()
    {
        StatementRecorder::constructed($this->queryString);
    }

    public function execute(?array $params = null): bool
    {
        $startedAt = hrtime(true);
        try {
            return parent::execute($params);
        } finally {
            StatementRecorder::executed($this->queryString, hrtime(true) - $startedAt);
        }
    }
}

final readonly class Options
{
    public function __construct(
        public string $command,
        public array $projectSelectors,
        public array $reads,
        public int $passes,
        public float $periodMilliseconds,
        public string $outputDirectory,
        public ?int $eveCharacterId,
        public bool $speedscope,
        public string $accept,
    ) {
    }

    public static function fromArguments(array $arguments): self
    {
        $command = $arguments[0] ?? 'check';
        $values = [];
        foreach (array_slice($arguments, 1) as $argument) {
            if (!preg_match('/^--([a-z-]+)(?:=(.*))?$/', $argument, $matches)) {
                throw new InvalidArgumentException(sprintf('Unreadable argument "%s", expected --name=value', $argument));
            }
            $values[$matches[1]] = 'project' === $matches[1] && isset($values['project'])
                ? $values['project'].','.($matches[2] ?? '1')
                : ($matches[2] ?? '1');
        }

        $reads = self::splitList($values['reads'] ?? implode(',', DEFAULT_READS));
        foreach ($reads as $read) {
            if (!isset(READ_PATHS[$read])) {
                throw new InvalidArgumentException(sprintf('Unknown read "%s", expected one of: %s', $read, implode(', ', array_keys(READ_PATHS))));
            }
        }

        return new self(
            $command,
            self::splitList($values['project'] ?? ''),
            $reads,
            max(1, (int) ($values['passes'] ?? DEFAULT_PASSES)),
            max(0.1, (float) ($values['period-ms'] ?? DEFAULT_PERIOD_MILLISECONDS)),
            rtrim($values['out'] ?? '/out', '/'),
            isset($values['eve-character-id']) ? (int) $values['eve-character-id'] : null,
            isset($values['speedscope']),
            $values['accept'] ?? '',
        );
    }

    private static function splitList(string $value): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn (string $item): bool => '' !== $item));
    }
}

function assertExternalHostsBlocked(): void
{
    foreach (HOSTS_THAT_MUST_BE_BLOCKED as $host) {
        $address = gethostbyname($host);
        if (!str_starts_with($address, '127.')) {
            throw new RuntimeException(sprintf('%s resolves to %s: the container can reach the outside, nothing was started.', $host, $address));
        }
    }
}

function environmentValue(string $name): string
{
    $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

    return \is_string($value) ? $value : '';
}

function bootKernel(): Kernel
{
    $_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '0';
    $environment = '' !== environmentValue('APP_ENV') ? environmentValue('APP_ENV') : 'prod';
    $kernel = new Kernel($environment, false);
    $kernel->boot();

    return $kernel;
}

function connectionOf(Kernel $kernel): Connection
{
    $connection = $kernel->getContainer()->get('doctrine')->getConnection();
    $connection->getNativeConnection()->setAttribute(PDO::ATTR_STATEMENT_CLASS, [RecordedStatement::class]);

    return $connection;
}

function assertReadOnlySession(Connection $connection): void
{
    foreach (['default_transaction_read_only', 'transaction_read_only'] as $setting) {
        $value = $connection->fetchOne(sprintf('SHOW %s', $setting));
        if ('on' !== $value) {
            throw new RuntimeException(sprintf('The database session is not read only (%s=%s): PGOPTIONS did not reach the connection, nothing was profiled.', $setting, (string) $value));
        }
    }
}

function resolveUserId(Connection $connection, ?int $eveCharacterId): string
{
    if (null === $eveCharacterId) {
        $listed = array_values(array_filter(array_map(trim(...), explode(',', environmentValue('ADMIN_CHARACTER_IDS'))), ctype_digit(...)));
        if ([] === $listed) {
            throw new RuntimeException('No --eve-character-id given and ADMIN_CHARACTER_IDS is empty in the container.');
        }
        $eveCharacterId = (int) $listed[0];
    }

    $userId = $connection->fetchOne(
        'SELECT u.id FROM users u JOIN characters c ON c.id = u.main_character_id WHERE c.eve_character_id = :eve_character_id',
        ['eve_character_id' => $eveCharacterId],
    );
    if (!\is_string($userId)) {
        throw new RuntimeException(sprintf('No user has the main character %d.', $eveCharacterId));
    }

    return $userId;
}

function projectsOf(Connection $connection, string $userId): array
{
    $rows = $connection->fetchAllAssociative(
        'SELECT p.id, COALESCE(p.name, \'\') AS name, p.status, count(l.id) AS bom_lines
        FROM industry_projects p
        LEFT JOIN industry_project_bom_lines l ON l.project_id = p.id
        WHERE p.owner_id = :owner
        GROUP BY p.id, p.name, p.status
        ORDER BY bom_lines DESC, p.name',
        ['owner' => $userId],
    );

    return array_map(static fn (array $row): array => [
        'id' => (string) $row['id'],
        'name' => (string) $row['name'],
        'status' => (string) $row['status'],
        'bom_lines' => (int) $row['bom_lines'],
    ], $rows);
}

function selectProjects(array $projects, array $selectors): array
{
    $selected = [];
    foreach ($selectors as $selector) {
        $matches = array_values(array_filter(
            $projects,
            static fn (array $project): bool => 1 === preg_match(IDENTIFIER_PREFIX_PATTERN, $selector)
                ? str_starts_with($project['id'], strtolower($selector))
                : str_contains(mb_strtolower($project['name']), mb_strtolower($selector)),
        ));
        if (1 !== \count($matches)) {
            throw new RuntimeException(sprintf('Selector "%s" matches %d projects of the user, use an id from the "projects" command.', $selector, \count($matches)));
        }
        $selected[$matches[0]['id']] = $matches[0];
    }

    return array_values($selected);
}

function issueToken(Kernel $kernel, string $userId): string
{
    $application = new Application($kernel);
    $application->setAutoExit(false);
    $output = new BufferedOutput();
    $status = $application->run(new ArrayInput([
        'command' => 'lexik:jwt:generate-token',
        'username' => $userId,
        '--ttl' => TOKEN_LIFETIME_SECONDS,
        '--no-interaction' => true,
    ]), $output);
    $token = trim($output->fetch());
    if (0 !== $status || !preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $token)) {
        throw new RuntimeException('The JWT could not be generated: check the config/jwt mount and JWT_PASSPHRASE.');
    }

    return $token;
}

function performRead(Kernel $kernel, string $token, string $path, string $accept): array
{
    $server = [
        'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        'HTTP_HOST' => parse_url(environmentValue('DEFAULT_URI'), PHP_URL_HOST) ?: 'localhost',
        'HTTPS' => 'on',
    ];
    if ('' !== $accept) {
        $server['HTTP_ACCEPT'] = $accept;
    }
    $request = Request::create($path, 'GET', [], [], [], $server);

    $startedAt = hrtime(true);
    $response = $kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, true);
    $content = (string) $response->getContent();
    $kernel->terminate($request, $response);
    $wallMilliseconds = (hrtime(true) - $startedAt) / NANOSECONDS_PER_MILLISECOND;

    return [
        'status' => $response->getStatusCode(),
        'bytes' => \strlen($content),
        'wallMilliseconds' => round($wallMilliseconds, 1),
        'serverTiming' => (string) $response->headers->get('Server-Timing', ''),
        'contentType' => (string) $response->headers->get('Content-Type', ''),
    ];
}

function statementText(string $sql): string
{
    $collapsed = (string) preg_replace('/\s+/', ' ', $sql);

    return (string) preg_replace('/^SELECT .*? FROM /', 'SELECT ... FROM ', $collapsed);
}

function readPath(string $read, ?string $projectId): string
{
    return str_replace('{project}', $projectId ?? '', READ_PATHS[$read]);
}

function line(string $message): void
{
    fwrite(STDOUT, $message."\n");
}

function runCheck(Kernel $kernel, Connection $connection, Options $options): void
{
    assertReadOnlySession($connection);
    $userId = resolveUserId($connection, $options->eveCharacterId);
    $projects = projectsOf($connection, $userId);
    $token = issueToken($kernel, $userId);
    $answer = performRead($kernel, $token, '/api/me', $options->accept);

    line('php='.PHP_VERSION);
    line('excimer='.(phpversion('excimer') ?: 'MISSING'));
    line('opcache_cli='.ini_get('opcache.enable_cli'));
    line('apcu_cli='.ini_get('apc.enable_cli'));
    line('jit='.ini_get('opcache.jit'));
    line('database='.$connection->fetchOne('SELECT current_database()'));
    line('server_version='.$connection->fetchOne('SHOW server_version'));
    line('default_transaction_read_only='.$connection->fetchOne('SHOW default_transaction_read_only'));
    line('statement_timeout='.$connection->fetchOne('SHOW statement_timeout'));
    line('application_name='.$connection->fetchOne('SHOW application_name'));
    line('backend_pid='.$connection->fetchOne('SELECT pg_backend_pid()'));
    line('projects_of_user='.\count($projects));
    line('api_me_status='.$answer['status']);
    line('api_me_server_timing='.('' === $answer['serverTiming'] ? 'ABSENT (user is not an admin)' : 'present'));

    if (!\extension_loaded('excimer') || 200 !== $answer['status']) {
        throw new RuntimeException('Check failed: Excimer must be loaded and GET /api/me must answer 200.');
    }
}

function runProjects(Connection $connection, Options $options): void
{
    assertReadOnlySession($connection);
    $projects = projectsOf($connection, resolveUserId($connection, $options->eveCharacterId));
    line("id\tstatus\tbom_lines\tname");
    foreach ($projects as $project) {
        line(sprintf("%s\t%s\t%d\t%s", $project['id'], $project['status'], $project['bom_lines'], '' === $project['name'] ? '(unnamed)' : $project['name']));
    }
}

function runProfile(Kernel $kernel, Connection $connection, Options $options): void
{
    if (!\extension_loaded('excimer')) {
        throw new RuntimeException('The excimer extension is not loaded.');
    }
    assertReadOnlySession($connection);
    $userId = resolveUserId($connection, $options->eveCharacterId);
    $needsProject = array_values(array_filter($options->reads, static fn (string $read): bool => !\in_array($read, READS_WITHOUT_PROJECT, true)));
    $projects = [] === $options->projectSelectors ? [] : selectProjects(projectsOf($connection, $userId), $options->projectSelectors);
    if ([] !== $needsProject && [] === $projects) {
        throw new RuntimeException('Give --project=<id or name fragment> for reads that belong to a project.');
    }
    if (!is_dir($options->outputDirectory) && !mkdir($options->outputDirectory, 0o755, true)) {
        throw new RuntimeException(sprintf('Cannot create %s.', $options->outputDirectory));
    }
    $token = issueToken($kernel, $userId);

    $targets = [];
    foreach ($options->reads as $read) {
        if (\in_array($read, READS_WITHOUT_PROJECT, true)) {
            $targets[] = ['read' => $read, 'projectId' => null, 'projectName' => '', 'slug' => 'all'];
            continue;
        }
        foreach ($projects as $project) {
            $targets[] = ['read' => $read, 'projectId' => $project['id'], 'projectName' => $project['name'], 'slug' => substr($project['id'], 0, 8)];
        }
    }

    $summaryFile = $options->outputDirectory.'/reads.jsonl';
    for ($pass = 0; $pass < $options->passes; ++$pass) {
        foreach ($targets as $target) {
            $path = readPath($target['read'], $target['projectId']);
            $stem = sprintf('%s.%s.pass%d', $target['slug'], $target['read'], $pass);

            StatementRecorder::reset();
            memory_reset_peak_usage();
            $profiler = new ExcimerProfiler();
            $profiler->setPeriod($options->periodMilliseconds / 1000);
            $profiler->setEventType(EXCIMER_REAL);
            $profiler->start();
            try {
                $answer = performRead($kernel, $token, $path, $options->accept);
            } finally {
                $profiler->stop();
            }
            $log = $profiler->getLog();
            $events = 0;
            foreach ($log as $entry) {
                $events += $entry->getEventCount();
            }

            file_put_contents($options->outputDirectory.'/'.$stem.'.collapsed', $log->formatCollapsed());
            if ($options->speedscope) {
                file_put_contents($options->outputDirectory.'/'.$stem.'.speedscope.json', json_encode($log->getSpeedscopeData(), JSON_THROW_ON_ERROR));
            }
            $sql = '';
            foreach (StatementRecorder::rows() as $row) {
                $sql .= sprintf("%d\t%.2f\t%s\n", $row['calls'], $row['milliseconds'], substr(statementText($row['sql']), 0, SQL_TEXT_LIMIT));
            }
            file_put_contents($options->outputDirectory.'/'.$stem.'.sql.tsv', $sql);

            $summary = [
                'project' => $target['slug'],
                'projectId' => $target['projectId'],
                'projectName' => $target['projectName'],
                'read' => $target['read'],
                'pass' => $pass,
                'path' => $path,
                'periodMilliseconds' => $options->periodMilliseconds,
                'samples' => $events,
                'peakMemoryMebibytes' => round(memory_get_peak_usage(true) / BYTES_PER_MEBIBYTE, 1),
            ] + $answer;
            file_put_contents($summaryFile, json_encode($summary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND);

            line(sprintf('project=%s read=%s pass=%d status=%d wall=%.1fms bytes=%d samples=%d', $target['slug'], $target['read'], $pass, $answer['status'], $answer['wallMilliseconds'], $answer['bytes'], $events));
        }
    }
    line('done: '.$options->outputDirectory);
}

try {
    assertExternalHostsBlocked();
    $projectDirectory = '' !== environmentValue('PROFILE_PROJECT_DIR') ? environmentValue('PROFILE_PROJECT_DIR') : (string) getcwd();
    require $projectDirectory.'/vendor/autoload.php';

    $options = Options::fromArguments(\array_slice($argv, 1));
    $kernel = bootKernel();
    $connection = connectionOf($kernel);

    match ($options->command) {
        'check' => runCheck($kernel, $connection, $options),
        'projects' => runProjects($connection, $options),
        'profile' => runProfile($kernel, $connection, $options),
        default => throw new InvalidArgumentException(sprintf('Unknown command "%s", expected check, projects or profile.', $options->command)),
    };
} catch (Throwable $error) {
    fwrite(STDERR, 'error: '.$error->getMessage()."\n");
    exit(1);
}
