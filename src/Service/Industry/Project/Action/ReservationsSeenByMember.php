<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectLineReservation;
use App\Entity\User;
use App\Service\Industry\Project\PilotName;

final readonly class ReservationsSeenByMember
{
    /**
     * @param array<string, list<ReservationHeldByOther>> $othersByLineId
     * @param array<string, true> $lineIdsHeldByViewer
     */
    private function __construct(
        private array $othersByLineId,
        private array $lineIdsHeldByViewer,
    ) {
    }

    /**
     * @param IndustryProjectLineReservation[] $reservations
     */
    public static function of(array $reservations, User $viewer): self
    {
        $othersByLineId = [];
        $lineIdsHeldByViewer = [];
        foreach ($reservations as $reservation) {
            $lineId = $reservation->getBomLine()->getId()->toRfc4122();
            $holder = $reservation->getParticipant()->getUser();
            if ($holder === $viewer) {
                $lineIdsHeldByViewer[$lineId] = true;

                continue;
            }

            $othersByLineId[$lineId][] = new ReservationHeldByOther(PilotName::of($holder), $reservation->getQuantity());
        }

        return new self($othersByLineId, $lineIdsHeldByViewer);
    }

    /**
     * @return list<ReservationHeldByOther>
     */
    public function heldByOthersOn(IndustryProjectBomLine $line): array
    {
        return $this->othersByLineId[$line->getId()->toRfc4122()] ?? [];
    }

    public function quantityHeldByOthersOn(IndustryProjectBomLine $line): int
    {
        return array_sum(array_map(static fn (ReservationHeldByOther $held): int => $held->quantity, $this->heldByOthersOn($line)));
    }

    public function isHeldByViewerOn(IndustryProjectBomLine $line): bool
    {
        return isset($this->lineIdsHeldByViewer[$line->getId()->toRfc4122()]);
    }
}
