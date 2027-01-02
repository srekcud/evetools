<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryUserSettings;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use App\Industry\Domain\RawMaterialSafetyMargin;

class CreateProjectInput
{
    private const int MAXIMUM_TEXT_LENGTH = 255;
    private const int MAXIMUM_PRODUCER_CHARACTERS = 50;
    private const int MAXIMUM_MATERIAL_EFFICIENCY = 10;
    private const int MAXIMUM_TIME_EFFICIENCY = 20;
    private const int MAXIMUM_RUNS = 100000;
    private const int MAXIMUM_BLACKLIST_ENTRIES = 200;
    private const int MAXIMUM_CONTAINER_NAMES = 20;
    private const int MAXIMUM_ITEMS = 500;
    private const int MAXIMUM_DISTINCT_PRODUCTS = 100;

    #[Assert\Length(max: 255)]
    public ?string $name = null;

    /** @var list<array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int, inventionSourceTypeId?: ?int, inventionDecryptorTypeId?: ?int}> */
    #[Assert\NotBlank]
    #[Assert\Count(min: 1, max: self::MAXIMUM_ITEMS)]
    #[Assert\All([
        new Assert\Sequentially([
            new Assert\NotNull(),
            new Assert\Type('array'),
            new Assert\Collection(fields: [
                'typeId' => new Assert\Required([new Assert\NotNull(), new Assert\Type('int'), new Assert\PositiveOrZero()]),
                'typeName' => new Assert\Required([new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(max: self::MAXIMUM_TEXT_LENGTH)]),
                'meLevel' => new Assert\Required([new Assert\NotNull(), new Assert\Type('int'), new Assert\Range(min: 0, max: self::MAXIMUM_MATERIAL_EFFICIENCY)]),
                'teLevel' => new Assert\Required([new Assert\NotNull(), new Assert\Type('int'), new Assert\Range(min: 0, max: self::MAXIMUM_TIME_EFFICIENCY)]),
                'runs' => new Assert\Required([new Assert\NotNull(), new Assert\Type('int'), new Assert\Range(min: 1, max: self::MAXIMUM_RUNS)]),
                'inventionSourceTypeId' => new Assert\Optional([new Assert\Type('int'), new Assert\Positive()]),
                'inventionDecryptorTypeId' => new Assert\Optional([new Assert\Type('int'), new Assert\Positive()]),
            ]),
        ]),
    ])]
    public array $items = [];

    /** @var int[] */
    #[Assert\Count(max: self::MAXIMUM_BLACKLIST_ENTRIES)]
    public array $blacklistGroupIds = [];

    /** @var int[] */
    #[Assert\Count(max: self::MAXIMUM_BLACKLIST_ENTRIES)]
    public array $blacklistTypeIds = [];

    /** @var string[] Category keys like 'fuel_blocks', 'advanced_components' */
    #[Assert\Count(max: self::MAXIMUM_BLACKLIST_ENTRIES)]
    public array $blacklistCategoryKeys = [];

    /** @var list<string> */
    #[Assert\Count(max: self::MAXIMUM_CONTAINER_NAMES)]
    #[Assert\All([new Assert\Type('string'), new Assert\Length(max: self::MAXIMUM_TEXT_LENGTH)])]
    public array $containerNames = [];

    /** @var array<string, int>|null */
    public ?array $lineRentalRatesOverride = null;

    #[Assert\Range(min: 0, max: ProjectFees::MAXIMUM_PERCENT)]
    public ?float $brokerFeePercent = null;

    #[Assert\Range(min: 0, max: ProjectFees::MAXIMUM_PERCENT)]
    public ?float $salesTaxPercent = null;

    public bool $private = true;

    public bool $personalUse = false;

    public bool $acceptsOutsideFavoriteSystem = false;

    public ?bool $excludesInvention = null;

    /** @var list<int>|null */
    #[Assert\Count(min: 1, max: self::MAXIMUM_PRODUCER_CHARACTERS)]
    #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
    public ?array $producerCharacterIds = null;

    #[Assert\PositiveOrZero]
    public float $minimumOutsideSaving = IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING;

    #[Assert\GreaterThanOrEqual(IndustryUserSettings::MINIMUM_MAX_JOB_DURATION_DAYS)]
    #[Assert\LessThanOrEqual(IndustryUserSettings::MAXIMUM_MAX_JOB_DURATION_DAYS)]
    public ?float $maxJobDurationDays = null;

    #[Assert\Range(min: RawMaterialSafetyMargin::MINIMUM_PERCENT, max: RawMaterialSafetyMargin::MAXIMUM_PERCENT)]
    public ?int $rawMaterialSafetyMarginPercent = null;

    public bool $fixedRuns = false;

    #[Assert\Uuid]
    public ?string $templateId = null;

    #[Assert\Positive]
    public ?int $sellStructureId = null;

    #[Assert\Callback]
    public function validateTheSumOfTheRuns(ExecutionContextInterface $context): void
    {
        $sumOfTheRuns = array_sum(array_map(self::validRunsOf(...), $this->items));

        if ($sumOfTheRuns > self::MAXIMUM_RUNS) {
            $context->buildViolation(sprintf('The runs of all the items add up to more than %d.', self::MAXIMUM_RUNS))->atPath('items')->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateTheNumberOfDistinctProducts(ExecutionContextInterface $context): void
    {
        $distinctProducts = array_unique(array_filter(array_map(self::productKeyOf(...), $this->items)));

        if (\count($distinctProducts) > self::MAXIMUM_DISTINCT_PRODUCTS) {
            $context->buildViolation(sprintf('The items cover more than %d different products or efficiencies.', self::MAXIMUM_DISTINCT_PRODUCTS))->atPath('items')->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateTheSumOfTheFees(ExecutionContextInterface $context): void
    {
        ProjectFees::validateSentFees($this->brokerFeePercent, $this->salesTaxPercent, $context);
    }

    private static function productKeyOf(mixed $item): ?string
    {
        if (!is_array($item)) {
            return null;
        }

        $product = [$item['typeId'] ?? null, $item['meLevel'] ?? null, $item['teLevel'] ?? null, $item['inventionDecryptorTypeId'] ?? null];
        if (0 === $product[0]) {
            $product[0] = $item['typeName'] ?? null;
        }

        return serialize($product);
    }

    private static function validRunsOf(mixed $item): int
    {
        if (!is_array($item) || !isset($item['runs']) || !is_int($item['runs']) || $item['runs'] < 1) {
            return 0;
        }

        return $item['runs'];
    }
}
