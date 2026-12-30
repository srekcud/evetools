<?php

declare(strict_types=1);

namespace App\Tests\Integration\State\Provider\Industry;

use ApiPlatform\Metadata\GetCollection;
use App\ApiResource\Industry\StructureConfigListResource;
use App\Entity\IndustryStructureConfig;
use App\Entity\User;
use App\Repository\IndustryStructureConfigRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Mapper\Industry\IndustryResourceMapper;
use App\State\Provider\Industry\RigOptionsProvider;
use App\State\Provider\Industry\StructureConfigCollectionProvider;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\SecurityBundle\Security;

#[Group('issue-2074')]
final class StructureConfigCollectionProviderTest extends IntegrationTestCase
{
    use RecordsSqlQueries;

    private const array RIGS = [
        'Standup M-Set Ammunition Manufacturing Material Efficiency II',
        'Standup M-Set Equipment Manufacturing Time Efficiency I',
    ];

    public function testQueryCountDoesNotGrowWithTheNumberOfStructures(): void
    {
        $fewStructuresOwnerId = $this->createOwnerWithStructures(structuresCount: 2);
        $manyStructuresOwnerId = $this->createOwnerWithStructures(structuresCount: 12);

        $this->listStructuresOf($fewStructuresOwnerId);
        $fewStructuresQueries = $this->queriesListingStructuresOf($fewStructuresOwnerId);
        $manyStructuresQueries = $this->queriesListingStructuresOf($manyStructuresOwnerId);

        self::assertCount(
            \count($fewStructuresQueries),
            $manyStructuresQueries,
            \sprintf(
                "2 structures: %d queries, 12 structures: %d queries:\n%s",
                \count($fewStructuresQueries),
                \count($manyStructuresQueries),
                implode("\n", $manyStructuresQueries),
            ),
        );
    }

    public function testEveryStructureIsListedWithItsRigsAndTheDefaultOnesFirst(): void
    {
        $ownerId = $this->createOwnerWithStructures(structuresCount: 3);

        $structures = $this->listStructuresOf($ownerId)->structures;

        self::assertCount(3, $structures);
        self::assertSame('Structure 0', $structures[0]->name);
        self::assertTrue($structures[0]->isDefault);
        self::assertSame(self::RIGS, $structures[1]->rigs);
        self::assertSame(self::RIGS, $structures[2]->rigs);
    }

    private function createOwnerWithStructures(int $structuresCount): string
    {
        $owner = $this->createUser();
        for ($index = 0; $index < $structuresCount; ++$index) {
            $structure = (new IndustryStructureConfig())
                ->setUser($owner)
                ->setName('Structure '.$index)
                ->setLocationId(1_000_000_000_000 + $index)
                ->setSolarSystemId(30_000_142)
                ->setSecurityType('nullsec')
                ->setStructureType('raitaru')
                ->setRigs(self::RIGS)
                ->setIsDefault(0 === $index);
            $this->em->persist($structure);
        }
        $this->em->flush();
        $ownerId = (string) $owner->getId();
        $this->em->clear();

        return $ownerId;
    }

    /** @return list<string> */
    private function queriesListingStructuresOf(string $ownerId): array
    {
        $this->em->clear();

        return $this->sqlExecutedDuring(fn () => $this->listStructuresOf($ownerId));
    }

    private function listStructuresOf(string $ownerId): StructureConfigListResource
    {
        $owner = $this->em->find(User::class, $ownerId);
        \assert($owner instanceof User);
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($owner);

        $provider = new StructureConfigCollectionProvider(
            new AuthenticatedUser($security),
            self::getContainer()->get(IndustryStructureConfigRepository::class),
            self::getContainer()->get(IndustryResourceMapper::class),
            self::getContainer()->get(RigOptionsProvider::class),
        );

        return $provider->provide(new GetCollection());
    }
}
