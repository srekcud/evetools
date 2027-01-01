<?php

declare(strict_types=1);

namespace App\Tests\Integration\CorporationStructure;

use App\Entity\CorporationStructure;
use App\Entity\StructureFuelAlert;
use App\Entity\User;
use App\Enum\StructureFuelStage;
use App\Service\Account\AccountDeletionService;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

#[CoversNothing]
#[Group('issue-2210')]
final class CorporationStructurePersistenceTest extends IntegrationTestCase
{
    private const int CORPORATION_A = 98_210_001;
    private const int CORPORATION_B = 98_210_002;
    private const int ROCK_HOLLOW_ID = 1_035_210_000_101;
    private const int DEEP_CORE_ID = 1_035_210_000_102;

    public function testAStructureIsStoredWithItsFuelExpiryOfflineServicesAndUnknownFieldsAsNull(): void
    {
        $this->em->persist($this->structure(self::CORPORATION_A, self::ROCK_HOLLOW_ID, '2027-01-03T12:00:00+00:00'));
        $this->em->persist((new CorporationStructure())
            ->setCorporationId(self::CORPORATION_A)
            ->setStructureId(self::DEEP_CORE_ID)
            ->setOfflineServiceNames([])
            ->setSyncedAt(new \DateTimeImmutable('2027-01-01T11:30:00+00:00')));
        $this->flushAndClear();

        $rockHollow = $this->em->getRepository(CorporationStructure::class)->findOneBy(['structureId' => self::ROCK_HOLLOW_ID]);
        $deepCore = $this->em->getRepository(CorporationStructure::class)->findOneBy(['structureId' => self::DEEP_CORE_ID]);

        self::assertNotNull($rockHollow);
        self::assertNotNull($deepCore);
        self::assertSame(
            [self::CORPORATION_A, 'NOL-M9 - Rock Hollow', 35_835, 30_004_712, 'shield_vulnerable', '2027-01-03T12:00:00+00:00', ['Reprocessing', 'Market'], '2027-01-01T11:30:00+00:00'],
            [
                $rockHollow->getCorporationId(),
                $rockHollow->getName(),
                $rockHollow->getTypeId(),
                $rockHollow->getSystemId(),
                $rockHollow->getState(),
                $rockHollow->getFuelExpiresAt()?->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
                $rockHollow->getOfflineServiceNames(),
                $rockHollow->getSyncedAt()->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
            ],
        );
        self::assertSame([null, null, null, null, null, []], [$deepCore->getName(), $deepCore->getTypeId(), $deepCore->getSystemId(), $deepCore->getState(), $deepCore->getFuelExpiresAt(), $deepCore->getOfflineServiceNames()]);
    }

    public function testTwoStructureRowsCannotShareAStructureIdEvenInDifferentCorporations(): void
    {
        $this->em->persist($this->structure(self::CORPORATION_A, self::ROCK_HOLLOW_ID, '2027-01-03T12:00:00+00:00'));
        $this->em->persist($this->structure(self::CORPORATION_B, self::ROCK_HOLLOW_ID, '2027-01-03T12:00:00+00:00'));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->em->flush();
    }

    public function testAFuelAlertIsUniquePerUserStructureAndStage(): void
    {
        $ilyra = $this->createUser();
        $this->em->persist($this->alert($ilyra, self::ROCK_HOLLOW_ID, StructureFuelStage::ThreeDays));
        $this->em->persist($this->alert($ilyra, self::ROCK_HOLLOW_ID, StructureFuelStage::ThreeDays));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->em->flush();
    }

    public function testTheSameStructureCanBeAlertedOncePerUserAndPerStage(): void
    {
        $ilyra = $this->createUser();
        $aurel = $this->createUser();
        $this->em->persist($this->alert($ilyra, self::ROCK_HOLLOW_ID, StructureFuelStage::Week));
        $this->em->persist($this->alert($ilyra, self::ROCK_HOLLOW_ID, StructureFuelStage::ThreeDays));
        $this->em->persist($this->alert($aurel, self::ROCK_HOLLOW_ID, StructureFuelStage::Week));
        $this->em->persist($this->alert($ilyra, self::DEEP_CORE_ID, StructureFuelStage::Week));

        $this->em->flush();

        self::assertSame(4, $this->alertCount());
    }

    public function testAFuelAlertIsKeptWhenItsStructureRowDisappears(): void
    {
        $ilyra = $this->createUser();
        $structure = $this->structure(self::CORPORATION_A, self::ROCK_HOLLOW_ID, '2027-01-03T12:00:00+00:00');
        $this->em->persist($structure);
        $this->em->persist($this->alert($ilyra, self::ROCK_HOLLOW_ID, StructureFuelStage::ThreeDays));
        $this->em->flush();

        $this->em->remove($structure);
        $this->em->flush();

        self::assertSame(1, $this->alertCount());
    }

    public function testDeletingAnAccountDeletesItsFuelAlertsAndKeepsThoseOfTheOtherAccounts(): void
    {
        $ilyra = $this->createUser();
        $aurel = $this->createUser();
        $this->em->persist($this->alert($ilyra, self::ROCK_HOLLOW_ID, StructureFuelStage::Week));
        $this->em->persist($this->alert($ilyra, self::ROCK_HOLLOW_ID, StructureFuelStage::Day));
        $this->em->persist($this->alert($aurel, self::ROCK_HOLLOW_ID, StructureFuelStage::Week));
        $this->flushAndClear();
        $ilyraId = (string) $ilyra->getId();
        $aurelId = (string) $aurel->getId();

        $deletedAccount = $this->em->find(User::class, $ilyraId);
        \assert($deletedAccount instanceof User);
        self::getContainer()->get(AccountDeletionService::class)->delete($deletedAccount);

        self::assertSame(
            ['alerts of the deleted account' => 0, 'alerts of the other account' => 1],
            ['alerts of the deleted account' => $this->alertCountOf($ilyraId), 'alerts of the other account' => $this->alertCountOf($aurelId)],
        );
    }

    private function structure(int $corporationId, int $structureId, string $fuelExpiresAt): CorporationStructure
    {
        return (new CorporationStructure())
            ->setCorporationId($corporationId)
            ->setStructureId($structureId)
            ->setName('NOL-M9 - Rock Hollow')
            ->setTypeId(35_835)
            ->setSystemId(30_004_712)
            ->setState('shield_vulnerable')
            ->setFuelExpiresAt(new \DateTimeImmutable($fuelExpiresAt))
            ->setOfflineServiceNames(['Reprocessing', 'Market'])
            ->setSyncedAt(new \DateTimeImmutable('2027-01-01T11:30:00+00:00'));
    }

    private function alert(User $user, int $structureId, StructureFuelStage $stage): StructureFuelAlert
    {
        return (new StructureFuelAlert())
            ->setUser($user)
            ->setStructureId($structureId)
            ->setStage($stage)
            ->setFuelExpiresAt(new \DateTimeImmutable('2027-01-03T12:00:00+00:00'))
            ->setSentAt(new \DateTimeImmutable('2027-01-01T12:00:00+00:00'));
    }

    private function alertCount(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM structure_fuel_alerts');
    }

    private function alertCountOf(string $userId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM structure_fuel_alerts WHERE user_id = :userId', ['userId' => $userId]);
    }
}
