<?php

declare(strict_types=1);

namespace App\Service\Demo\FakeEsi;

use App\Service\Demo\DemoAccounts;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

final class FakeEsiHttpClient implements HttpClientInterface
{
    private const int HTTP_OK = 200;
    private const int HTTP_NOT_FOUND = 404;
    private const string VERSION_PREFIX = '/latest';
    private const string RELATIVE_DATE_PREFIX = '@';
    private const string ESI_DATE_FORMAT = 'Y-m-d\TH:i:s\Z';
    private const array FIXTURE_BY_ROUTE = [
        '#^/characters/(\d+)/wallet/$#' => 'wallet',
        '#^/characters/(\d+)/skillqueue/$#' => 'skillqueue',
        '#^/characters/(\d+)/location/$#' => 'location',
        '#^/characters/(\d+)/online/$#' => 'online',
        '#^/characters/(\d+)/contracts/$#' => 'contracts',
        '#^/characters/(\d+)/contracts/(\d+)/items/$#' => 'contract-items',
        '#^/characters/(\d+)/roles/$#' => 'roles',
        '#^/corporations/(\d+)/structures/$#' => 'structures',
        '#^/corporations/(\d+)/divisions/$#' => 'divisions',
    ];

    public function __construct(
        private HttpClientInterface $inner,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly bool $enabled,
    ) {
    }

    /**
     * @param array<mixed> $options
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        if (!$this->enabled || !$this->isDemoRequest($options)) {
            return $this->inner->request($method, $url, $options);
        }

        $payload = $method === 'GET' ? $this->payloadFor($this->pathOf($url)) : null;
        if ($payload === null) {
            $this->logger->warning('Demo request without a fake ESI answer', ['method' => $method, 'url' => $url]);

            return $this->respond($method, $url, self::HTTP_NOT_FOUND, ['error' => 'No fake ESI answer']);
        }

        return $this->respond($method, $url, self::HTTP_OK, $this->datedFromNow($payload[0]));
    }

    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return $this->inner->stream($responses, $timeout);
    }

    /**
     * @param array<mixed> $options
     */
    public function withOptions(array $options): static
    {
        $clone = clone $this;
        $clone->inner = $this->inner->withOptions($options);

        return $clone;
    }

    /**
     * @param array<mixed> $options
     */
    private function isDemoRequest(array $options): bool
    {
        return ($options['headers']['Authorization'] ?? null) === 'Bearer ' . DemoAccounts::PLACEHOLDER_TOKEN;
    }

    private function pathOf(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path)) {
            throw new \InvalidArgumentException(sprintf('The ESI URL "%s" has no path.', $url));
        }

        return str_starts_with($path, self::VERSION_PREFIX) ? substr($path, strlen(self::VERSION_PREFIX)) : $path;
    }

    /**
     * @return array{mixed}|null
     */
    private function payloadFor(string $path): ?array
    {
        foreach (self::FIXTURE_BY_ROUTE as $route => $fixture) {
            if (preg_match($route, $path, $matches) !== 1) {
                continue;
            }

            $payload = $this->readFixture($fixture);
            foreach (array_slice($matches, 1) as $identifier) {
                if (!is_array($payload) || !array_key_exists($identifier, $payload)) {
                    return null;
                }
                $payload = $payload[$identifier];
            }

            return [$payload];
        }

        return null;
    }

    private function readFixture(string $name): mixed
    {
        $file = __DIR__ . '/fixtures/' . $name . '.json';
        $content = file_get_contents($file);
        if ($content === false) {
            throw new \RuntimeException(sprintf('The fake ESI fixture "%s" is unreadable.', $file));
        }

        return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    }

    private function datedFromNow(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->datedFromNow(...), $value);
        }
        if (!is_string($value) || !str_starts_with($value, self::RELATIVE_DATE_PREFIX)) {
            return $value;
        }

        return $this->clock->now()
            ->modify(substr($value, strlen(self::RELATIVE_DATE_PREFIX)))
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format(self::ESI_DATE_FORMAT);
    }

    private function respond(string $method, string $url, int $status, mixed $body): ResponseInterface
    {
        $response = new MockResponse(json_encode($body, JSON_THROW_ON_ERROR), [
            'http_code' => $status,
            'response_headers' => ['content-type' => 'application/json'],
        ]);

        return (new MockHttpClient($response))->request($method, $url);
    }
}
