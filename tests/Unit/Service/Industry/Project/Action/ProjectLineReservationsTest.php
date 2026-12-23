<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectLineReservation;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectLineReservationRepository;
use App\Service\Industry\Project\Action\ProjectLineReservations;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Unit\State\Provider\Industry\Project\BuildsWorkshopProjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectLineReservations::class)]
#[Group('issue-1542')]
final class ProjectLineReservationsTest extends TestCase
{
    use BuildsLineReservations;
    use BuildsWorkshopProjects;

    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int TRITANIUM_RESERVED = 70;
    private const int PYERITE_RESERVED = 25;

    private int $reservationReads = 0;
    private ReadScopeMemory $memory;
    private ProjectLineReservations $reservations;
    private IndustryProject $firstBatch;
    private IndustryProject $secondBatch;

    protected function setUp(): void
    {
        $owner = new User();
        $this->firstBatch = $this->workshopProject('First batch', ProjectStatus::InProgress, $owner);
        $this->secondBatch = $this->workshopProject('Second batch', ProjectStatus::InProgress, $owner);
        $tritanium = $this->materialOf($this->firstBatch, self::TRITANIUM_TYPE_ID, 'Tritanium', 500, 0);
        $pyerite = $this->materialOf($this->secondBatch, self::PYERITE_TYPE_ID, 'Pyerite', 900, 0);
        $heldByProject = [
            $this->firstBatch->getId()->toRfc4122() => [$this->reservationOf($tritanium, $this->reserverNamed('Reserver A'), self::TRITANIUM_RESERVED)],
            $this->secondBatch->getId()->toRfc4122() => [$this->reservationOf($pyerite, $this->reserverNamed('Reserver B'), self::PYERITE_RESERVED)],
        ];

        $repository = $this->createStub(IndustryProjectLineReservationRepository::class);
        $repository->method('findByProject')->willReturnCallback(function (IndustryProject $project) use ($heldByProject): array {
            ++$this->reservationReads;

            return $heldByProject[$project->getId()->toRfc4122()];
        });
        $this->memory = new ReadScopeMemory();
        $this->reservations = new ProjectLineReservations($repository, $this->memory);
    }

    public function testWithinAScopeTheReservationsOfAProjectAreReadOnce(): void
    {
        $quantities = $this->memory->within(fn (): array => [
            $this->quantitiesOf($this->reservations->of($this->firstBatch)),
            $this->quantitiesOf($this->reservations->of($this->firstBatch)),
            $this->quantitiesOf($this->reservations->of($this->firstBatch)),
        ]);

        self::assertSame([[self::TRITANIUM_RESERVED], [self::TRITANIUM_RESERVED], [self::TRITANIUM_RESERVED]], $quantities);
        self::assertSame(1, $this->reservationReads);
    }

    public function testWithinAScopeEachProjectKeepsItsOwnReservations(): void
    {
        $quantities = $this->memory->within(fn (): array => [
            $this->quantitiesOf($this->reservations->of($this->firstBatch)),
            $this->quantitiesOf($this->reservations->of($this->secondBatch)),
            $this->quantitiesOf($this->reservations->of($this->firstBatch)),
            $this->quantitiesOf($this->reservations->of($this->secondBatch)),
        ]);

        self::assertSame([[self::TRITANIUM_RESERVED], [self::PYERITE_RESERVED], [self::TRITANIUM_RESERVED], [self::PYERITE_RESERVED]], $quantities);
        self::assertSame(2, $this->reservationReads);
    }

    public function testOutsideAScopeTwoReadsOfTheSameProjectAreTwoReads(): void
    {
        $this->reservations->of($this->firstBatch);
        $this->reservations->of($this->firstBatch);

        self::assertSame(2, $this->reservationReads);
    }

    public function testTheReservationsAreReadAgainInTheNextScope(): void
    {
        $this->memory->within(fn (): array => $this->reservations->of($this->firstBatch));
        $this->memory->within(fn (): array => $this->reservations->of($this->firstBatch));

        self::assertSame(2, $this->reservationReads);
    }

    private function quantitiesOf(array $reservations): array
    {
        return array_map(static fn (IndustryProjectLineReservation $reservation): int => $reservation->getQuantity(), $reservations);
    }
}
