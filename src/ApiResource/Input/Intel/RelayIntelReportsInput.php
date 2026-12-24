<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Intel;

use Symfony\Component\Validator\Constraints as Assert;

class RelayIntelReportsInput
{
    public const int MAXIMUM_REPORTS_PER_BATCH = 20;

    /** @var list<mixed> */
    #[Assert\Count(min: 1, max: self::MAXIMUM_REPORTS_PER_BATCH)]
    #[Assert\All([new Assert\Type(RelayedIntelReportInput::class)])]
    #[Assert\Valid]
    public array $reports = [];

    /** @param array<array-key, mixed> $reports */
    public function setReports(array $reports): void
    {
        $this->reports = array_values(array_map(
            static fn (mixed $report): mixed => \is_array($report) ? RelayedIntelReportInput::fromArray($report) : $report,
            $reports,
        ));
    }
}
