<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\ESI\EsiClient;
use App\Service\Intel\IntelPilotResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(IntelPilotResolver::class)]
#[Group('issue-1685')]
final class IntelPilotResolverTest extends TestCase
{
    private const string IDS_ENDPOINT = '/universe/ids/';
    private const string AFFILIATION_ENDPOINT = '/characters/affiliation/';
    private const string NAMES_ENDPOINT = '/universe/names/';
    private const int MAXIMUM_NAMES = 50;

    private const string ALLIED_PILOT_NAME = 'Ilsa Verhoeven';
    private const int ALLIED_PILOT_ID = 2_112_168_501;
    private const int ALLIED_PILOT_CORPORATION_ID = 98_168_501;
    private const string ALLIED_PILOT_CORPORATION_NAME = 'Verhoeven Deep Core';
    private const int ALLIED_PILOT_ALLIANCE_ID = 99_168_501;
    private const string ALLIED_PILOT_ALLIANCE_NAME = 'Deep Core Accord';

    private const string FREELANCER_NAME = 'Corvo Atreides';
    private const int FREELANCER_ID = 2_112_168_502;
    private const int FREELANCER_CORPORATION_ID = 98_168_502;
    private const string FREELANCER_CORPORATION_NAME = 'Atreides Salvage';

    private const string UNKNOWN_NAME = 'Nobody Atall';

    public function testPilotsAreResolvedWithTheirCorporationAndAlliance(): void
    {
        $resolver = $this->resolverAnswering($this->esiAnswers());

        $pilots = $resolver->resolve([self::ALLIED_PILOT_NAME, self::FREELANCER_NAME]);

        $this->assertSame([
            [
                'name' => self::ALLIED_PILOT_NAME,
                'characterId' => self::ALLIED_PILOT_ID,
                'corporationId' => self::ALLIED_PILOT_CORPORATION_ID,
                'corporationName' => self::ALLIED_PILOT_CORPORATION_NAME,
                'allianceId' => self::ALLIED_PILOT_ALLIANCE_ID,
                'allianceName' => self::ALLIED_PILOT_ALLIANCE_NAME,
            ],
            [
                'name' => self::FREELANCER_NAME,
                'characterId' => self::FREELANCER_ID,
                'corporationId' => self::FREELANCER_CORPORATION_ID,
                'corporationName' => self::FREELANCER_CORPORATION_NAME,
                'allianceId' => null,
                'allianceName' => null,
            ],
        ], $pilots);
    }

    public function testNameTheEsiDoesNotRecogniseIsAbsentAndNeverSentToTheAffiliationLookup(): void
    {
        $affiliationBodies = [];
        $answers = $this->esiAnswers();
        $answers[self::IDS_ENDPOINT] = ['characters' => [['id' => self::ALLIED_PILOT_ID, 'name' => self::ALLIED_PILOT_NAME]]];
        $resolver = $this->resolverAnswering($answers, $affiliationBodies);

        $pilots = $resolver->resolve([self::ALLIED_PILOT_NAME, self::UNKNOWN_NAME]);

        $this->assertSame([self::ALLIED_PILOT_NAME], array_column($pilots, 'name'));
        $this->assertSame([[self::ALLIED_PILOT_ID]], $affiliationBodies);
    }

    public function testMoreThanFiftyNamesAreRefusedBeforeAnyEsiCall(): void
    {
        $esiCalls = 0;
        $resolver = $this->resolverAnswering([self::IDS_ENDPOINT => [], self::AFFILIATION_ENDPOINT => [], self::NAMES_ENDPOINT => []], calls: $esiCalls);
        $fiftyNames = array_map(static fn (int $position): string => "Pilot $position", range(1, self::MAXIMUM_NAMES));

        $this->assertSame([], $resolver->resolve($fiftyNames));
        $esiCallsForFifty = $esiCalls;

        try {
            $resolver->resolve([...$fiftyNames, 'Pilot 51']);
            $this->fail('Fifty-one names must be refused');
        } catch (\InvalidArgumentException) {
            $this->assertSame($esiCallsForFifty, $esiCalls);
        }
    }

    public function testResolvedNameIsServedFromTheCacheWithoutAnotherEsiCall(): void
    {
        $esiCalls = 0;
        $resolver = $this->resolverAnswering($this->esiAnswers(), calls: $esiCalls);

        $firstResolution = $resolver->resolve([self::ALLIED_PILOT_NAME]);
        $secondResolution = $resolver->resolve([self::ALLIED_PILOT_NAME]);

        $this->assertSame(3, $esiCalls);
        $this->assertSame([self::ALLIED_PILOT_NAME], array_column($firstResolution, 'name'));
        $this->assertSame($firstResolution, $secondResolution);
    }

    /**
     * @param array<string, mixed> $entry
     */
    #[DataProvider('malformedEntries')]
    public function testEsiEntryWithAMissingOrMistypedFieldRaisesAnExplicitError(string $endpoint, array $entry): void
    {
        $answers = $this->esiAnswers();
        $answers[$endpoint] = self::IDS_ENDPOINT === $endpoint ? ['characters' => [$entry]] : [$entry];
        $resolver = $this->resolverAnswering($answers);

        $this->expectException(\UnexpectedValueException::class);

        $resolver->resolve([self::ALLIED_PILOT_NAME]);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function malformedEntries(): iterable
    {
        $entriesByEndpoint = [
            self::IDS_ENDPOINT => ['id' => self::ALLIED_PILOT_ID, 'name' => self::ALLIED_PILOT_NAME],
            self::AFFILIATION_ENDPOINT => ['character_id' => self::ALLIED_PILOT_ID, 'corporation_id' => self::ALLIED_PILOT_CORPORATION_ID, 'alliance_id' => self::ALLIED_PILOT_ALLIANCE_ID],
            self::NAMES_ENDPOINT => ['id' => self::ALLIED_PILOT_CORPORATION_ID, 'name' => self::ALLIED_PILOT_CORPORATION_NAME],
        ];
        foreach ($entriesByEndpoint as $endpoint => $entry) {
            foreach ($entry as $field => $validValue) {
                $wrongValues = ['float' => 7.5, 'null' => null, 'other scalar' => \is_int($validValue) ? '7' : 7];
                if ('alliance_id' !== $field) {
                    $withoutField = $entry;
                    unset($withoutField[$field]);
                    yield "$endpoint $field absent" => [$endpoint, $withoutField];
                }
                foreach ($wrongValues as $typeName => $wrongValue) {
                    yield "$endpoint $field $typeName" => [$endpoint, [...$entry, $field => $wrongValue]];
                }
            }
        }
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function esiAnswers(): array
    {
        return [
            self::IDS_ENDPOINT => ['characters' => [
                ['id' => self::ALLIED_PILOT_ID, 'name' => self::ALLIED_PILOT_NAME],
                ['id' => self::FREELANCER_ID, 'name' => self::FREELANCER_NAME],
            ]],
            self::AFFILIATION_ENDPOINT => [
                ['character_id' => self::ALLIED_PILOT_ID, 'corporation_id' => self::ALLIED_PILOT_CORPORATION_ID, 'alliance_id' => self::ALLIED_PILOT_ALLIANCE_ID],
                ['character_id' => self::FREELANCER_ID, 'corporation_id' => self::FREELANCER_CORPORATION_ID],
            ],
            self::NAMES_ENDPOINT => [
                ['id' => self::ALLIED_PILOT_CORPORATION_ID, 'name' => self::ALLIED_PILOT_CORPORATION_NAME, 'category' => 'corporation'],
                ['id' => self::ALLIED_PILOT_ALLIANCE_ID, 'name' => self::ALLIED_PILOT_ALLIANCE_NAME, 'category' => 'alliance'],
                ['id' => self::FREELANCER_CORPORATION_ID, 'name' => self::FREELANCER_CORPORATION_NAME, 'category' => 'corporation'],
            ],
        ];
    }

    /**
     * @param array<string, array<mixed>> $answers
     * @param list<mixed> $affiliationBodies
     */
    private function resolverAnswering(array $answers, array &$affiliationBodies = [], int &$calls = 0): IntelPilotResolver
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('post')->willReturnCallback(
            static function (string $endpoint, array $body) use ($answers, &$affiliationBodies, &$calls): array {
                ++$calls;
                if (self::AFFILIATION_ENDPOINT === $endpoint) {
                    $affiliationBodies[] = $body;
                }

                return $answers[$endpoint];
            },
        );

        return new IntelPilotResolver($esiClient, new ArrayAdapter());
    }
}
