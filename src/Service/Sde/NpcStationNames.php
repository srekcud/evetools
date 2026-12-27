<?php

declare(strict_types=1);

namespace App\Service\Sde;

final readonly class NpcStationNames
{
    /** @param array<int, string> $namesByStationId */
    private function __construct(private array $namesByStationId)
    {
    }

    /**
     * @param array<int, array<string, mixed>>                        $stations
     * @param array<int, string>                                      $solarSystemNames
     * @param \Closure(string): iterable<int|string, array<string, mixed>> $readJsonlFile
     */
    public static function of(array $stations, array $solarSystemNames, \Closure $readJsonlFile): self
    {
        $orbitIds = array_fill_keys(array_column($stations, 'orbitID'), true);
        $moons = self::rowsOf($readJsonlFile('mapMoons.jsonl'), $orbitIds);
        $planets = self::rowsOf($readJsonlFile('mapPlanets.jsonl'), $orbitIds + array_fill_keys(array_column($moons, 'orbitID'), true));
        $corporations = self::rowsOf($readJsonlFile('npcCorporations.jsonl'), array_fill_keys(array_column($stations, 'ownerID'), true));
        $operations = self::rowsOf($readJsonlFile('stationOperations.jsonl'), array_fill_keys(array_column($stations, 'operationID'), true));

        $namesByStationId = [];
        foreach ($stations as $stationId => $station) {
            $name = self::orbitNameOf($station, $solarSystemNames, $planets, $moons)
                . ' - ' . self::englishOf($corporations, (int) $station['ownerID'], 'name', 'corporation');
            if ($station['useOperationName']) {
                $name .= ' ' . self::englishOf($operations, (int) $station['operationID'], 'operationName', 'station operation');
            }
            $namesByStationId[$stationId] = $name;
        }

        return new self($namesByStationId);
    }

    public function nameOf(int $stationId): string
    {
        return $this->namesByStationId[$stationId];
    }

    /**
     * @param array<string, mixed>             $station
     * @param array<int, string>               $solarSystemNames
     * @param array<int, array<string, mixed>> $planets
     * @param array<int, array<string, mixed>> $moons
     */
    private static function orbitNameOf(array $station, array $solarSystemNames, array $planets, array $moons): string
    {
        $solarSystemName = $solarSystemNames[(int) $station['solarSystemID']];
        if (!isset($station['celestialIndex'])) {
            return $solarSystemName;
        }

        $orbitId = (int) $station['orbitID'];
        if (!isset($moons[$orbitId])) {
            return self::planetNameOf($orbitId, $solarSystemName, $planets);
        }

        $moon = $moons[$orbitId];

        return $moon['uniqueName']['en']
            ?? sprintf('%s - Moon %d', self::planetNameOf((int) $moon['orbitID'], $solarSystemName, $planets), $moon['orbitIndex']);
    }

    /** @param array<int, array<string, mixed>> $planets */
    private static function planetNameOf(int $planetId, string $solarSystemName, array $planets): string
    {
        if (!isset($planets[$planetId])) {
            throw new \RuntimeException(sprintf('SDE celestial %d orbited by a station is unknown', $planetId));
        }

        return $planets[$planetId]['uniqueName']['en']
            ?? CelestialNameFormatter::planetName($solarSystemName, (int) $planets[$planetId]['celestialIndex']);
    }

    /** @param array<int, array<string, mixed>> $rows */
    private static function englishOf(array $rows, int $id, string $field, string $kind): string
    {
        return $rows[$id][$field]['en'] ?? throw new \RuntimeException(sprintf('SDE %s %d has no name', $kind, $id));
    }

    /**
     * @param iterable<int|string, array<string, mixed>> $rows
     * @param array<int, true>                           $wantedIds
     *
     * @return array<int, array<string, mixed>>
     */
    private static function rowsOf(iterable $rows, array $wantedIds): array
    {
        $wanted = [];
        foreach ($rows as $id => $row) {
            if (isset($wantedIds[(int) $id])) {
                $wanted[(int) $id] = $row;
            }
        }

        return $wanted;
    }
}
