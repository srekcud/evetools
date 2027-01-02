<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-1984')]
final class IntelOpenApiSchemaTest extends KernelTestCase
{
    public function testNoIntelArrayPropertyIsDocumentedAsAListOfNullableStrings(): void
    {
        $untyped = [];
        foreach ($this->intelSchemas() as $schemaName => $schema) {
            foreach ($schema['properties'] ?? [] as $propertyName => $property) {
                if ('array' === ($property['type'] ?? null) && ['string', 'null'] === ($property['items']['type'] ?? null)) {
                    $untyped[] = $schemaName.'.'.$propertyName;
                }
            }
        }

        self::assertSame([], $untyped);
    }

    public function testTheIntelMapDocumentsTheFieldsOfItsSystemsAndLinks(): void
    {
        $schema = $this->intelSchemas()['IntelMap'];

        self::assertSame(
            ['solarSystemId', 'solarSystemName', 'security', 'regionId', 'regionName', 'x', 'z', 'x2d', 'y2d', 'jumps'],
            $schema['properties']['systems']['items']['required'],
        );
        self::assertSame(['number', 'null'], $schema['properties']['systems']['items']['properties']['x']['type']);
        self::assertSame(['number', 'null'], $schema['properties']['systems']['items']['properties']['x2d']['type']);
        self::assertSame(['number', 'null'], $schema['properties']['systems']['items']['properties']['y2d']['type']);
        self::assertSame(['fromSolarSystemId', 'toSolarSystemId', 'viaAnsiblex'], $schema['properties']['links']['items']['required']);
        self::assertContains('systems', $schema['required']);
    }

    public function testTheIntelRouteDocumentsItsNullablePathsAndTheirSystems(): void
    {
        $properties = $this->intelSchemas()['IntelRoute']['properties'];

        foreach (['shortest', 'retained'] as $pathName) {
            self::assertSame(['object', 'null'], $properties[$pathName]['type']);
            self::assertSame(
                ['solarSystemId', 'solarSystemName', 'viaAnsiblexFromPrevious'],
                $properties[$pathName]['properties']['systems']['items']['required'],
            );
        }
    }

    public function testTheIntelBridgesDocumentBothEndsOfEachBridge(): void
    {
        $bridge = $this->intelSchemas()['IntelBridge']['properties']['bridges']['items'];

        self::assertSame(['string', 'null'], $bridge['properties']['source']['properties']['regionName']['type']);
        self::assertSame(['string', 'null'], $bridge['properties']['destination']['properties']['regionName']['type']);
        self::assertSame(['integer', 'null'], $bridge['properties']['jumpsFromOrigin']['type']);
    }

    /** @return array<string, array<string, mixed>> */
    private function intelSchemas(): array
    {
        $application = new Application(self::bootKernel());
        $command = new CommandTester($application->find('api:openapi:export'));
        $command->execute([]);
        $document = json_decode($command->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);

        return array_filter(
            $document['components']['schemas'],
            static fn (string $name): bool => str_starts_with($name, 'Intel') && !str_contains($name, '.'),
            \ARRAY_FILTER_USE_KEY,
        );
    }
}
