<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CachedStructure;
use App\Entity\CorporationMiningExtraction;
use App\Entity\CorporationMiningSyncState;
use App\Entity\MiningEntry;
use App\Entity\MiningOperation;
use App\Entity\MiningOperationCharacter;
use App\Entity\MiningOperationMember;
use App\Entity\MiningOperationRecurrence;
use App\Entity\MoonComposition;
use App\Entity\MoonObserverRecord;
use App\Entity\MoonRefineryFollow;
use App\Entity\MoonTaxRefinerySetting;
use App\Entity\MoonTaxSyncState;
use App\Entity\ReprocessingProfile;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\User;
use App\Entity\UserLedgerSettings;
use App\Enum\MiningOperationMemberRole;
use App\Enum\MiningOperationMemberStatus;
use App\Enum\MiningOperationRecurrenceKind;
use App\Enum\MiningOperationStatus;
use App\Enum\MiningOperationVisibility;
use App\Enum\MiningSplitMode;
use App\Enum\MoonTaxPeriodKind;
use App\Enum\ReprocessingLocation;
use App\Service\Mining\ReprocessingYieldCalculator;
use App\Service\MoonTax\MoonTaxStatementCloser;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoMining
{
    private const array LEDGER_ORE_TYPE_IDS = [1230, 1228, 1224];
    private const array MOON_ORE_TYPE_IDS = [45490, 45492, 45494];
    private const int LEDGER_DAYS = 30;
    private const int LEDGER_DAY_STEP = 2;
    private const int BASE_MINED_QUANTITY = 9_000;
    private const int MINED_QUANTITY_STEP = 1_700;
    private const int FIRST_MOON_ID = 40009100;
    private const array MOON_COMPOSITION_SHARES = [0.45, 0.35, 0.20];
    private const array REFINERIES = [
        ['name' => 'Perimeter - Lantern Deepworks First Refinery', 'moon' => 'Perimeter I - Moon 1', 'arrival' => '+5 hours'],
        ['name' => 'Perimeter - The Long Haul Drill Platform', 'moon' => 'Perimeter II - Moon 3', 'arrival' => '+3 days'],
    ];
    private const int WALLET_DIVISION = 1;
    private const array TAX_RATES_PERCENT = ['r4' => 5.0, 'r8' => 7.0, 'r16' => 10.0, 'r32' => 12.0, 'r64' => 15.0];
    private const int REPROCESSING_SKILL_LEVEL = 5;
    private const int REPROCESSING_IMPLANT_PERCENT = 0;
    private const string RUNNING_OPERATION_LABEL = 'Veldspar run in Perimeter';
    private const string RUNNING_OPERATION_START = '-2 hours';
    private const string OPERATION_LABEL = 'Saturday moon mining with the newcomers';
    private const string NEXT_OPERATION = 'next saturday 19:00 UTC';
    private const string LAST_MONTH = 'first day of last month 12:00 UTC';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MoonTaxStatementCloser $statementCloser,
        private ReprocessingYieldCalculator $yieldCalculator,
        private DemoReference $reference,
    ) {
    }

    public function seed(DemoWorld $world): void
    {
        $this->seedLedger($world);
        $this->seedReprocessing($world);
        $this->seedOperation($world);
        $this->seedRunningOperation($world);
        $this->seedRefineries($world->owner);
        $this->seedMoonTax($world);
        $this->entityManager->flush();
        $this->statementCloser->close(DemoCast::CORPORATION_ID);
    }

    private function seedLedger(DemoWorld $world): void
    {
        for ($daysAgo = 1; $daysAgo <= self::LEDGER_DAYS; $daysAgo += self::LEDGER_DAY_STEP) {
            foreach ($world->ownerCharacters as $index => $character) {
                $oreTypeId = self::LEDGER_ORE_TYPE_IDS[($daysAgo + $index) % \count(self::LEDGER_ORE_TYPE_IDS)];
                $entry = (new MiningEntry())
                    ->setUser($world->owner)
                    ->setCharacterId($character->getEveCharacterId())
                    ->setCharacterName($character->getName())
                    ->setDate(new \DateTimeImmutable(sprintf('-%d days midnight', $daysAgo)))
                    ->setTypeId($oreTypeId)
                    ->setTypeName($this->reference->typeName($oreTypeId))
                    ->setSolarSystemId(DemoCast::SOLAR_SYSTEM_ID)
                    ->setSolarSystemName(DemoCast::SOLAR_SYSTEM_NAME)
                    ->setQuantity(self::BASE_MINED_QUANTITY + self::MINED_QUANTITY_STEP * (($daysAgo + $index) % 5))
                    ->setUnitPrice($this->reference->jitaPrice($oreTypeId))
                    ->setUsage($daysAgo % 3 === 0 ? MiningEntry::USAGE_SOLD : MiningEntry::USAGE_INDUSTRY)
                    ->setSyncedAt(new \DateTimeImmutable());
                $this->entityManager->persist($entry);
            }
        }
    }

    private function seedReprocessing(DemoWorld $world): void
    {
        $this->entityManager->persist((new UserLedgerSettings())
            ->setUser($world->owner)
            ->setLastMiningSyncAt(new \DateTimeImmutable()));

        $skillTypeId = $this->reference->oreProcessingSkillTypeId(self::LEDGER_ORE_TYPE_IDS[0]);
        $this->entityManager->persist((new ReprocessingProfile())
            ->setUser($world->owner)
            ->setCharacter($world->ownerCharacters[0])
            ->setOreProcessingSkillTypeId($skillTypeId)
            ->setLocation(ReprocessingLocation::NpcStation)
            ->setImplantPercent(self::REPROCESSING_IMPLANT_PERCENT)
            ->setReprocessingLevel(self::REPROCESSING_SKILL_LEVEL)
            ->setReprocessingEfficiencyLevel(self::REPROCESSING_SKILL_LEVEL)
            ->setOreProcessingLevel(self::REPROCESSING_SKILL_LEVEL)
            ->setOreProcessingLevels([$skillTypeId => self::REPROCESSING_SKILL_LEVEL])
            ->setReprocessYield($this->yieldCalculator->calculate(
                self::REPROCESSING_SKILL_LEVEL,
                self::REPROCESSING_SKILL_LEVEL,
                self::REPROCESSING_SKILL_LEVEL,
                ReprocessingLocation::NpcStation,
                null,
                null,
                self::REPROCESSING_IMPLANT_PERCENT,
            ))
            ->setComputedAt(new \DateTimeImmutable()));
    }

    private function seedRunningOperation(DemoWorld $world): void
    {
        $operation = (new MiningOperation())
            ->setOwner($world->owner)
            ->setLabel(self::RUNNING_OPERATION_LABEL)
            ->setPlannedStartAt(new \DateTimeImmutable(self::RUNNING_OPERATION_START))
            ->setVisibility(MiningOperationVisibility::Corporation)
            ->setSplitMode(MiningSplitMode::ValueProrata)
            ->setCorporationId(DemoCast::CORPORATION_ID);
        $operation->start(
            new \DateTimeImmutable(self::RUNNING_OPERATION_START),
            $this->entityManager->find(MapSolarSystem::class, DemoCast::SOLAR_SYSTEM_ID),
        );
        $this->entityManager->persist($operation);

        $this->enrol($operation, $world->owner, MiningOperationMemberRole::Owner);
        foreach ($world->participants as $participant) {
            $this->enrol($operation, $participant, MiningOperationMemberRole::Member);
        }
    }

    private function seedOperation(DemoWorld $world): void
    {
        $startAt = new \DateTimeImmutable(self::NEXT_OPERATION);
        $recurrence = (new MiningOperationRecurrence())
            ->setOwner($world->owner)
            ->setKind(MiningOperationRecurrenceKind::Weekly)
            ->setLabel(self::OPERATION_LABEL)
            ->setVisibility(MiningOperationVisibility::Corporation)
            ->setSplitMode(MiningSplitMode::ValueProrata)
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setAnchorAt($startAt);
        $this->entityManager->persist($recurrence);

        $operation = (new MiningOperation())
            ->setOwner($world->owner)
            ->setLabel(self::OPERATION_LABEL)
            ->setPlannedStartAt($startAt)
            ->setStatus(MiningOperationStatus::Planned)
            ->setVisibility(MiningOperationVisibility::Corporation)
            ->setSplitMode(MiningSplitMode::ValueProrata)
            ->setCorporationId(DemoCast::CORPORATION_ID);
        $operation->setRecurrence($recurrence);
        $this->entityManager->persist($operation);

        $this->enrol($operation, $world->owner, MiningOperationMemberRole::Owner);
        foreach ($world->participants as $participant) {
            $this->enrol($operation, $participant, MiningOperationMemberRole::Member);
        }
    }

    private function enrol(MiningOperation $operation, User $user, MiningOperationMemberRole $role): void
    {
        $member = (new MiningOperationMember())
            ->setOperation($operation)
            ->setUser($user)
            ->setRole($role)
            ->setStatus(MiningOperationMemberStatus::Accepted);
        $operation->addMember($member);
        $this->entityManager->persist($member);
        foreach ($user->getCharacters() as $character) {
            $this->entityManager->persist(new MiningOperationCharacter($member, $character));
        }
    }

    private function seedRefineries(User $owner): void
    {
        foreach (self::REFINERIES as $index => $refinery) {
            $structureId = DemoCast::FIRST_STRUCTURE_ID + $index;
            $arrival = new \DateTimeImmutable($refinery['arrival']);

            $structure = (new CachedStructure())
                ->setStructureId($structureId)
                ->setName($refinery['name'])
                ->setSolarSystemId(DemoCast::SOLAR_SYSTEM_ID)
                ->setOwnerCorporationId(DemoCast::CORPORATION_ID);
            $this->entityManager->persist($structure);

            $extraction = (new CorporationMiningExtraction())
                ->setCorporationId(DemoCast::CORPORATION_ID)
                ->setStructureId($structureId)
                ->setMoonId(self::FIRST_MOON_ID + $index)
                ->setExtractionStartTime($arrival->modify('-14 days'))
                ->setChunkArrivalTime($arrival)
                ->setNaturalDecayTime($arrival->modify('+3 days'))
                ->setStructureName($refinery['name'])
                ->setSolarSystemId(DemoCast::SOLAR_SYSTEM_ID)
                ->setSolarSystemName(DemoCast::SOLAR_SYSTEM_NAME)
                ->setMoonName($refinery['moon']);
            $this->entityManager->persist($extraction);
            $this->entityManager->persist($this->moonComposition($owner, $extraction->getMoonId(), $index));

            $follow = (new MoonRefineryFollow())
                ->setUser($owner)
                ->setCorporationId(DemoCast::CORPORATION_ID)
                ->setStructureId($structureId)
                ->setCreatedAt(new \DateTimeImmutable());
            $this->entityManager->persist($follow);
        }

        $this->entityManager->persist((new CorporationMiningSyncState())
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setLastAttemptAt(new \DateTimeImmutable())
            ->setLastSuccessAt(new \DateTimeImmutable()));
    }

    private function moonComposition(User $owner, int $moonId, int $index): MoonComposition
    {
        $typeIds = self::MOON_ORE_TYPE_IDS;
        $lines = [];
        foreach (self::MOON_COMPOSITION_SHARES as $position => $share) {
            $lines[] = ['typeId' => $typeIds[($position + $index) % \count($typeIds)], 'share' => $share];
        }

        return (new MoonComposition())
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setMoonId($moonId)
            ->setRecordedBy($owner)
            ->setRecordedAt(new \DateTimeImmutable())
            ->setLines($lines);
    }

    private function seedMoonTax(DemoWorld $world): void
    {
        $this->entityManager->persist((new MoonTaxRefinerySetting())
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setStructureId(DemoCast::FIRST_STRUCTURE_ID)
            ->setOpenToAlliance(true)
            ->setPeriod(MoonTaxPeriodKind::Monthly)
            ->setRateR4(self::TAX_RATES_PERCENT['r4'])
            ->setRateR8(self::TAX_RATES_PERCENT['r8'])
            ->setRateR16(self::TAX_RATES_PERCENT['r16'])
            ->setRateR32(self::TAX_RATES_PERCENT['r32'])
            ->setRateR64(self::TAX_RATES_PERCENT['r64'])
            ->setWalletDivision(self::WALLET_DIVISION));
        $this->entityManager->persist((new MoonTaxSyncState())
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setObserversSyncedAt(new \DateTimeImmutable())
            ->setWalletSyncedAt(new \DateTimeImmutable()));

        $minedAt = new \DateTimeImmutable(self::LAST_MONTH);
        $miners = [...$world->ownerCharacters];
        foreach ($world->participants as $participant) {
            array_push($miners, ...$participant->getCharacters()->getValues());
        }
        foreach ($miners as $index => $character) {
            $this->entityManager->persist((new MoonObserverRecord())
                ->setCorporationId(DemoCast::CORPORATION_ID)
                ->setObserverId(DemoCast::FIRST_STRUCTURE_ID)
                ->setCharacterId($character->getEveCharacterId())
                ->setTypeId(self::MOON_ORE_TYPE_IDS[$index % \count(self::MOON_ORE_TYPE_IDS)])
                ->setLastUpdated($minedAt->modify(sprintf('+%d days', $index * 3)))
                ->setQuantity(self::BASE_MINED_QUANTITY + self::MINED_QUANTITY_STEP * $index)
                ->setRecordedCorporationId(DemoCast::CORPORATION_ID));
        }
    }
}
