<?php

declare(strict_types=1);

namespace App\Tests\Unit\ApiResource\Input\Intel;

use App\ApiResource\Input\Intel\RelayedIntelReportInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[CoversClass(RelayedIntelReportInput::class)]
#[Group('issue-2253')]
final class RelayedIntelReportInputPilotShipsTest extends TestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    public function testAReportWithoutPilotShipsIsValidAndCarriesAnEmptyPairing(): void
    {
        $input = RelayedIntelReportInput::fromArray($this->report());

        self::assertCount(0, $this->validator->validate($input));
        self::assertSame([], $input->toValidatedReport()['pilotShips']);
    }

    public function testThePairingIsValidatedAndReturnedAsPlainLists(): void
    {
        $pairing = [['pilot' => 'Dras Okoye', 'ships' => ['Loki']], ['pilot' => 'Ilsa Verhoeven', 'ships' => ['Sabre', 'Rifter']]];
        $input = RelayedIntelReportInput::fromArray($this->report(['pilotShips' => $pairing]));

        self::assertCount(0, $this->validator->validate($input));
        self::assertSame($pairing, $input->toValidatedReport()['pilotShips']);
    }

    /**
     * @param array<array-key, mixed> $pilotShips
     */
    #[DataProvider('rejectedPairings')]
    public function testAnInvalidPairingIsRejectedOnThePilotShipsPath(mixed $pilotShips): void
    {
        $violations = $this->validator->validate(RelayedIntelReportInput::fromArray($this->report(['pilotShips' => $pilotShips])));

        self::assertGreaterThan(0, \count($violations));
        foreach ($violations as $violation) {
            self::assertStringStartsWith('pilotShips', $violation->getPropertyPath());
        }
    }

    public static function rejectedPairings(): iterable
    {
        yield 'not a list' => ['Loki'];
        yield 'twenty-one pairs' => [array_fill(0, 21, ['pilot' => 'Dras Okoye', 'ships' => ['Loki']])];
        yield 'pair without pilot' => [[['ships' => ['Loki']]]];
        yield 'null pilot' => [[['pilot' => null, 'ships' => ['Loki']]]];
        yield 'blank pilot' => [[['pilot' => ' ', 'ships' => ['Loki']]]];
        yield 'pilot of 101 characters' => [[['pilot' => str_repeat('p', 101), 'ships' => ['Loki']]]];
        yield 'pair without ships' => [[['pilot' => 'Dras Okoye']]];
        yield 'null ships' => [[['pilot' => 'Dras Okoye', 'ships' => null]]];
        yield 'empty ships' => [[['pilot' => 'Dras Okoye', 'ships' => []]]];
        yield 'twenty-one ships' => [[['pilot' => 'Dras Okoye', 'ships' => array_fill(0, 21, 'Loki')]]];
        yield 'blank ship' => [[['pilot' => 'Dras Okoye', 'ships' => [' ']]]];
        yield 'ship of 101 characters' => [[['pilot' => 'Dras Okoye', 'ships' => [str_repeat('s', 101)]]]];
        yield 'unknown key' => [[['pilot' => 'Dras Okoye', 'ships' => ['Loki'], 'extra' => 1]]];
    }

    public function testTheBoundsOfThePairingAreAccepted(): void
    {
        $pairing = array_fill(0, 20, ['pilot' => str_repeat('p', 100), 'ships' => [str_repeat('s', 100)]]);
        $twentyShipsOfOnePilot = [['pilot' => 'Dras Okoye', 'ships' => array_fill(0, 20, str_repeat('s', 100))]];

        self::assertCount(0, $this->validator->validate(RelayedIntelReportInput::fromArray($this->report(['pilotShips' => $pairing]))));
        self::assertCount(0, $this->validator->validate(RelayedIntelReportInput::fromArray($this->report(['pilotShips' => $twentyShipsOfOnePilot]))));
    }

    public function testMoreThanTwentyPairedShipsInAReportAreRejectedOnThePilotShipsPath(): void
    {
        $pairing = [['pilot' => 'Dras Okoye', 'ships' => array_fill(0, 11, 'Loki')], ['pilot' => 'Ilsa Verhoeven', 'ships' => array_fill(0, 10, 'Sabre')]];

        $violations = $this->validator->validate(RelayedIntelReportInput::fromArray($this->report(['pilotShips' => $pairing])));

        self::assertCount(1, $violations);
        self::assertSame('pilotShips', $violations[0]->getPropertyPath());
    }

    public function testTheValidatedReportIsBuiltFromEveryFieldAsPlainStringLists(): void
    {
        $input = RelayedIntelReportInput::fromArray($this->report([
            'pilots' => [3 => 'Dras Okoye', 7 => 'Ilsa Verhoeven'],
            'ships' => ['first' => 'Loki'],
            'pilotShips' => [5 => ['pilot' => 'Dras Okoye', 'ships' => ['x' => 'Loki', 'y' => 77]]],
        ]));

        self::assertSame([
            'solarSystemId' => 30_000_001,
            'status' => 'hostile',
            'hostileCount' => 2,
            'pilots' => ['Dras Okoye', 'Ilsa Verhoeven'],
            'ships' => ['Loki'],
            'pilotShips' => [['pilot' => 'Dras Okoye', 'ships' => ['Loki', '77']]],
            'channel' => 'aldarin.intel',
            'at' => 1_800_000_000_000,
        ], $input->toValidatedReport());
    }

    /**
     * @param array<string, mixed> $invalidField
     */
    #[DataProvider('unvalidatedReports')]
    public function testAReportThatWasNotValidatedIsNeverRead(array $invalidField): void
    {
        $this->expectException(\LogicException::class);

        RelayedIntelReportInput::fromArray($this->report($invalidField))->toValidatedReport();
    }

    public static function unvalidatedReports(): iterable
    {
        yield 'solar system as string' => [['solarSystemId' => '30000001']];
        yield 'status as int' => [['status' => 1]];
        yield 'hostile count as string' => [['hostileCount' => '2']];
        yield 'pilots as string' => [['pilots' => 'Dras Okoye']];
        yield 'ships as string' => [['ships' => 'Loki']];
        yield 'pilot ships as string' => [['pilotShips' => 'Loki']];
        yield 'channel as int' => [['channel' => 5]];
        yield 'timestamp as string' => [['at' => '1800000000000']];
        yield 'pair as string' => [['pilotShips' => ['Loki']]];
        yield 'pair pilot as int' => [['pilotShips' => [['pilot' => 5, 'ships' => ['Loki']]]]];
        yield 'pair ships as string' => [['pilotShips' => [['pilot' => 'Dras Okoye', 'ships' => 'Loki']]]];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function report(array $overrides = []): array
    {
        return array_merge([
            'solarSystemId' => 30_000_001,
            'status' => 'hostile',
            'hostileCount' => 2,
            'pilots' => ['Dras Okoye', 'Ilsa Verhoeven'],
            'ships' => ['Loki'],
            'channel' => 'aldarin.intel',
            'at' => 1_800_000_000_000,
        ], $overrides);
    }
}
