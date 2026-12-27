<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryProjectPurchase;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1852')]
final class ProjectBomQueryCountApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;

    private const int FIRST_EXTRA_TYPE_ID = 999_852_100;
    private const int EXTRA_LINES_OF_EACH_KIND = 4;

    private const string STATIC_DATA_TABLE_PATTERN = '/\\bsde_/';

    private int $nextEsiJobId = 718_520_001;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $reactionLine = $this->addJobLine($this->ishtarBatch, self::FIRST_EXTRA_TYPE_ID, 'Reaction product', 'component', 2, 400, 0, 0, self::ISHTAR_TYPE_ID)->setActivityType('reaction');
        $this->linkJob($this->ramJobLine);
        $this->linkJob($reactionLine);
        $this->purchaseOn($this->tritaniumLine, 250, 4.15);
        $this->em->flush();
    }

    public function testBomRunsAsManyQueriesHoweverManyLinesHavePurchasesJobMatchesAndJobProducts(): void
    {
        $queriesBefore = $this->queriesOfBomRead();
        self::assertCount(6, $this->responseJson());

        $this->ishtarBatch = $this->em->find($this->ishtarBatch::class, $this->ishtarBatch->getId());
        for ($index = 1; $index <= self::EXTRA_LINES_OF_EACH_KIND; ++$index) {
            $manufactured = $this->addJobLine($this->ishtarBatch, self::FIRST_EXTRA_TYPE_ID + $index, 'Component '.$index, 'component', 2 + $index, 20 + $index, 10, 20, self::ISHTAR_TYPE_ID);
            $reacted = $this->addJobLine($this->ishtarBatch, self::FIRST_EXTRA_TYPE_ID + 50 + $index, 'Composite '.$index, 'component', 5 + $index, 60 + $index, 0, 0, self::ISHTAR_TYPE_ID)->setActivityType('reaction');
            $material = $this->addMaterialLine($this->ishtarBatch, self::FIRST_EXTRA_TYPE_ID + 70 + $index, 'Material '.$index, 900 + $index, 7.5);
            $this->linkJob($manufactured);
            $this->linkJob($reacted);
            $this->purchaseOn($manufactured, 3 + $index, 11.0);
            $this->purchaseOn($material, 70 + $index, 7.25);
        }
        $this->em->flush();

        $queriesAfter = $this->queriesOfBomRead();
        self::assertCount(6 + 3 * self::EXTRA_LINES_OF_EACH_KIND, $this->responseJson());

        self::assertCount(\count($this->projectQueries($queriesBefore)), $this->projectQueries($queriesAfter));
    }

    private function projectQueries(array $queries): array
    {
        return array_values(array_filter($queries, static fn (string $sql): bool => 1 !== preg_match(self::STATIC_DATA_TABLE_PATTERN, $sql)));
    }

    private function linkJob(IndustryProjectBomLine $line): void
    {
        $link = (new IndustryProjectJobMatch())->setEsiJobId($this->nextEsiJobId++)->setRuns(1)->setStatus('active')->setManual(true);
        $line->addJobMatch($link);
        $this->em->persist($link);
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

    private function queriesOfBomRead(): array
    {
        $uri = $this->projectUri($this->ishtarBatch).'/bom';
        $this->em->clear();
        $this->actAs($this->owner);
        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', $uri));
        self::assertResponseStatusCodeSame(200);

        return $queries;
    }
}
