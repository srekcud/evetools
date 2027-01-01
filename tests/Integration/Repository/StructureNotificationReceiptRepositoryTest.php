<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\StructureNotificationReceipt;
use App\Entity\User;
use App\Repository\StructureNotificationReceiptRepository;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-2211')]
final class StructureNotificationReceiptRepositoryTest extends IntegrationTestCase
{
    private const string PURGE_THRESHOLD = '2026-12-02 06:00:00';
    private const int BEYOND_INT4_NOTIFICATION_ID = 2_900_000_001;

    private StructureNotificationReceiptRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(StructureNotificationReceiptRepository::class);
    }

    public function testHasReceiptIsTrueOnlyForTheUserAndNotificationIdThatWereRecorded(): void
    {
        $ilyra = $this->createUser();
        $torvald = $this->createUser();
        $this->em->persist(new StructureNotificationReceipt($ilyra, self::BEYOND_INT4_NOTIFICATION_ID, new \DateTimeImmutable('2026-12-30 10:00:00')));
        $this->em->persist(new StructureNotificationReceipt($torvald, 1_729_211_101, new \DateTimeImmutable('2026-12-30 10:00:00')));
        $ilyraId = $ilyra->getId();
        $torvaldId = $torvald->getId();
        $this->flushAndClear();
        $ilyra = $this->em->find(User::class, $ilyraId);
        $torvald = $this->em->find(User::class, $torvaldId);

        self::assertTrue($this->repository->hasReceipt($ilyra, self::BEYOND_INT4_NOTIFICATION_ID));
        self::assertFalse($this->repository->hasReceipt($ilyra, 1_729_211_101));
        self::assertTrue($this->repository->hasReceipt($torvald, 1_729_211_101));
        self::assertFalse($this->repository->hasReceipt($torvald, self::BEYOND_INT4_NOTIFICATION_ID));
        self::assertFalse($this->repository->hasReceipt($ilyra, 1_729_211_102));
    }

    public function testDeleteOlderThanRemovesReceiptsReceivedStrictlyBeforeTheThresholdForEveryUser(): void
    {
        $ilyra = $this->createUser();
        $torvald = $this->createUser();
        $this->em->persist(new StructureNotificationReceipt($ilyra, 1_729_211_201, new \DateTimeImmutable('2026-11-01 06:00:00')));
        $this->em->persist(new StructureNotificationReceipt($torvald, 1_729_211_202, new \DateTimeImmutable('2026-12-02 05:59:59')));
        $this->em->persist(new StructureNotificationReceipt($ilyra, 1_729_211_203, new \DateTimeImmutable(self::PURGE_THRESHOLD)));
        $this->em->persist(new StructureNotificationReceipt($torvald, 1_729_211_204, new \DateTimeImmutable('2026-12-30 17:30:00')));
        $this->flushAndClear();

        $deleted = $this->repository->deleteOlderThan(new \DateTimeImmutable(self::PURGE_THRESHOLD));

        self::assertSame(2, $deleted);
        $remaining = array_map(
            static fn (StructureNotificationReceipt $receipt): int => $receipt->getNotificationId(),
            $this->repository->findAll(),
        );
        sort($remaining);
        self::assertSame([1_729_211_203, 1_729_211_204], $remaining);
    }

    public function testTheSameNotificationCannotBeRecordedTwiceForAUser(): void
    {
        $user = $this->createUser();
        $this->em->persist(new StructureNotificationReceipt($user, 1_729_211_301, new \DateTimeImmutable('2026-12-30 10:00:00')));
        $this->em->flush();
        $this->em->persist(new StructureNotificationReceipt($user, 1_729_211_301, new \DateTimeImmutable('2026-12-30 10:05:00')));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->em->flush();
    }

    public function testTheSameNotificationCanBeRecordedForTwoUsers(): void
    {
        $ilyra = $this->createUser();
        $torvald = $this->createUser();
        $this->em->persist(new StructureNotificationReceipt($ilyra, 1_729_211_302, new \DateTimeImmutable('2026-12-30 10:00:00')));
        $this->em->persist(new StructureNotificationReceipt($torvald, 1_729_211_302, new \DateTimeImmutable('2026-12-30 10:00:00')));
        $this->flushAndClear();

        self::assertCount(2, $this->repository->findAll());
    }
}
