<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use App\Enum\LossReadingStatus;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-2221')]
final class FleetDoctrineLossesOpenApiSchemaTest extends KernelTestCase
{
    private static ?array $schemas = null;

    public function testTheCharacterStatusEnumIsTheLossReadingStatusOfTheApplication(): void
    {
        $character = $this->schemas()['FleetDoctrineLosses']['properties']['characters']['items'];

        self::assertSame(array_column(LossReadingStatus::cases(), 'value'), $character['properties']['status']['enum']);
    }

    public function testACharacterThatCouldNotBeReadDocumentsALossCountThatCanBeNull(): void
    {
        $character = $this->schemas()['FleetDoctrineLosses']['properties']['characters']['items'];

        self::assertSame(['integer', 'null'], $character['properties']['lossCount']['type']);
        self::assertSame(['characterId', 'characterName', 'status', 'lossCount'], $character['required']);
    }

    public function testAHullDocumentsANameThatCanBeNullAndTheDoctrinesItBelongsTo(): void
    {
        $hull = $this->schemas()['FleetDoctrineLosses']['properties']['hulls']['items'];

        self::assertSame(['string', 'null'], $hull['properties']['hullName']['type']);
        self::assertSame('array', $hull['properties']['doctrineNames']['type']);
        self::assertSame(['hullTypeId', 'hullName', 'losses', 'doctrineNames', 'inDoctrine'], $hull['required']);
    }

    public function testTheRestockDocumentsEveryRaisedTarget(): void
    {
        $target = $this->schemas()['FleetDoctrineRestock']['properties']['targets']['items'];

        self::assertSame(['typeId', 'typeName', 'addedQuantity', 'targetQuantity'], $target['required']);
    }

    private function schemas(): array
    {
        if (null === self::$schemas) {
            $application = new Application(self::bootKernel());
            $command = new CommandTester($application->find('api:openapi:export'));
            $command->execute([]);
            $document = json_decode($command->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);
            self::$schemas = $document['components']['schemas'];
        }

        return self::$schemas;
    }
}
