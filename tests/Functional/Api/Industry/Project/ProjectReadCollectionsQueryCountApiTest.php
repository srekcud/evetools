<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryProjectPurchase;
use App\Entity\Sde\InvType;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1569')]
final class ProjectReadCollectionsQueryCountApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;
    use SeedsIshtarBlueprintsAndTheProjectProduct;

    private const string JOB_MATCHES_TABLE_PATTERN = '/industry_project_job_matches/';
    private const string PURCHASES_TABLE_PATTERN = '/industry_project_purchases/';
    private const int EXTRA_JOB_LINES = 12;
    private const int EXTRA_TRITANIUM_LINES = 5;
    private const int FIRST_EXTRA_JOB_TYPE_ID = 60_000;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->seedIshtarBlueprintsAndTheProjectProduct();
        $componentGroup = $this->em->find(InvType::class, self::RAM_STARSHIP_TECH_TYPE_ID)->getGroup();
        for ($index = 0; $index < self::EXTRA_JOB_LINES; ++$index) {
            $typeId = self::FIRST_EXTRA_JOB_TYPE_ID + $index;
            $this->em->persist((new InvType())->setTypeId($typeId)->setTypeName('Component '.$typeId)->setGroup($componentGroup));
            $this->addJobLine($this->ishtarBatch, $typeId, 'Component '.$typeId, 'component', 2 + $index, 20 + $index, 10, 20, self::ISHTAR_TYPE_ID);
        }
        $lastTritaniumLine = $this->tritaniumLine;
        for ($index = 0; $index < self::EXTRA_TRITANIUM_LINES; ++$index) {
            $lastTritaniumLine = $this->addMaterialLine($this->ishtarBatch, self::TRITANIUM_TYPE_ID, 'Tritanium', 700 + $index, 4.3);
        }
        $this->purchaseOn($lastTritaniumLine, 250, 4.15);
        $this->purchaseOn($this->morphiteLine, 40, 18_250.0);
        $this->em->flush();
    }

    public function testStationQuantitiesReadTheJobLinksOfEveryLineInOneQuery(): void
    {
        $this->addJobLinkOnTheRamLine();

        $queries = $this->queriesOfRead('station-quantities');

        self::assertCount(5 + self::EXTRA_JOB_LINES, $this->responseJson());
        self::assertCount(1, $this->queriesMatching($queries, self::JOB_MATCHES_TABLE_PATTERN));
    }

    public function testTransportLegsReadTheJobLinksAndThePurchasesOfEveryLineInOneQueryEach(): void
    {
        $this->addJobLinkOnTheRamLine();

        $queries = $this->queriesOfRead('transport-legs');

        self::assertSame($this->ishtarBatch->getId()->toRfc4122(), $this->responseJson()['id']);
        self::assertCount(1, $this->queriesMatching($queries, self::JOB_MATCHES_TABLE_PATTERN));
        self::assertCount(1, $this->queriesMatching($queries, self::PURCHASES_TABLE_PATTERN));
    }

    public function testWorkStationsReadTheJobLinksAndThePurchasesOfEveryLineInOneQueryEachWhateverTheTypesOfWork(): void
    {
        $queries = $this->queriesOfRead('work-stations');

        self::assertSame(
            [['components', 'purchase_made'], ['final_products', 'purchase_made']],
            array_map(static fn (array $workType): array => [$workType['workType'], $workType['lockReason']], $this->responseJson()['workTypes']),
        );
        self::assertCount(1, $this->queriesMatching($queries, self::JOB_MATCHES_TABLE_PATTERN));
        self::assertCount(1, $this->queriesMatching($queries, self::PURCHASES_TABLE_PATTERN));
    }

    private function purchaseOn(IndustryProjectBomLine $line, int $quantity, float $unitPrice): void
    {
        $purchase = (new IndustryProjectPurchase())
            ->setTypeId($line->getTypeId())
            ->setQuantity($quantity)
            ->setUnitPrice($unitPrice)
            ->setTotalPrice($quantity * $unitPrice)
            ->setSource('manual');
        $line->addPurchase($purchase);
        $this->em->persist($purchase);
    }

    private function addJobLinkOnTheRamLine(): void
    {
        $link = (new IndustryProjectJobMatch())->setEsiJobId(715_690_001)->setRuns(self::RAM_RUNS)->setStatus('active')->setManual(true);
        $this->ramJobLine->addJobMatch($link);
        $this->em->persist($link);
        $this->em->flush();
    }

    private function queriesOfRead(string $resource): array
    {
        $uri = $this->projectUri($this->ishtarBatch).'/'.$resource;
        $this->em->clear();
        $this->actAs($this->owner);
        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', $uri));
        self::assertResponseStatusCodeSame(200);

        return $queries;
    }
}
