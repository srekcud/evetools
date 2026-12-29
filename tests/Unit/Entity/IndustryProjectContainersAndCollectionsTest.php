<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectProduct;
use App\Entity\IndustryProjectSale;
use App\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProject::class)]
#[Group('issue-1934')]
final class IndustryProjectContainersAndCollectionsTest extends TestCase
{
    private const int JITA_STRUCTURE_ID = 60003760;
    private const int AMARR_STRUCTURE_ID = 60008494;
    private const string LOCATION_TAKEN_REFUSAL = 'The project already has a container at this location';

    public function testDeclaringContainersTrimsTheNamesAndIgnoresCaseDuplicates(): void
    {
        $project = new IndustryProject(new User());

        $returned = $project->declareContainers(['A', ' a ', 'B']);

        self::assertSame($project, $returned);
        self::assertSame(['A', 'B'], $project->getContainerNames());
        self::assertCount(2, $project->getContainers());
    }

    public function testDeclaringContainersAgainKeepsTheContainerOfAKeptNameAndItsLocation(): void
    {
        $project = new IndustryProject(new User());
        $hangar = $project->placeContainerAt('Hangar', self::JITA_STRUCTURE_ID);
        $project->declareContainers(['Hangar', 'Vault']);

        $project->declareContainers(['Vault', 'Hangar', 'Annex']);

        self::assertSame(['Hangar', 'Vault', 'Annex'], $project->getContainerNames());
        self::assertTrue($project->getContainers()->contains($hangar));
        self::assertSame(self::JITA_STRUCTURE_ID, $hangar->getLocationId());
    }

    public function testDeclaringContainersDropsTheContainersWhoseNameIsNoLongerWanted(): void
    {
        $project = new IndustryProject(new User());
        $project->declareContainers(['Hangar', 'Vault']);

        $project->declareContainers(['Vault']);

        self::assertSame(['Vault'], $project->getContainerNames());
    }

    public function testPlacingAContainerAtALocationReturnsItAttachedToTheProject(): void
    {
        $project = new IndustryProject(new User());

        $container = $project->placeContainerAt('Hangar', self::JITA_STRUCTURE_ID);

        self::assertSame($project, $container->getProject());
        self::assertSame('Hangar', $container->getName());
        self::assertSame(self::JITA_STRUCTURE_ID, $container->getLocationId());
        self::assertSame([$container], $project->getContainers()->toArray());
    }

    public function testPlacingASecondContainerAtTheSameLocationIsRefusedAndNothingIsAdded(): void
    {
        $project = new IndustryProject(new User());
        $project->placeContainerAt('Hangar', self::JITA_STRUCTURE_ID);

        $refusal = $this->refusalOf(static fn (): object => $project->placeContainerAt('Autre', self::JITA_STRUCTURE_ID));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(self::LOCATION_TAKEN_REFUSAL, $refusal->getMessage());
        self::assertSame(['Hangar'], $project->getContainerNames());
    }

    public function testPlacingContainersAtDifferentLocationsIsAccepted(): void
    {
        $project = new IndustryProject(new User());

        $project->placeContainerAt('Hangar', self::JITA_STRUCTURE_ID);
        $project->placeContainerAt('Autre', self::AMARR_STRUCTURE_ID);

        self::assertSame(['Hangar', 'Autre'], $project->getContainerNames());
    }

    public function testAContainerWithoutLocationDoesNotBlockPlacingAContainerAtALocation(): void
    {
        $project = new IndustryProject(new User());
        $project->declareContainers(['Vault']);

        $container = $project->placeContainerAt('Hangar', self::JITA_STRUCTURE_ID);

        self::assertSame(self::JITA_STRUCTURE_ID, $container->getLocationId());
        self::assertSame(['Vault', 'Hangar'], $project->getContainerNames());
    }

    public function testAddingAProductIsIdempotentAndAttachesTheProduct(): void
    {
        $project = new IndustryProject(new User());
        $product = (new IndustryProjectProduct())->setTypeId(17_738)->setTypeName('Barghest')->setRuns(3);

        $project->addProduct($product)->addProduct($product);

        self::assertSame([$product], $project->getItems()->toArray());
        self::assertSame($project, $product->getProject());
    }

    public function testAddingABomLineIsIdempotentAndDroppingItRemovesIt(): void
    {
        $project = new IndustryProject(new User());
        $line = new IndustryProjectBomLine();

        $project->addBomLine($line)->addBomLine($line);

        self::assertCount(1, $project->getBomItems());
        self::assertSame($project, $line->getProject());

        $returned = $project->dropBomLine($line);

        self::assertSame($project, $returned);
        self::assertCount(0, $project->getBomItems());
    }

    public function testReceivingAContributionIsIdempotentAndAttachesIt(): void
    {
        $project = new IndustryProject(new User());
        $contribution = new IndustryProjectContribution();

        $project->receiveContribution($contribution)->receiveContribution($contribution);

        self::assertSame([$contribution], $project->getContributions()->toArray());
        self::assertSame($project, $contribution->getProject());
    }

    public function testRecordingASaleIsIdempotentAndAttachesIt(): void
    {
        $project = new IndustryProject(new User());
        $sale = new IndustryProjectSale();

        $project->recordSale($sale)->recordSale($sale);

        self::assertSame([$sale], $project->getSales()->toArray());
        self::assertSame($project, $sale->getProject());
    }

    public function testTheFormerContainerAndCollectionMethodsAreGone(): void
    {
        $formerMethods = ['setContainerNames', 'addContainerAt', 'addItem', 'addBomItem', 'removeBomItem', 'addContribution', 'addSale'];

        $stillThere = array_values(array_filter($formerMethods, static fn (string $method): bool => method_exists(IndustryProject::class, $method)));

        self::assertSame([], $stillThere);
    }

    private function refusalOf(callable $action): \Throwable
    {
        try {
            $action();
        } catch (\Throwable $refusal) {
            return $refusal;
        }

        self::fail('The action was expected to be refused');
    }
}
