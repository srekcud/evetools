<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Tests\Functional\Api\Industry\Project\BuildsIshtarGroupProject;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1490')]
final class ProjectCreationRelicApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use SeedsJitaOrderBooksAndCostIndices;

    private const int RELIC_PRODUCT = 990_490_001;
    private const int RELIC_PRODUCT_BLUEPRINT = 990_490_011;
    private const int INTACT_RELIC = 990_490_021;
    private const int MALFUNCTIONING_RELIC = 990_490_022;
    private const int DATACORE = 990_490_031;
    private const int FIXTURE_ORE = 990_490_101;
    private const int MANUFACTURING_ACTIVITY = 1;
    private const int INVENTION_ACTIVITY = 8;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->recordEsiRequestsInsteadOfSendingThem();
        $this->seedProductInventedFromTwoRelics();
        $this->seedJitaSellOrderBooks([
            self::FIXTURE_ORE => [['price' => 12.5, 'volume' => 1_000_000]],
            self::DATACORE => [['price' => 1_000.0, 'volume' => 1_000_000]],
            self::INTACT_RELIC => [['price' => 5_000_000.0, 'volume' => 1_000]],
            self::MALFUNCTIONING_RELIC => [['price' => 2_000_000.0, 'volume' => 1_000]],
        ]);
    }

    public function testProjectCreatedWithAChosenRelicKeepsItAndPlansTheInventionOnThatRelic(): void
    {
        $this->actAs($this->owner);
        $this->request('POST', '/api/industry/projects', ['name' => 'Relic run', 'items' => [$this->item(['inventionSourceTypeId' => self::MALFUNCTIONING_RELIC])]]);

        self::assertResponseStatusCodeSame(201);
        $projectId = $this->responseJson()['id'];
        self::assertSame(
            [self::MALFUNCTIONING_RELIC],
            array_map('intval', self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT invention_source_type_id FROM industry_project_products WHERE project_id = ?', [$projectId])),
        );
        self::assertSame([self::MALFUNCTIONING_RELIC], $this->relicTypeIdsOfTheBom($projectId));
    }

    public function testProjectCreatedWithoutAChosenRelicPlansTheInventionOnTheDefaultRelicAndStoresNone(): void
    {
        $this->actAs($this->owner);
        $this->request('POST', '/api/industry/projects', ['name' => 'Default relic run', 'items' => [$this->item()]]);

        self::assertResponseStatusCodeSame(201);
        $projectId = $this->responseJson()['id'];
        self::assertSame(
            [null],
            self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT invention_source_type_id FROM industry_project_products WHERE project_id = ?', [$projectId]),
        );
        self::assertSame([self::INTACT_RELIC], $this->relicTypeIdsOfTheBom($projectId));
    }

    public function testCreationWithATypeThatIsNotARelicOfTheProductIsRefusedAndCreatesNoProject(): void
    {
        $this->actAs($this->owner);
        $this->request('POST', '/api/industry/projects', ['name' => 'Wrong relic', 'items' => [$this->item(['inventionSourceTypeId' => self::FIXTURE_ORE])]]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, (int) self::getContainer()->get(Connection::class)->fetchOne("SELECT COUNT(*) FROM industry_projects WHERE name = 'Wrong relic'"));
    }

    public function testRelicsOfAProductAreListedDefaultFirstAndAProductWithoutRelicHasNone(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', '/api/industry/products/'.self::RELIC_PRODUCT.'/relics');
        self::assertResponseStatusCodeSame(200);
        $withRelics = $this->responseJson();

        $this->actAs($this->owner);
        $this->request('GET', '/api/industry/products/'.self::FIXTURE_ORE.'/relics');
        self::assertResponseStatusCodeSame(200);
        $withoutRelic = $this->responseJson();

        self::assertSame(
            [[self::INTACT_RELIC, 'Fixture Intact Relic', 20], [self::MALFUNCTIONING_RELIC, 'Fixture Malfunctioning Relic', 10]],
            array_map(static fn (array $relic): array => [$relic['typeId'], $relic['name'], $relic['runs']], $withRelics['relics']),
        );
        self::assertSame([], $withoutRelic['relics']);
    }

    private function item(array $changes = []): array
    {
        return array_merge(['typeId' => self::RELIC_PRODUCT, 'typeName' => 'Fixture Relic Product', 'meLevel' => 0, 'teLevel' => 0, 'runs' => 20], $changes);
    }

    private function relicTypeIdsOfTheBom(string $projectId): array
    {
        $this->actAs($this->owner);
        $this->request('GET', '/api/industry/projects/'.$projectId.'/bom');
        self::assertResponseStatusCodeSame(200);

        return array_values(array_map(
            static fn (array $line): int => $line['typeId'],
            array_filter($this->responseJson(), static fn (array $line): bool => !$line['isJob'] && \in_array($line['typeId'], [self::INTACT_RELIC, self::MALFUNCTIONING_RELIC], true)),
        ));
    }

    private function seedProductInventedFromTwoRelics(): void
    {
        $category = (new InvCategory())->setCategoryId(990_490_900)->setCategoryName('Fixture Category 1490')->setPublished(true);
        $group = (new InvGroup())->setGroupId(990_490_901)->setGroupName('Fixture Group 1490')->setCategory($category)->setPublished(true);
        $this->em->persist($category);
        $this->em->persist($group);
        foreach ([
            self::RELIC_PRODUCT => 'Fixture Relic Product',
            self::INTACT_RELIC => 'Fixture Intact Relic',
            self::MALFUNCTIONING_RELIC => 'Fixture Malfunctioning Relic',
            self::DATACORE => 'Fixture Datacore',
            self::FIXTURE_ORE => 'Fixture Ore',
        ] as $typeId => $typeName) {
            $this->em->persist((new InvType())->setTypeId($typeId)->setTypeName($typeName)->setGroup($group)->setPublished(true));
        }
        $this->em->flush();

        $connection = self::getContainer()->get(Connection::class);
        $connection->insert('sde_industry_blueprints', ['type_id' => self::RELIC_PRODUCT_BLUEPRINT, 'max_production_limit' => 200]);
        $connection->insert('sde_industry_activities', ['type_id' => self::RELIC_PRODUCT_BLUEPRINT, 'activity_id' => self::MANUFACTURING_ACTIVITY, 'time' => 900]);
        $connection->insert('sde_industry_activity_products', ['type_id' => self::RELIC_PRODUCT_BLUEPRINT, 'activity_id' => self::MANUFACTURING_ACTIVITY, 'product_type_id' => self::RELIC_PRODUCT, 'quantity' => 1]);
        $connection->insert('sde_industry_activity_materials', ['type_id' => self::RELIC_PRODUCT_BLUEPRINT, 'activity_id' => self::MANUFACTURING_ACTIVITY, 'material_type_id' => self::FIXTURE_ORE, 'quantity' => 100]);
        foreach ([self::INTACT_RELIC => [20, 0.26], self::MALFUNCTIONING_RELIC => [10, 0.21]] as $relicTypeId => [$runs, $probability]) {
            $connection->insert('sde_industry_activities', ['type_id' => $relicTypeId, 'activity_id' => self::INVENTION_ACTIVITY, 'time' => 600]);
            $connection->insert('sde_industry_activity_materials', ['type_id' => $relicTypeId, 'activity_id' => self::INVENTION_ACTIVITY, 'material_type_id' => self::DATACORE, 'quantity' => 2]);
            $connection->insert('sde_industry_activity_products', ['type_id' => $relicTypeId, 'activity_id' => self::INVENTION_ACTIVITY, 'product_type_id' => self::RELIC_PRODUCT_BLUEPRINT, 'quantity' => $runs, 'probability' => $probability]);
        }
    }
}
