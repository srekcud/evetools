<?php

declare(strict_types=1);

namespace App\Entity;

use App\Industry\Domain\RawMaterialSafetyMargin;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class ProjectProductionSettings
{
    /**
     * @param array<string, array{structureId: string, recommendedStructureId: string|null}>|null $workStations
     * @param list<int>|null $producerCharacterIds
     * @param int[] $blacklistGroupIds
     * @param int[] $blacklistTypeIds
     * @param array<string, int|float>|null $lineRentalRatesOverride
     */
    private function __construct(
        #[ORM\Column(type: 'json', nullable: true)]
        private ?array $workStations,
        #[ORM\Column(type: 'boolean', options: ['default' => false])]
        private bool $acceptsOutsideFavoriteSystem,
        #[ORM\Column(type: 'float', options: ['default' => IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING])]
        private float $minimumOutsideSaving,
        #[ORM\Column(type: 'boolean', options: ['default' => false])]
        private bool $excludesInvention,
        #[ORM\Column(type: 'json', nullable: true)]
        private ?array $producerCharacterIds,
        #[ORM\Column(type: 'json')]
        private array $blacklistGroupIds,
        #[ORM\Column(type: 'json')]
        private array $blacklistTypeIds,
        #[ORM\Column(type: 'json', nullable: true)]
        private ?array $lineRentalRatesOverride,
        #[ORM\Column(type: 'float', nullable: true)]
        private ?float $maxJobDurationDays,
        #[ORM\Column(type: 'boolean', options: ['default' => false])]
        private bool $fixedRuns,
        #[ORM\Column(type: 'integer', nullable: true)]
        private ?int $rawMaterialSafetyMarginPercent,
    ) {
    }

    public static function defaults(): self
    {
        return new self(null, false, IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING, false, null, [], [], null, null, false, null);
    }

    /**
     * @param array<string, array{structureId: string, recommendedStructureId: string|null}> $workStations
     */
    public function withWorkStations(array $workStations): self
    {
        $changed = clone $this;
        $changed->workStations = [] === $workStations ? null : $workStations;

        return $changed;
    }

    public function withAcceptsOutsideFavoriteSystem(bool $acceptsOutsideFavoriteSystem): self
    {
        $changed = clone $this;
        $changed->acceptsOutsideFavoriteSystem = $acceptsOutsideFavoriteSystem;

        return $changed;
    }

    public function withMinimumOutsideSaving(float $minimumOutsideSaving): self
    {
        if (!is_finite($minimumOutsideSaving) || $minimumOutsideSaving < 0.0) {
            throw new \InvalidArgumentException('The minimum outside saving must be a finite number of at least 0.');
        }

        $changed = clone $this;
        $changed->minimumOutsideSaving = $minimumOutsideSaving;

        return $changed;
    }

    public function withExcludesInvention(bool $excludesInvention): self
    {
        $changed = clone $this;
        $changed->excludesInvention = $excludesInvention;

        return $changed;
    }

    /**
     * @param list<int>|null $producerCharacterIds
     */
    public function withProducerCharacterIds(?array $producerCharacterIds): self
    {
        if (null !== $producerCharacterIds) {
            self::guardProducerCharacterIds($producerCharacterIds);
        }

        $changed = clone $this;
        $changed->producerCharacterIds = $producerCharacterIds;

        return $changed;
    }

    /**
     * @param int[] $blacklistGroupIds
     */
    public function withBlacklistGroupIds(array $blacklistGroupIds): self
    {
        $changed = clone $this;
        $changed->blacklistGroupIds = array_values(array_unique($blacklistGroupIds));

        return $changed;
    }

    /**
     * @param int[] $blacklistTypeIds
     */
    public function withBlacklistTypeIds(array $blacklistTypeIds): self
    {
        $changed = clone $this;
        $changed->blacklistTypeIds = array_values(array_unique($blacklistTypeIds));

        return $changed;
    }

    /**
     * @param array<string, int|float>|null $lineRentalRatesOverride
     */
    public function withLineRentalRatesOverride(?array $lineRentalRatesOverride): self
    {
        if (null !== $lineRentalRatesOverride) {
            self::guardLineRentalRates($lineRentalRatesOverride);
        }

        $changed = clone $this;
        $changed->lineRentalRatesOverride = $lineRentalRatesOverride;

        return $changed;
    }

    public function withMaxJobDurationDays(?float $maxJobDurationDays): self
    {
        if (null !== $maxJobDurationDays && !($maxJobDurationDays >= IndustryUserSettings::MINIMUM_MAX_JOB_DURATION_DAYS && $maxJobDurationDays <= IndustryUserSettings::MAXIMUM_MAX_JOB_DURATION_DAYS)) {
            throw new \InvalidArgumentException('The maximum job duration is out of range.');
        }

        $changed = clone $this;
        $changed->maxJobDurationDays = $maxJobDurationDays;

        return $changed;
    }

    public function withRawMaterialSafetyMargin(?RawMaterialSafetyMargin $margin): self
    {
        $changed = clone $this;
        $changed->rawMaterialSafetyMarginPercent = $margin?->percent;

        return $changed;
    }

    public function getRawMaterialSafetyMargin(): ?RawMaterialSafetyMargin
    {
        return null === $this->rawMaterialSafetyMarginPercent ? null : new RawMaterialSafetyMargin($this->rawMaterialSafetyMarginPercent);
    }

    public function withFixedRuns(bool $fixedRuns): self
    {
        $changed = clone $this;
        $changed->fixedRuns = $fixedRuns;

        return $changed;
    }

    public function isFixedRuns(): bool
    {
        return $this->fixedRuns;
    }

    public function allowsStoredPlan(): bool
    {
        return $this->fixedRuns && !$this->acceptsOutsideFavoriteSystem;
    }

    public function getMaxJobDurationDays(): ?float
    {
        return $this->maxJobDurationDays;
    }

    /**
     * @return array<string, array{structureId: string, recommendedStructureId: string|null}>
     */
    public function getWorkStations(): array
    {
        return $this->workStations ?? [];
    }

    public function isAcceptsOutsideFavoriteSystem(): bool
    {
        return $this->acceptsOutsideFavoriteSystem;
    }

    public function getMinimumOutsideSaving(): float
    {
        return $this->minimumOutsideSaving;
    }

    public function isExcludesInvention(): bool
    {
        return $this->excludesInvention;
    }

    /**
     * @return list<int>|null
     */
    public function getProducerCharacterIds(): ?array
    {
        return $this->producerCharacterIds;
    }

    /**
     * @return int[]
     */
    public function getBlacklistGroupIds(): array
    {
        return $this->blacklistGroupIds;
    }

    /**
     * @return int[]
     */
    public function getBlacklistTypeIds(): array
    {
        return $this->blacklistTypeIds;
    }

    /**
     * @return array<string, int|float>|null
     */
    public function getLineRentalRatesOverride(): ?array
    {
        return $this->lineRentalRatesOverride;
    }

    /**
     * @param list<int> $producerCharacterIds
     */
    private static function guardProducerCharacterIds(array $producerCharacterIds): void
    {
        if ([] === $producerCharacterIds) {
            throw new \InvalidArgumentException('The producer characters must be null or a non-empty list.');
        }

        if (count(array_unique($producerCharacterIds)) !== count($producerCharacterIds)) {
            throw new \InvalidArgumentException('The producer characters must not contain duplicates.');
        }

        foreach ($producerCharacterIds as $producerCharacterId) {
            if ($producerCharacterId <= 0) {
                throw new \InvalidArgumentException('Each producer character identifier must be positive.');
            }
        }
    }

    /**
     * @param array<string, int|float> $lineRentalRates
     */
    private static function guardLineRentalRates(array $lineRentalRates): void
    {
        foreach ($lineRentalRates as $lineRentalRate) {
            if (!is_finite((float) $lineRentalRate) || $lineRentalRate < 0) {
                throw new \InvalidArgumentException('Each line rental rate must be a finite number of at least 0.');
            }
        }
    }
}
