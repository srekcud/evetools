<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Timing;

use App\Doctrine\Timing\TimedEntityManager;
use App\Entity\User;
use App\Service\Timing\RequestTiming;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\ORM\NativeQuery;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\ResultSetMapping;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-2043')]
final class HydrationTimingTest extends IntegrationTestCase
{
    private const int GENERATED_ROWS = 60_000;
    private const float HYDRATION_FLOOR_MS = 1.0;

    public function testTheEntityManagerOfTheApplicationIsTheTimedOne(): void
    {
        self::assertInstanceOf(TimedEntityManager::class, $this->em);
    }

    public function testHydratingARowSetIsTimed(): void
    {
        $timing = self::getContainer()->get(RequestTiming::class);
        $timing->reset();

        $rows = $this->generatedRows()->getScalarResult();

        self::assertCount(self::GENERATED_ROWS, $rows);
        self::assertGreaterThanOrEqual(self::HYDRATION_FLOOR_MS, $this->hydrationMilliseconds($timing));
    }

    public function testIteratingAResultIsTimedToo(): void
    {
        $timing = self::getContainer()->get(RequestTiming::class);
        $timing->reset();

        $count = 0;
        foreach ($this->generatedRows()->toIterable([], Query::HYDRATE_SCALAR) as $row) {
            ++$count;
        }

        self::assertSame(self::GENERATED_ROWS, $count);
        self::assertGreaterThanOrEqual(self::HYDRATION_FLOOR_MS, $this->hydrationMilliseconds($timing));
    }

    public function testRowsAreNotTimedTwiceWhenHydratedAsEntities(): void
    {
        $user = $this->createUser();
        $this->em->flush();
        $this->em->clear();
        $timing = self::getContainer()->get(RequestTiming::class);
        $timing->reset();

        $found = $this->em->createQuery('SELECT u FROM '.User::class.' u WHERE u.id = :id')
            ->setParameter('id', $user->getId())
            ->getSingleResult();

        self::assertInstanceOf(User::class, $found);
        self::assertLessThan(1000.0, $this->hydrationMilliseconds($timing));
    }

    public function testNothingIsTimedWhenNothingIsHydrated(): void
    {
        $timing = self::getContainer()->get(RequestTiming::class);
        $timing->reset();

        $this->em->getConnection()->executeQuery('SELECT 1')->free();

        self::assertSame(0.0, $this->hydrationMilliseconds($timing));
    }

    private function generatedRows(): NativeQuery
    {
        $mapping = new ResultSetMapping();
        $mapping->addScalarResult('n', 'n', 'integer');

        return $this->em->createNativeQuery('SELECT g AS n FROM generate_series(1, '.self::GENERATED_ROWS.') g', $mapping);
    }

    private function hydrationMilliseconds(RequestTiming $timing): float
    {
        $header = $timing->headerValue(600_000.0);
        self::assertSame(1, preg_match('/hydrate;dur=(\d+\.\d)/', $header, $matches), $header);

        return (float) $matches[1];
    }
}
