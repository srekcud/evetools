<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Dto\OrderPosition;
use App\Entity\CachedCharacterOrder;
use App\Entity\CachedIndustryJob;
use App\Entity\IndustryStockpileTarget;
use App\Entity\Sde\IndustryActivityProduct;
use App\Enum\OrderPositionState;
use App\Tests\Functional\Api\Industry\Project\BuildsIshtarGroupProject;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2216')]
final class StockpileIncomingStockApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;

    private const int ISHTAR_BLUEPRINT_TYPE_ID = 12006;
    private const int TARGET_QUANTITY = 10;
    private const int RUNNING_RUNS = 3;
    private const int OPEN_ORDER_VOLUME = 4;
    private const int JITA_STATION_ID = 60_003_760;
    private const string ENDPOINT = '/api/industry/stockpile-status';

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->em->persist((new IndustryActivityProduct())->setTypeId(self::ISHTAR_BLUEPRINT_TYPE_ID)->setActivityId(1)->setProductTypeId(self::ISHTAR_TYPE_ID)->setQuantity(1));
        $this->em->persist((new IndustryStockpileTarget())
            ->setUser($this->owner)
            ->setTypeId(self::ISHTAR_TYPE_ID)
            ->setTypeName('Ishtar')
            ->setTargetQuantity(self::TARGET_QUANTITY)
            ->setStage('final_product'));
        $this->em->persist((new CachedIndustryJob())
            ->setCharacter($this->owner->getMainCharacter())
            ->setJobId(7_216_001)
            ->setActivityId(1)
            ->setBlueprintTypeId(self::ISHTAR_BLUEPRINT_TYPE_ID)
            ->setProductTypeId(self::ISHTAR_TYPE_ID)
            ->setRuns(self::RUNNING_RUNS)
            ->setStatus('active')
            ->setStartDate(new \DateTimeImmutable('2027-01-01T08:00:00+00:00'))
            ->setEndDate(new \DateTimeImmutable('2027-01-03T08:00:00+00:00')));
        $this->em->persist((new CachedCharacterOrder())
            ->setCharacter($this->owner->getMainCharacter())
            ->setOrderId(7_216_002)
            ->setTypeId(self::ISHTAR_TYPE_ID)
            ->setLocationId(self::JITA_STATION_ID)
            ->setPrice(1_000.0)
            ->setVolumeRemain(self::OPEN_ORDER_VOLUME)
            ->setVolumeTotal(self::OPEN_ORDER_VOLUME)
            ->setIssuedAt(new \DateTimeImmutable('2027-01-01T08:00:00+00:00'))
            ->setSyncedAt(new \DateTimeImmutable('2027-01-01T09:00:00+00:00'))
            ->setPosition(new OrderPosition(OrderPositionState::First, 1, 1_000.0, null, null)));
        $this->em->flush();
    }

    public function testWithoutTheQueryParametersOnlyTheHangarCounts(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(200);
        $item = $this->responseJson()['stages']['final_product']['items'][0];
        self::assertSame([0, 0, 0, self::TARGET_QUANTITY], [$item['stock'], $item['inProduction'], $item['onSale'], $item['deficit']]);
        self::assertSame(['runningJobs' => false, 'sellOrders' => false, 'charactersToReconnect' => [], 'jobsWithUnknownOutput' => 0], $this->responseJson()['incomingSources']);
    }

    public function testBothSourcesCountTheRunningOutputAndTheOpenOrders(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', self::ENDPOINT.'?runningJobs=1&sellOrders=1');

        self::assertResponseStatusCodeSame(200);
        $item = $this->responseJson()['stages']['final_product']['items'][0];
        self::assertSame(
            [self::RUNNING_RUNS + self::OPEN_ORDER_VOLUME, self::RUNNING_RUNS, self::OPEN_ORDER_VOLUME, self::TARGET_QUANTITY - self::RUNNING_RUNS - self::OPEN_ORDER_VOLUME],
            [$item['stock'], $item['inProduction'], $item['onSale'], $item['deficit']],
        );
    }

    public function testEachSourceCanBeCheckedAlone(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', self::ENDPOINT.'?runningJobs=1');
        $jobsOnly = $this->responseJson()['stages']['final_product']['items'][0];
        $this->actAs($this->owner);
        $this->request('GET', self::ENDPOINT.'?sellOrders=1');
        $ordersOnly = $this->responseJson()['stages']['final_product']['items'][0];

        self::assertSame([self::RUNNING_RUNS, 0], [$jobsOnly['inProduction'], $jobsOnly['onSale']]);
        self::assertSame([0, self::OPEN_ORDER_VOLUME], [$ordersOnly['inProduction'], $ordersOnly['onSale']]);
    }

    public function testAnotherPilotNeverCountsTheJobsAndOrdersOfTheOwner(): void
    {
        $this->actAs($this->outsider);
        $this->request('GET', self::ENDPOINT.'?runningJobs=1&sellOrders=1');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, $this->responseJson()['targetCount']);
        self::assertTrue($this->responseJson()['incomingSources']['runningJobs']);
    }
}
