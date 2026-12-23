<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Exception\EsiApiException;
use App\Service\ESI\EsiClient;
use App\Service\Intel\IntelSystemStatsReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IntelSystemStatsReader::class)]
#[Group('issue-1685')]
final class IntelSystemStatsReaderTest extends TestCase
{
    private const string KILLS_ENDPOINT = '/universe/system_kills/';
    private const string JUMPS_ENDPOINT = '/universe/system_jumps/';
    private const int SYSTEM_WITH_KILLS_AND_JUMPS = 30_168_521;
    private const int SYSTEM_WITH_KILLS_ONLY = 30_168_522;
    private const int SYSTEM_WITH_JUMPS_ONLY = 30_168_523;
    private const int SYSTEM_NOT_REQUESTED = 30_168_529;

    public function testSystemAbsentFromAnEsiResponseCountsZeroForThatFigure(): void
    {
        $reader = new IntelSystemStatsReader($this->esiClientAnswering(
            [
                ['system_id' => self::SYSTEM_WITH_KILLS_AND_JUMPS, 'ship_kills' => 7, 'pod_kills' => 3, 'npc_kills' => 120],
                ['system_id' => self::SYSTEM_WITH_KILLS_ONLY, 'ship_kills' => 2, 'pod_kills' => 0, 'npc_kills' => 45],
                ['system_id' => self::SYSTEM_NOT_REQUESTED, 'ship_kills' => 9, 'pod_kills' => 9, 'npc_kills' => 9],
            ],
            [
                ['system_id' => self::SYSTEM_WITH_KILLS_AND_JUMPS, 'ship_jumps' => 310],
                ['system_id' => self::SYSTEM_WITH_JUMPS_ONLY, 'ship_jumps' => 12],
            ],
        ));

        $stats = $reader->read([self::SYSTEM_WITH_KILLS_AND_JUMPS, self::SYSTEM_WITH_KILLS_ONLY, self::SYSTEM_WITH_JUMPS_ONLY]);

        $this->assertSame([
            ['solarSystemId' => self::SYSTEM_WITH_KILLS_AND_JUMPS, 'shipKills' => 7, 'podKills' => 3, 'npcKills' => 120, 'jumps' => 310],
            ['solarSystemId' => self::SYSTEM_WITH_KILLS_ONLY, 'shipKills' => 2, 'podKills' => 0, 'npcKills' => 45, 'jumps' => 0],
            ['solarSystemId' => self::SYSTEM_WITH_JUMPS_ONLY, 'shipKills' => 0, 'podKills' => 0, 'npcKills' => 0, 'jumps' => 12],
        ], $stats);
    }

    public function testEsiFailureOnOneOfTheTwoEndpointsRaisesInsteadOfReturningZeros(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getWithCache')->willReturnCallback(
            static fn (string $endpoint): array => self::JUMPS_ENDPOINT === $endpoint
                ? throw EsiApiException::fromResponse(503, 'ESI unavailable', $endpoint)
                : [],
        );

        $this->expectException(EsiApiException::class);

        (new IntelSystemStatsReader($esiClient))->read([self::SYSTEM_WITH_KILLS_AND_JUMPS]);
    }

    /**
     * @param array<string, mixed> $entry
     */
    #[DataProvider('malformedEntries')]
    public function testEsiEntryWithAMissingOrMistypedFieldRaisesAnExplicitError(string $endpoint, array $entry): void
    {
        $validKills = ['system_id' => self::SYSTEM_WITH_KILLS_AND_JUMPS, 'ship_kills' => 7, 'pod_kills' => 3, 'npc_kills' => 120];
        $validJumps = ['system_id' => self::SYSTEM_WITH_KILLS_AND_JUMPS, 'ship_jumps' => 310];
        $reader = new IntelSystemStatsReader($this->esiClientAnswering(
            self::KILLS_ENDPOINT === $endpoint ? [$entry] : [$validKills],
            self::JUMPS_ENDPOINT === $endpoint ? [$entry] : [$validJumps],
        ));

        $this->expectException(\UnexpectedValueException::class);

        $reader->read([self::SYSTEM_WITH_KILLS_AND_JUMPS]);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function malformedEntries(): iterable
    {
        $entriesByEndpoint = [
            self::KILLS_ENDPOINT => ['system_id' => self::SYSTEM_WITH_KILLS_AND_JUMPS, 'ship_kills' => 7, 'pod_kills' => 3, 'npc_kills' => 120],
            self::JUMPS_ENDPOINT => ['system_id' => self::SYSTEM_WITH_KILLS_AND_JUMPS, 'ship_jumps' => 310],
        ];
        foreach ($entriesByEndpoint as $endpoint => $entry) {
            foreach (array_keys($entry) as $field) {
                $withoutField = $entry;
                unset($withoutField[$field]);
                yield "$endpoint $field absent" => [$endpoint, $withoutField];
                foreach (['string' => '7', 'float' => 7.5, 'null' => null] as $typeName => $wrongValue) {
                    yield "$endpoint $field $typeName" => [$endpoint, [...$entry, $field => $wrongValue]];
                }
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $killsResponse
     * @param list<array<string, mixed>> $jumpsResponse
     */
    private function esiClientAnswering(array $killsResponse, array $jumpsResponse): EsiClient
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getWithCache')->willReturnCallback(
            static fn (string $endpoint): array => self::KILLS_ENDPOINT === $endpoint ? $killsResponse : $jumpsResponse,
        );

        return $esiClient;
    }
}
