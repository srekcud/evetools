<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Planetary\Layout;

use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\PlanetSchematicTypeRepository;
use App\Service\Planetary\Layout\PlanetaryColonyLayoutParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('issue-1751')]
#[CoversClass(PlanetaryColonyLayoutParser::class)]
final class PlanetaryColonyLayoutNativeTemplateTest extends TestCase
{
    private const int PLANET_GROUP = 7;
    private const int PROCESSOR_GROUP = 1028;
    private const int STORAGE_GROUP = 1029;
    private const int LAUNCHPAD_GROUP = 1030;
    private const int BASIC_COMMODITY_GROUP = 1033;

    private const array PROCESSOR_TYPE_IDS = [2474, 2475, 2480];
    private const array STORAGE_TYPE_IDS = [2541, 2256];
    private const array LAUNCHPAD_TYPE_IDS = [2544, 2562];

    /**
     * @return iterable<string, array{string}>
     */
    public static function nativeTemplates(): iterable
    {
        foreach (['temperate-p1-p3', 'barren-trailing-space', 'barren-p1-p4'] as $name) {
            yield $name => [__DIR__.'/../../../../Fixtures/Planetary/'.$name.'.json'];
        }
    }

    #[DataProvider('nativeTemplates')]
    public function testANativeGameTemplateIsStoredWithoutLosingAnyKeyOrChangingItsOrder(string $fixturePath): void
    {
        $native = (string) file_get_contents($fixturePath);

        $stored = $this->parserFor($native)->parse($native);

        self::assertSame(
            json_encode(json_decode($native, true, flags: \JSON_THROW_ON_ERROR), \JSON_PRESERVE_ZERO_FRACTION),
            json_encode($stored, \JSON_PRESERVE_ZERO_FRACTION),
        );
    }

    #[DataProvider('nativeTemplates')]
    public function testANativeGameTemplateKeepsItsCommentVerbatim(string $fixturePath): void
    {
        $native = (string) file_get_contents($fixturePath);

        $stored = $this->parserFor($native)->parse($native);

        self::assertSame(json_decode($native, true, flags: \JSON_THROW_ON_ERROR)['Cmt'], $stored['Cmt']);
    }

    private function parserFor(string $native): PlanetaryColonyLayoutParser
    {
        /** @var array{Pln: int, P: list<array{S: int|null, T: int}>, R: list<array{T: int}>} $template */
        $template = json_decode($native, true, flags: \JSON_THROW_ON_ERROR);

        $groupByTypeId = [];
        $schematicOutputs = [];
        foreach ($template['P'] as $pin) {
            $groupByTypeId[$pin['T']] = $this->installationGroupOf($pin['T']);
            if ($pin['S'] !== null) {
                $groupByTypeId[$pin['S']] = self::BASIC_COMMODITY_GROUP;
                $schematicOutputs[] = $pin['S'];
            }
        }
        foreach ($template['R'] as $route) {
            $groupByTypeId[$route['T']] ??= self::BASIC_COMMODITY_GROUP;
        }
        $groupByTypeId[$template['Pln']] = self::PLANET_GROUP;

        $invTypes = [];
        foreach ($groupByTypeId as $typeId => $groupId) {
            $invTypes[$typeId] = (new InvType())
                ->setTypeId($typeId)
                ->setTypeName('Type '.$typeId)
                ->setGroup((new InvGroup())->setGroupId($groupId));
        }

        $invTypeRepository = $this->createStub(InvTypeRepository::class);
        $invTypeRepository->method('findByTypeIds')->willReturnCallback(
            static fn (array $typeIds): array => array_intersect_key($invTypes, array_flip($typeIds)),
        );

        $schematics = [];
        foreach (array_values(array_unique($schematicOutputs)) as $position => $outputTypeId) {
            $schematics[$position + 1] = ['inputs' => [], 'output' => ['typeId' => $outputTypeId, 'quantity' => 1]];
        }
        $schematicTypeRepository = $this->createStub(PlanetSchematicTypeRepository::class);
        $schematicTypeRepository->method('getSchematicMap')->willReturn($schematics);

        return new PlanetaryColonyLayoutParser($invTypeRepository, $schematicTypeRepository);
    }

    private function installationGroupOf(int $typeId): int
    {
        return match (true) {
            \in_array($typeId, self::PROCESSOR_TYPE_IDS, true) => self::PROCESSOR_GROUP,
            \in_array($typeId, self::STORAGE_TYPE_IDS, true) => self::STORAGE_GROUP,
            \in_array($typeId, self::LAUNCHPAD_TYPE_IDS, true) => self::LAUNCHPAD_GROUP,
            default => throw new \LogicException(\sprintf('Installation type %d is not classified in the test', $typeId)),
        };
    }
}
