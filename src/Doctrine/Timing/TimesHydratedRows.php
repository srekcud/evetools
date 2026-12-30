<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use App\Service\Timing\RequestTiming;
use App\Service\Timing\Stopwatch;

trait TimesHydratedRows
{
    private RequestTiming $timing;

    public function timeWith(RequestTiming $timing): static
    {
        $this->timing = $timing;

        return $this;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<mixed>         $result
     */
    protected function hydrateRowData(array $row, array &$result): void
    {
        Stopwatch::measure(
            function () use ($row, &$result): void {
                parent::hydrateRowData($row, $result);
            },
            $this->timing->recordHydration(...),
        );
    }
}
