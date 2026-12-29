<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class ProjectSaleSettings
{
    public const float MAXIMUM_PERCENT = 100.0;

    private function __construct(
        #[ORM\Column(type: 'bigint', nullable: true)]
        private ?int $sellStructureId,
        #[ORM\Column(type: 'string', length: 255, nullable: true)]
        private ?string $sellStructureName,
        #[ORM\Column(type: 'float', nullable: true)]
        private ?float $brokerFeePercent,
        #[ORM\Column(type: 'float', nullable: true)]
        private ?float $salesTaxPercent,
    ) {
    }

    public static function unset(): self
    {
        return new self(null, null, null, null);
    }

    public function withFees(?float $brokerFeePercent, ?float $salesTaxPercent): self
    {
        self::guardPercent($brokerFeePercent, 'broker fee');
        self::guardPercent($salesTaxPercent, 'sales tax');
        if (null !== $brokerFeePercent && null !== $salesTaxPercent && $brokerFeePercent + $salesTaxPercent > self::MAXIMUM_PERCENT) {
            throw new \InvalidArgumentException(sprintf('The broker fee and the sales tax must not add up to more than %s percent.', self::MAXIMUM_PERCENT));
        }

        return new self($this->sellStructureId, $this->sellStructureName, $brokerFeePercent, $salesTaxPercent);
    }

    public function sellingAt(int $structureId, string $structureName): self
    {
        if ($structureId <= 0) {
            throw new \InvalidArgumentException('The sell structure identifier must be positive.');
        }

        return new self($structureId, $structureName, $this->brokerFeePercent, $this->salesTaxPercent);
    }

    public function sellingNowhere(): self
    {
        return new self(null, null, $this->brokerFeePercent, $this->salesTaxPercent);
    }

    public function getSellStructureId(): ?int
    {
        return $this->sellStructureId;
    }

    public function getSellStructureName(): ?string
    {
        return $this->sellStructureName;
    }

    public function getBrokerFeePercent(): ?float
    {
        return $this->brokerFeePercent;
    }

    public function getSalesTaxPercent(): ?float
    {
        return $this->salesTaxPercent;
    }

    private static function guardPercent(?float $percent, string $label): void
    {
        if (null === $percent) {
            return;
        }

        if (!is_finite($percent) || $percent < 0.0 || $percent > self::MAXIMUM_PERCENT) {
            throw new \InvalidArgumentException(sprintf('The %s must be between 0 and %s percent.', $label, self::MAXIMUM_PERCENT));
        }
    }
}
