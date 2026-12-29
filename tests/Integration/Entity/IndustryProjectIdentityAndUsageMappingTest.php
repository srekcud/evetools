<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\IndustryProject;
use App\Entity\ProjectUsage;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1934')]
final class IndustryProjectIdentityAndUsageMappingTest extends IntegrationTestCase
{
    public function testTheNameNotesAndUsageSurviveAPersistAndAReadAfterClearingTheIdentityMap(): void
    {
        $project = (new IndustryProject())
            ->setOwner($this->createUser())
            ->rename('  Ishtar batch ')
            ->writeNotes("Keep\nfuel")
            ->share()
            ->changeUsage(ProjectUsage::reaching(false, true));
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->reload($project);

        self::assertSame('Ishtar batch', $reloaded->getName());
        self::assertSame("Keep\nfuel", $reloaded->getNotes());
        self::assertFalse($reloaded->isPrivate());
        self::assertTrue($reloaded->isPersonalUse());
        self::assertSame('Ishtar batch', $reloaded->getIdentity()->getName());
        self::assertFalse($reloaded->getUsage()->isPrivate());
        self::assertTrue($reloaded->getUsage()->isPersonalUse());
    }

    public function testAFreshProjectIsReadBackUnnamedPrivateAndNotForPersonalUse(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->reload($project);

        self::assertNull($reloaded->getName());
        self::assertNull($reloaded->getNotes());
        self::assertTrue($reloaded->isPrivate());
        self::assertFalse($reloaded->isPersonalUse());
    }

    public function testANameOf255CharactersSurvivesAPersistAndARead(): void
    {
        $name = str_repeat('é', 255);
        $project = (new IndustryProject())->setOwner($this->createUser())->rename($name);
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->reload($project);

        self::assertSame($name, $reloaded->getName());
    }

    public function testARowWhoseNameHasSurroundingSpacesIsReadBackWithoutExceptionAndWithoutTrimming(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser())->rename('Ishtar batch');
        $this->em->persist($project);
        $this->flushAndClear();
        $this->updateRow($project, "name = '  x  '");

        $reloaded = $this->reload($project);

        self::assertSame('  x  ', $reloaded->getName());
    }

    public function testARowWhoseNameIsBlankIsReadBackWithoutExceptionAndKeepsItsProductDerivedDisplayName(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser())->rename('Ishtar batch');
        $this->em->persist($project);
        $this->flushAndClear();
        $this->updateRow($project, "name = '   '");

        $reloaded = $this->reload($project);

        self::assertSame('   ', $reloaded->getName());
        self::assertNull($reloaded->getDisplayName());
    }

    public function testTheIdentityAndUsageAreStoredInTheNameNotesPrivateAndPersonalUseColumns(): void
    {
        $project = (new IndustryProject())
            ->setOwner($this->createUser())
            ->rename('Ishtar batch')
            ->writeNotes('Haul to Jita')
            ->changeUsage(ProjectUsage::reaching(false, true));
        $this->em->persist($project);
        $this->flushAndClear();

        $row = $this->em->getConnection()->fetchAssociative(
            'SELECT name, notes, private, personal_use FROM industry_projects WHERE id = :id',
            ['id' => $project->getId()->toRfc4122()],
        );

        self::assertIsArray($row);
        self::assertSame('Ishtar batch', $row['name']);
        self::assertSame('Haul to Jita', $row['notes']);
        self::assertFalse($row['private']);
        self::assertTrue($row['personal_use']);
    }

    public function testAProjectIsFoundByItsEmbeddedIdentityName(): void
    {
        $owner = $this->createUser();
        $wanted = (new IndustryProject())->setOwner($owner)->rename('Ishtar batch');
        $other = (new IndustryProject())->setOwner($owner)->rename('Nomad batch');
        $this->em->persist($wanted);
        $this->em->persist($other);
        $this->flushAndClear();

        $found = $this->em->getRepository(IndustryProject::class)->findOneBy(['identity.name' => 'Ishtar batch']);

        self::assertInstanceOf(IndustryProject::class, $found);
        self::assertSame($wanted->getId()->toRfc4122(), $found->getId()->toRfc4122());
    }

    public function testADqlQueryOnTheEmbeddedPrivateFlagFindsTheSharedProjectOnly(): void
    {
        $owner = $this->createUser();
        $shared = (new IndustryProject())->setOwner($owner)->rename('Shared batch')->share();
        $private = (new IndustryProject())->setOwner($owner)->rename('Private batch')->makePrivate();
        $this->em->persist($shared);
        $this->em->persist($private);
        $this->flushAndClear();

        $found = $this->em->createQuery('SELECT p FROM ' . IndustryProject::class . ' p WHERE p.usage.private = false AND p.owner = :owner')
            ->setParameter('owner', $owner)
            ->getResult();

        self::assertCount(1, $found);
        self::assertSame($shared->getId()->toRfc4122(), $found[0]->getId()->toRfc4122());
    }

    public function testASqlUpdateOfTheIdentityAndUsageColumnsIsSeenByTheProjectAfterARefresh(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $this->em->persist($project);
        $this->em->flush();
        $this->updateRow($project, "name = 'Renamed', notes = 'Refreshed notes', private = false, personal_use = true");

        $this->em->refresh($project);

        self::assertSame('Renamed', $project->getName());
        self::assertSame('Refreshed notes', $project->getNotes());
        self::assertFalse($project->isPrivate());
        self::assertTrue($project->isPersonalUse());
    }

    private function reload(IndustryProject $project): IndustryProject
    {
        $this->em->clear();
        $reloaded = $this->em->find(IndustryProject::class, $project->getId());
        self::assertInstanceOf(IndustryProject::class, $reloaded);

        return $reloaded;
    }

    private function updateRow(IndustryProject $project, string $assignments): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE industry_projects SET ' . $assignments . ' WHERE id = :id',
            ['id' => $project->getId()->toRfc4122()],
        );
    }
}
