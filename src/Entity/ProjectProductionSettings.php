<?php

declare(strict_types=1);

namespace App\Entity;

final class ProjectProductionSettings
{
    private function __construct()
    {
    }

    public static function defaults(): self
    {
        return new self();
    }

    /**
     * @param array<string, array{structureId: string, recommendedStructureId: string|null}> $workStations
     */
    public function withWorkStations(array $workStations): self
    {
        return $this;
    }

    public function withAcceptsOutsideFavoriteSystem(bool $acceptsOutsideFavoriteSystem): self
    {
        return $this;
    }

    public function withMinimumOutsideSaving(float $minimumOutsideSaving): self
    {
        return $this;
    }

    public function withExcludesInvention(bool $excludesInvention): self
    {
        return $this;
    }

    /**
     * @param list<int>|null $producerCharacterIds
     */
    public function withProducerCharacterIds(?array $producerCharacterIds): self
    {
        return $this;
    }

    /**
     * @param int[] $blacklistGroupIds
     */
    public function withBlacklistGroupIds(array $blacklistGroupIds): self
    {
        return $this;
    }

    /**
     * @param int[] $blacklistTypeIds
     */
    public function withBlacklistTypeIds(array $blacklistTypeIds): self
    {
        return $this;
    }

    /**
     * @param array<string, int|float>|null $lineRentalRatesOverride
     */
    public function withLineRentalRatesOverride(?array $lineRentalRatesOverride): self
    {
        return $this;
    }

    /**
     * @return array<string, array{structureId: string, recommendedStructureId: string|null}>
     */
    public function getWorkStations(): array
    {
        return [];
    }

    public function isAcceptsOutsideFavoriteSystem(): bool
    {
        return false;
    }

    public function getMinimumOutsideSaving(): float
    {
        return IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING;
    }

    public function isExcludesInvention(): bool
    {
        return false;
    }

    /**
     * @return list<int>|null
     */
    public function getProducerCharacterIds(): ?array
    {
        return null;
    }

    /**
     * @return int[]
     */
    public function getBlacklistGroupIds(): array
    {
        return [];
    }

    /**
     * @return int[]
     */
    public function getBlacklistTypeIds(): array
    {
        return [];
    }

    /**
     * @return array<string, int|float>|null
     */
    public function getLineRentalRatesOverride(): ?array
    {
        return null;
    }
}
