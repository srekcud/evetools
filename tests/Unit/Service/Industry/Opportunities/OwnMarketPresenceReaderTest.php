<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Opportunities;

use App\Constant\EveConstants;
use App\Entity\CachedCharacterOrder;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectSale;
use App\Entity\ProjectLifecycle;
use App\Entity\ProjectSaleSettings;
use App\Entity\ProjectUsage;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Repository\CachedCharacterOrderRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Opportunities\OwnMarketPresence;
use App\Service\Industry\Opportunities\OwnMarketPresenceReader;
use App\Service\Industry\Opportunities\OwnUnits;
use App\Service\Industry\Project\SellStructure;
use App\Service\Industry\Project\UnsoldProductsOfProject;
use App\Service\Industry\SellOrders\ProjectSellOrdersReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(OwnMarketPresenceReader::class)]
#[CoversClass(OwnMarketPresence::class)]
#[CoversClass(OwnUnits::class)]
#[Group('issue-2215')]
final class OwnMarketPresenceReaderTest extends TestCase
{
    private const int HAMMERHEAD_TYPE_ID = 2_446;
    private const int HOBGOBLIN_TYPE_ID = 2_454;
    private const int CAPITAL_HUB_ID = 1_035_466_617_946;
    private const int OTHER_STRUCTURE_ID = 1_035_466_000_001;

    private User $user;
    private Character $main;
    private Character $alt;

    /** @var list<CachedCharacterOrder> */
    private array $orders = [];

    /** @var list<IndustryProject> */
    private array $ownedProjects = [];

    /** @var list<IndustryProject> */
    private array $participatedProjects = [];

    /** @var list<string> */
    private array $charactersToReconnect = [];

    protected function setUp(): void
    {
        $this->main = (new Character())->setEveCharacterId(1)->setName('Aria Solberg');
        $this->alt = (new Character())->setEveCharacterId(2)->setName('Brann Holt');
        $this->user = new User();
        $this->user->addCharacter($this->main);
        $this->user->addCharacter($this->alt);
    }

    public function testOpenSellOrdersOfAllMyCharactersAreSummedOnTheMarketOfTheirLocation(): void
    {
        $this->orders = [
            $this->order($this->main, self::HAMMERHEAD_TYPE_ID, EveConstants::JITA_STATION_ID, 30),
            $this->order($this->alt, self::HAMMERHEAD_TYPE_ID, EveConstants::JITA_STATION_ID, 20),
            $this->order($this->main, self::HAMMERHEAD_TYPE_ID, self::CAPITAL_HUB_ID, 7),
            $this->order($this->main, self::HOBGOBLIN_TYPE_ID, EveConstants::JITA_STATION_ID, 5),
        ];

        $presence = $this->presence();

        self::assertEquals(new OwnUnits(50, 0), $presence->unitsOf('jita', self::HAMMERHEAD_TYPE_ID));
        self::assertEquals(new OwnUnits(7, 0), $presence->unitsOf('capital', self::HAMMERHEAD_TYPE_ID));
        self::assertEquals(new OwnUnits(5, 0), $presence->unitsOf('jita', self::HOBGOBLIN_TYPE_ID));
    }

    public function testAnOrderAtAnotherLocationBelongsToNoRankedMarket(): void
    {
        $this->orders = [$this->order($this->main, self::HAMMERHEAD_TYPE_ID, self::OTHER_STRUCTURE_ID, 40)];

        $presence = $this->presence();

        self::assertEquals(new OwnUnits(0, 0), $presence->unitsOf('jita', self::HAMMERHEAD_TYPE_ID));
        self::assertEquals(new OwnUnits(0, 0), $presence->unitsOf('capital', self::HAMMERHEAD_TYPE_ID));
    }

    public function testTheUnsoldOutputOfAnOpenProjectCountsOnItsSellMarket(): void
    {
        $this->ownedProjects = [
            $this->project(ProjectSaleSettings::unset(), self::HAMMERHEAD_TYPE_ID, 25),
            $this->project(ProjectSaleSettings::unset()->sellingAt(self::CAPITAL_HUB_ID, 'Capital Hub'), self::HAMMERHEAD_TYPE_ID, 12),
            $this->project(ProjectSaleSettings::unset()->sellingAt(self::OTHER_STRUCTURE_ID, 'Elsewhere'), self::HAMMERHEAD_TYPE_ID, 99),
        ];

        $presence = $this->presence();

        self::assertEquals(new OwnUnits(0, 25), $presence->unitsOf('jita', self::HAMMERHEAD_TYPE_ID));
        self::assertEquals(new OwnUnits(0, 12), $presence->unitsOf('capital', self::HAMMERHEAD_TYPE_ID));
    }

    public function testUnitsAlreadySoldByAProjectAreNotPlannedAnymore(): void
    {
        $project = $this->project(ProjectSaleSettings::unset(), self::HAMMERHEAD_TYPE_ID, 25);
        $project->recordSale((new IndustryProjectSale())->setTypeId(self::HAMMERHEAD_TYPE_ID)->setTypeName('Hammerhead II')->setQuantity(10)->setUnitPrice(1_000.0)->setSoldAt(new \DateTimeImmutable('2027-01-01 10:00:00')));
        $this->ownedProjects = [$project];

        self::assertEquals(new OwnUnits(0, 15), $this->presence()->unitsOf('jita', self::HAMMERHEAD_TYPE_ID));
    }

    public function testAProjectSeenAsOwnerAndAsParticipantCountsOnce(): void
    {
        $project = $this->project(ProjectSaleSettings::unset(), self::HAMMERHEAD_TYPE_ID, 25);
        $this->ownedProjects = [$project];
        $this->participatedProjects = [$project];

        self::assertEquals(new OwnUnits(0, 25), $this->presence()->unitsOf('jita', self::HAMMERHEAD_TYPE_ID));
    }

    public function testAPersonalUseProjectPlansNothingForTheMarket(): void
    {
        $this->ownedProjects = [$this->project(ProjectSaleSettings::unset(), self::HAMMERHEAD_TYPE_ID, 25, personalUse: true)];

        self::assertEquals(new OwnUnits(0, 0), $this->presence()->unitsOf('jita', self::HAMMERHEAD_TYPE_ID));
    }

    public function testWithoutACapitalStructureOnlyJitaIsRead(): void
    {
        $this->orders = [$this->order($this->main, self::HAMMERHEAD_TYPE_ID, self::CAPITAL_HUB_ID, 7)];
        $this->ownedProjects = [$this->project(ProjectSaleSettings::unset()->sellingAt(self::CAPITAL_HUB_ID, 'Capital Hub'), self::HAMMERHEAD_TYPE_ID, 12)];

        $presence = $this->presence(withCapital: false);

        self::assertEquals(new OwnUnits(0, 0), $presence->unitsOf('capital', self::HAMMERHEAD_TYPE_ID));
    }

    public function testTheCharactersWhoseOrdersCannotBeReadArePassedOn(): void
    {
        $this->charactersToReconnect = ['Brann Holt'];

        self::assertSame(['Brann Holt'], $this->presence()->charactersToReconnect);
    }

    public function testTheUnitsOfOneMarketAreTheLargerOfWhatIsOnSaleAndWhatIsPlanned(): void
    {
        self::assertSame(50, (new OwnUnits(50, 30))->committed());
        self::assertSame(40, (new OwnUnits(10, 40))->committed());
        self::assertSame(0, (new OwnUnits(0, 0))->committed());
    }

    private function presence(bool $withCapital = true): OwnMarketPresence
    {
        $orderRepository = $this->createStub(CachedCharacterOrderRepository::class);
        $orderRepository->method('findByCharacter')->willReturnCallback(
            fn (Character $character): array => array_values(array_filter($this->orders, static fn (CachedCharacterOrder $order): bool => $order->getCharacter() === $character)),
        );

        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('findOpenOwnedBy')->willReturnCallback(fn (): array => $this->ownedProjects);
        $projectRepository->method('findOpenOfAcceptedParticipant')->willReturnCallback(fn (): array => $this->participatedProjects);

        $ordersReader = $this->createStub(ProjectSellOrdersReader::class);
        $ordersReader->method('charactersToReconnect')->willReturnCallback(fn (): array => $this->charactersToReconnect);

        $reader = new OwnMarketPresenceReader($orderRepository, $projectRepository, new UnsoldProductsOfProject(), $ordersReader);

        return $reader->of($this->user, $withCapital ? new SellStructure(self::CAPITAL_HUB_ID, 'Capital Hub') : null);
    }

    private function order(Character $character, int $typeId, int $locationId, int $volumeRemain): CachedCharacterOrder
    {
        return (new CachedCharacterOrder())
            ->setCharacter($character)
            ->setOrderId(random_int(1, 1_000_000_000))
            ->setTypeId($typeId)
            ->setLocationId($locationId)
            ->setPrice(1_000.0)
            ->setVolumeRemain($volumeRemain)
            ->setVolumeTotal($volumeRemain)
            ->setIssuedAt(new \DateTimeImmutable('2027-01-01 08:00:00'))
            ->setSyncedAt(new \DateTimeImmutable('2027-01-01 12:00:00'));
    }

    private function project(ProjectSaleSettings $saleSettings, int $typeId, int $quantity, bool $personalUse = false): IndustryProject
    {
        $project = (new IndustryProject($this->user))
            ->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling))
            ->changeUsage($personalUse ? ProjectUsage::reaching(true, true) : ProjectUsage::privateProject())
            ->changeSaleSettings($saleSettings);
        $project->addBomLine(
            (new IndustryProjectBomLine())->setTypeId($typeId)->setTypeName('Hammerhead II')->setIsJob(true)->setJobGroup('final')->setRequiredQuantity($quantity),
        );

        return $project;
    }
}
