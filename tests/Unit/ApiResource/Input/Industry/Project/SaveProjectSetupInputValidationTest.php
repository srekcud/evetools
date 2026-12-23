<?php

declare(strict_types=1);

namespace App\Tests\Unit\ApiResource\Input\Industry\Project;

use App\ApiResource\Input\Industry\Project\SaveProjectSetupInput;
use App\ApiResource\Input\Industry\Project\UpdateProjectInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[CoversClass(SaveProjectSetupInput::class)]
#[Group('issue-1540')]
final class SaveProjectSetupInputValidationTest extends TestCase
{
    use PropertyPathsOfViolations;

    private const int MAXIMUM_MARKETS = 500;
    private const string STATION_ID = '0b7c1d6e-5a1f-4b7e-9d3a-2f6e8c4a9b10';

    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    public function testEmptyBodyIsValidAndKeepsTheDefaults(): void
    {
        $input = new SaveProjectSetupInput();

        self::assertSame([[], null, []], [$input->workStations, $input->blacklistTypeIds, $input->markets]);
        self::assertSame([], $this->violatedFieldsOf($input));
    }

    public function testBlacklistHoldsAtMostTwoHundredTypesAndAnEmptyListIsValid(): void
    {
        $atTheLimit = new SaveProjectSetupInput();
        $atTheLimit->blacklistTypeIds = range(1, UpdateProjectInput::MAXIMUM_BLACKLIST_ENTRIES);
        $overTheLimit = new SaveProjectSetupInput();
        $overTheLimit->blacklistTypeIds = range(1, UpdateProjectInput::MAXIMUM_BLACKLIST_ENTRIES + 1);
        $empty = new SaveProjectSetupInput();
        $empty->blacklistTypeIds = [];

        self::assertSame([[], ['blacklistTypeIds'], []], [$this->violatedFieldsOf($atTheLimit), $this->violatedFieldsOf($overTheLimit), $this->violatedFieldsOf($empty)]);
    }

    #[DataProvider('blacklistEntries')]
    public function testEachBlacklistedTypeIsAPositiveInteger(mixed $entry, array $expectedFields): void
    {
        $input = new SaveProjectSetupInput();
        $input->blacklistTypeIds = [34, $entry];

        self::assertSame($expectedFields, $this->violatedFieldsOf($input));
    }

    public static function blacklistEntries(): iterable
    {
        yield 'positive' => [35, []];
        yield 'largest int4' => [UpdateProjectInput::MAXIMUM_TYPE_ID, []];
        yield 'zero' => [0, ['blacklistTypeIds']];
        yield 'negative' => [-5, ['blacklistTypeIds']];
        yield 'over int4' => [UpdateProjectInput::MAXIMUM_TYPE_ID + 1, ['blacklistTypeIds']];
        yield 'string' => ['34', ['blacklistTypeIds']];
        yield 'float' => [34.5, ['blacklistTypeIds']];
        yield 'null' => [null, ['blacklistTypeIds']];
    }

    public function testMarketsHoldAtMostFiveHundredTypes(): void
    {
        $atTheLimit = new SaveProjectSetupInput();
        $atTheLimit->markets = array_fill_keys(range(1, self::MAXIMUM_MARKETS), 'jita');
        $overTheLimit = new SaveProjectSetupInput();
        $overTheLimit->markets = array_fill_keys(range(1, self::MAXIMUM_MARKETS + 1), 'jita');

        self::assertSame([[], ['markets']], [$this->violatedFieldsOf($atTheLimit), $this->violatedFieldsOf($overTheLimit)]);
    }

    #[DataProvider('marketValues')]
    public function testEachMarketIsJitaOrStructure(mixed $market, array $expectedFields): void
    {
        $input = new SaveProjectSetupInput();
        $input->markets = [34 => 'jita', 11399 => $market];

        self::assertSame($expectedFields, $this->violatedFieldsOf($input));
    }

    public static function marketValues(): iterable
    {
        yield 'jita' => ['jita', []];
        yield 'structure' => ['structure', []];
        yield 'moon' => ['moon', ['markets']];
        yield 'capitalised' => ['Jita', ['markets']];
        yield 'empty' => ['', ['markets']];
        yield 'null' => [null, ['markets']];
        yield 'integer' => [1, ['markets']];
    }

    #[DataProvider('marketTypeIds')]
    public function testEachMarketIsKeyedByAPositiveInt4TypeId(int|string $typeId, array $expectedFields): void
    {
        $input = new SaveProjectSetupInput();
        $input->markets = [$typeId => 'structure'];

        self::assertSame($expectedFields, $this->violatedFieldsOf($input));
    }

    public static function marketTypeIds(): iterable
    {
        yield 'positive' => [34, []];
        yield 'largest int4' => [UpdateProjectInput::MAXIMUM_TYPE_ID, []];
        yield 'zero' => [0, ['markets']];
        yield 'negative' => [-34, ['markets']];
        yield 'over int4' => [UpdateProjectInput::MAXIMUM_TYPE_ID + 1, ['markets']];
        yield 'not a number' => ['tritanium', ['markets']];
    }

    public function testWorkStationsFollowTheRulesOfTheProjectUpdate(): void
    {
        $valid = new SaveProjectSetupInput();
        $valid->workStations = ['components' => self::STATION_ID, 'hulls' => null];
        $notAnId = new SaveProjectSetupInput();
        $notAnId->workStations = ['components' => 'not-a-structure-id'];
        $tooMany = new SaveProjectSetupInput();
        $tooMany->workStations = array_fill_keys(['reaction', 'components', 'hulls', 'final_products', 'blueprints', 'sixth'], self::STATION_ID);

        self::assertSame(
            [[], ['workStations'], ['workStations']],
            [$this->violatedFieldsOf($valid), $this->violatedFieldsOf($notAnId), $this->violatedFieldsOf($tooMany)],
        );
    }

    private function violatedFieldsOf(SaveProjectSetupInput $input): array
    {
        $fields = array_map(
            static fn (string $propertyPath): string => preg_replace('/\[.*$/', '', $propertyPath),
            $this->uniquePropertyPathsOf($this->validator->validate($input)),
        );
        $fields = array_values(array_unique($fields));
        sort($fields);

        return $fields;
    }
}
