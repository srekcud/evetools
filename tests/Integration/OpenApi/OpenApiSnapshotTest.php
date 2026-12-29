<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-1948')]
final class OpenApiSnapshotTest extends KernelTestCase
{
    private const string SNAPSHOT_PATH = __DIR__.'/../../../frontend/openapi/openapi.json';
    private const string REGENERATE_COMMAND = 'docker compose exec app php bin/console api:openapi:export --output=frontend/openapi/openapi.json && npm --prefix frontend run types:generate';

    public function testFrontendSnapshotMatchesTheDocumentExportedByTheApi(): void
    {
        $exported = $this->exportOpenApiDocument();
        $snapshot = json_decode((string) file_get_contents(self::SNAPSHOT_PATH), true, 512, \JSON_THROW_ON_ERROR);

        self::assertTrue(
            $exported == $snapshot,
            'frontend/openapi/openapi.json is stale. Regenerate it with: '.self::REGENERATE_COMMAND,
        );
    }

    /** @return array<string, mixed> */
    private function exportOpenApiDocument(): array
    {
        $application = new Application(self::bootKernel());
        $command = new CommandTester($application->find('api:openapi:export'));
        $command->execute([]);

        return json_decode($command->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);
    }
}
