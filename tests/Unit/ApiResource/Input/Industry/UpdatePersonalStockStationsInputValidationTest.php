<?php

declare(strict_types=1);

namespace App\Tests\Unit\ApiResource\Input\Industry;

use App\ApiResource\Input\Industry\UpdatePersonalStockStationsInput;
use App\Tests\Unit\ApiResource\Input\Industry\Project\PropertyPathsOfViolations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[CoversClass(UpdatePersonalStockStationsInput::class)]
#[Group('issue-2198')]
final class UpdatePersonalStockStationsInputValidationTest extends TestCase
{
    use PropertyPathsOfViolations;

    private const int MAXIMUM_STATIONS = 100;
    private const int FIRST_STATION_ID = 60_000_001;
    private const int STRUCTURE_ID_BEYOND_INT4 = 1_030_000_000_123;

    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    public function testAListOfStationsAndStructuresIsValid(): void
    {
        self::assertSame([], $this->violationPathsOf([60_003_760, self::STRUCTURE_ID_BEYOND_INT4]));
    }

    public function testAnEmptyListIsValid(): void
    {
        self::assertSame([], $this->violationPathsOf([]));
    }

    public function testAHundredStationsAreValid(): void
    {
        self::assertSame([], $this->violationPathsOf($this->stations(self::MAXIMUM_STATIONS)));
    }

    public function testAHundredAndOneStationsAreRefused(): void
    {
        self::assertSame(['locationIds'], $this->violationPathsOf($this->stations(self::MAXIMUM_STATIONS + 1)));
    }

    public function testADuplicatedStationIsRefused(): void
    {
        self::assertSame(['locationIds'], $this->violationPathsOf([60_003_760, 60_008_494, 60_003_760]));
    }

    public function testZeroIsRefused(): void
    {
        self::assertSame(['locationIds[1]'], $this->violationPathsOf([60_003_760, 0]));
    }

    public function testANegativeValueIsRefused(): void
    {
        self::assertSame(['locationIds[0]'], $this->violationPathsOf([-60_003_760]));
    }

    public function testAStringValueIsRefused(): void
    {
        self::assertSame(['locationIds[0]'], $this->violationPathsOf(['Jita']));
    }

    public function testABodyWithoutLocationIdsIsRefused(): void
    {
        self::assertSame(['locationIds'], $this->uniquePropertyPathsOf($this->validator->validate(new UpdatePersonalStockStationsInput())));
    }

    private function violationPathsOf(array $locationIds): array
    {
        $input = new UpdatePersonalStockStationsInput();
        $input->locationIds = $locationIds;

        return $this->uniquePropertyPathsOf($this->validator->validate($input));
    }

    private function stations(int $count): array
    {
        return range(self::FIRST_STATION_ID, self::FIRST_STATION_ID + $count - 1);
    }
}
