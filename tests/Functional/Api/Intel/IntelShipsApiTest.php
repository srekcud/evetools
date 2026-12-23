<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Intel;

use App\Entity\Character;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1685')]
final class IntelShipsApiTest extends WebTestCase
{
    private const string SHIPS_ENDPOINT = '/api/intel/ships';
    private const int SHIP_CATEGORY_ID = 6;
    private const int MATERIAL_CATEGORY_ID = 4;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testAnonymousRequestIsRefused(): void
    {
        $this->client->request('GET', self::SHIPS_ENDPOINT, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testOnlyPublishedShipNamesAreListedSortedAndCacheable(): void
    {
        $shipGroup = $this->persistGroup(16_850_011, self::SHIP_CATEGORY_ID, 'Command Ship');
        $materialGroup = $this->persistGroup(16_850_012, self::MATERIAL_CATEGORY_ID, 'Mineral');
        $this->persistType(16_850_021, 'Sabre', $shipGroup, true);
        $this->persistType(16_850_022, 'Loki', $shipGroup, true);
        $this->persistType(16_850_023, 'Retired Hull', $shipGroup, false);
        $this->persistType(16_850_024, 'Tritanium Heap', $materialGroup, true);
        $this->em->flush();
        $this->client->loginUser($this->persistUser(), 'api');

        $this->client->request('GET', self::SHIPS_ENDPOINT, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $ships = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR)['ships'];
        self::assertContains('Sabre', $ships);
        self::assertContains('Loki', $ships);
        self::assertNotContains('Retired Hull', $ships);
        self::assertNotContains('Tritanium Heap', $ships);
        $sorted = $ships;
        sort($sorted, \SORT_STRING);
        self::assertSame($sorted, $ships);
        self::assertStringContainsString('max-age=3600', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    private function persistGroup(int $groupId, int $categoryId, string $name): InvGroup
    {
        $category = $this->em->find(InvCategory::class, $categoryId) ?? (new InvCategory())->setCategoryId($categoryId)->setCategoryName('Category '.$categoryId)->setPublished(true);
        $this->em->persist($category);
        $group = (new InvGroup())->setGroupId($groupId)->setGroupName($name)->setCategory($category)->setPublished(true);
        $this->em->persist($group);

        return $group;
    }

    private function persistType(int $typeId, string $name, InvGroup $group, bool $published): void
    {
        $this->em->persist((new InvType())->setTypeId($typeId)->setTypeName($name)->setGroup($group)->setPublished($published));
    }

    private function persistUser(): User
    {
        $user = new User();
        $this->em->persist($user);
        $character = (new Character())
            ->setEveCharacterId(2_112_168_599)
            ->setName('Ilsa Verhoeven')
            ->setCorporationId(98_168_541)
            ->setCorporationName('Verhoeven Deep Core');
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($character);
        $this->em->flush();

        return $user;
    }
}
