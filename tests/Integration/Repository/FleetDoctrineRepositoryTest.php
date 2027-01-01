<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\FleetDoctrine;
use App\Entity\FleetDoctrineFit;
use App\Entity\User;
use App\Repository\FleetDoctrineRepository;
use App\Service\Account\AccountDeletionService;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Uid\Uuid;

#[Group('issue-2219')]
final class FleetDoctrineRepositoryTest extends IntegrationTestCase
{
    private const int RIFTER = 587;
    private const int MERLIN = 603;
    private const int WARRIOR_I = 2486;
    private const int AUTOCANNON = 484;

    private FleetDoctrineRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(FleetDoctrineRepository::class);
    }

    public function testOwnedDoctrineIsReadWithItsFitsInTheOrderTheyWereAdded(): void
    {
        $alice = $this->createUser();
        $doctrine = $this->persistDoctrine($alice, 'Rifter wing', ['Fit A', 'Fit B', 'Fit C']);
        $this->flushAndClear();

        $found = $this->repository->findOwned($doctrine->getId(), $this->em->getReference(User::class, $alice->getId()));

        self::assertNotNull($found);
        self::assertSame(['Rifter wing', ['Fit A', 'Fit B', 'Fit C']], [$found->getName(), array_map(static fn (FleetDoctrineFit $fit): string => $fit->getName(), $found->getFits()->toArray())]);
    }

    public function testDoctrineOfAnotherUserOrAnUnknownIdIsNotFound(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();
        $doctrine = $this->persistDoctrine($alice, 'Rifter wing', ['Fit A']);
        $this->flushAndClear();

        self::assertNull($this->repository->findOwned($doctrine->getId(), $this->em->getReference(User::class, $bob->getId())));
        self::assertNull($this->repository->findOwned(Uuid::v7(), $this->em->getReference(User::class, $alice->getId())));
    }

    public function testFindByOwnerListsOnlyTheDoctrinesOfThatOwnerWithTheirFits(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();
        $this->persistDoctrine($alice, 'Rifter wing', ['Fit A', 'Fit B']);
        $this->persistDoctrine($alice, 'Merlin wing', ['Fit C']);
        $this->persistDoctrine($bob, 'Bob wing', ['Fit D']);
        $this->flushAndClear();

        $doctrines = $this->repository->findByOwner($this->em->getReference(User::class, $alice->getId()));

        $fitNamesByDoctrine = [];
        foreach ($doctrines as $doctrine) {
            $fitNamesByDoctrine[$doctrine->getName()] = array_map(static fn (FleetDoctrineFit $fit): string => $fit->getName(), $doctrine->getFits()->toArray());
        }
        ksort($fitNamesByDoctrine);
        self::assertSame(['Merlin wing' => ['Fit C'], 'Rifter wing' => ['Fit A', 'Fit B']], $fitNamesByDoctrine);
    }

    public function testCountByOwnerCountsTheDoctrinesOfThatOwnerOnly(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();
        $carol = $this->createUser();
        $this->persistDoctrine($alice, 'Rifter wing', ['Fit A']);
        $this->persistDoctrine($alice, 'Merlin wing', ['Fit B']);
        $this->persistDoctrine($bob, 'Bob wing', ['Fit C']);
        $this->flushAndClear();

        self::assertSame(
            [2, 1, 0],
            [
                $this->repository->countByOwner($this->em->getReference(User::class, $alice->getId())),
                $this->repository->countByOwner($this->em->getReference(User::class, $bob->getId())),
                $this->repository->countByOwner($this->em->getReference(User::class, $carol->getId())),
            ],
        );
    }

    public function testFitKeepsItsLongNameItsEntriesAndItsUnresolvedNames(): void
    {
        $alice = $this->createUser();
        $longName = str_repeat('Fit with a very long name, ', 20);
        $doctrine = (new FleetDoctrine())->setOwner($alice)->setName('Rifter wing');
        $doctrine->addFit(
            (new FleetDoctrineFit())
                ->setName($longName)
                ->setEft("[Rifter, {$longName}]\n200mm AutoCannon I, EMP S\nWarrior I x5\nImaginary Module I")
                ->setHullTypeId(self::RIFTER)
                ->setHullName('Rifter')
                ->setEntries([
                    ['typeId' => self::AUTOCANNON, 'typeName' => '200mm AutoCannon I', 'kind' => 'module'],
                    ['typeId' => self::WARRIOR_I, 'typeName' => 'Warrior I', 'kind' => 'drone'],
                ])
                ->setUnresolvedNames(['Imaginary Module I']),
        );
        $this->em->persist($doctrine);
        $this->flushAndClear();

        $found = $this->repository->findOwned($doctrine->getId(), $this->em->getReference(User::class, $alice->getId()));

        self::assertNotNull($found);
        $fit = $found->getFits()->first();
        self::assertInstanceOf(FleetDoctrineFit::class, $fit);
        self::assertSame(
            [
                $longName,
                self::RIFTER,
                'Rifter',
                [
                    ['typeId' => self::AUTOCANNON, 'typeName' => '200mm AutoCannon I', 'kind' => 'module'],
                    ['typeId' => self::WARRIOR_I, 'typeName' => 'Warrior I', 'kind' => 'drone'],
                ],
                ['Imaginary Module I'],
            ],
            [$fit->getName(), $fit->getHullTypeId(), $fit->getHullName(), $fit->getEntries(), $fit->getUnresolvedNames()],
        );
    }

    public function testRemovingADoctrineRemovesItsFitsAndLeavesTheOtherDoctrines(): void
    {
        $alice = $this->createUser();
        $removed = $this->persistDoctrine($alice, 'Rifter wing', ['Fit A', 'Fit B']);
        $kept = $this->persistDoctrine($alice, 'Merlin wing', ['Fit C']);
        $this->flushAndClear();

        $this->em->remove($this->em->find(FleetDoctrine::class, $removed->getId()));
        $this->em->flush();

        self::assertSame(
            ['removed doctrine fits' => 0, 'kept doctrine fits' => 1, 'doctrines' => 1],
            [
                'removed doctrine fits' => $this->countFitsOf($removed),
                'kept doctrine fits' => $this->countFitsOf($kept),
                'doctrines' => (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM fleet_doctrines WHERE owner_id = ?', [(string) $alice->getId()]),
            ],
        );
    }

    public function testFitRemovedFromItsDoctrineIsDeletedFromTheDatabase(): void
    {
        $alice = $this->createUser();
        $doctrine = $this->persistDoctrine($alice, 'Rifter wing', ['Fit A', 'Fit B']);
        $this->flushAndClear();

        $loaded = $this->em->find(FleetDoctrine::class, $doctrine->getId());
        self::assertNotNull($loaded);
        $loaded->removeFit($loaded->getFits()->first());
        $this->em->flush();
        $this->em->clear();

        $reloaded = $this->em->find(FleetDoctrine::class, $doctrine->getId());
        self::assertNotNull($reloaded);
        self::assertSame(['Fit B'], array_map(static fn (FleetDoctrineFit $fit): string => $fit->getName(), $reloaded->getFits()->toArray()));
        self::assertSame(1, $this->countFitsOf($doctrine));
    }

    public function testDeletingTheAccountDeletesItsDoctrinesAndTheirFitsButNotThoseOfAnotherAccount(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();
        $aliceDoctrine = $this->persistDoctrine($alice, 'Rifter wing', ['Fit A', 'Fit B']);
        $bobDoctrine = $this->persistDoctrine($bob, 'Bob wing', ['Fit C']);
        $this->flushAndClear();

        $deleted = $this->em->find(User::class, $alice->getId());
        \assert($deleted instanceof User);
        self::getContainer()->get(AccountDeletionService::class)->delete($deleted);

        self::assertSame(
            ['doctrines of the deleted account' => 0, 'fits of the deleted account' => 0, 'fits of the other account' => 1],
            [
                'doctrines of the deleted account' => (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM fleet_doctrines WHERE id = ?', [(string) $aliceDoctrine->getId()]),
                'fits of the deleted account' => $this->countFitsOf($aliceDoctrine),
                'fits of the other account' => $this->countFitsOf($bobDoctrine),
            ],
        );
    }

    private function persistDoctrine(User $owner, string $name, array $fitNames): FleetDoctrine
    {
        $doctrine = (new FleetDoctrine())->setOwner($owner)->setName($name);
        foreach ($fitNames as $fitName) {
            $doctrine->addFit(
                (new FleetDoctrineFit())
                    ->setName($fitName)
                    ->setEft("[Merlin, {$fitName}]\nWarrior I x2")
                    ->setHullTypeId(self::MERLIN)
                    ->setHullName('Merlin')
                    ->setEntries([['typeId' => self::WARRIOR_I, 'typeName' => 'Warrior I', 'kind' => 'drone']])
                    ->setUnresolvedNames([]),
            );
        }
        $this->em->persist($doctrine);

        return $doctrine;
    }

    private function countFitsOf(FleetDoctrine $doctrine): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM fleet_doctrine_fits WHERE doctrine_id = ?', [(string) $doctrine->getId()]);
    }
}
