<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Me;

use App\Entity\Character;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2249')]
final class UserSettingsShareSkillsApiTest extends WebTestCase
{
    private const int CORPORATION_ID = 98_249_101;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private int $nextEveCharacterId = 2_249_101_001;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testSkillsAreNotSharedByDefault(): void
    {
        $user = $this->persistUser();

        $settings = $this->getSettings($user);

        self::assertResponseStatusCodeSame(200);
        self::assertArrayHasKey('shareSkillsWithCorporation', $settings);
        self::assertFalse($settings['shareSkillsWithCorporation']);
    }

    public function testPatchStoresTheOptInAndAnswersWithIt(): void
    {
        $user = $this->persistUser();

        $this->patch($user, ['shareSkillsWithCorporation' => true]);

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->responseJson()['shareSkillsWithCorporation']);
        $this->em->refresh($user);
        self::assertTrue($user->sharesSkillsWithCorporation());
    }

    public function testSettingsExposeTheStoredOptIn(): void
    {
        $user = $this->persistUser();
        $user->setShareSkillsWithCorporation(true);
        $this->em->flush();

        self::assertTrue($this->getSettings($user)['shareSkillsWithCorporation']);
    }

    public function testPatchCanWithdrawTheOptIn(): void
    {
        $user = $this->persistUser();
        $user->setShareSkillsWithCorporation(true);
        $this->em->flush();

        $this->patch($user, ['shareSkillsWithCorporation' => false]);

        self::assertResponseStatusCodeSame(200);
        $this->em->refresh($user);
        self::assertFalse($user->sharesSkillsWithCorporation());
    }

    public function testPatchOfAnotherSettingLeavesTheOptInUnchanged(): void
    {
        $user = $this->persistUser();
        $user->setShareSkillsWithCorporation(true);
        $this->em->flush();

        $this->patch($user, ['startupRefreshPolicy' => 'daily']);

        self::assertResponseStatusCodeSame(200);
        self::assertTrue($this->responseJson()['shareSkillsWithCorporation']);
        $this->em->refresh($user);
        self::assertTrue($user->sharesSkillsWithCorporation());
    }

    public function testPatchOfTheOptInLeavesTheStartupRefreshPolicyUnchanged(): void
    {
        $user = $this->persistUser();

        $this->patch($user, ['shareSkillsWithCorporation' => true]);

        self::assertSame('never', $this->responseJson()['startupRefreshPolicy']);
    }

    public function testPatchWithAValueThatIsNotABooleanIsRefusedAndTheOptInStaysOff(): void
    {
        $user = $this->persistUser();

        $this->patch($user, ['shareSkillsWithCorporation' => 'yes']);

        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode());
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
        $this->em->refresh($user);
        self::assertFalse($user->sharesSkillsWithCorporation());
    }

    private function getSettings(User $user): array
    {
        $this->client->loginUser($user, 'api');
        $this->client->request('GET', '/api/me/settings', server: ['HTTP_ACCEPT' => 'application/json']);

        return $this->responseJson();
    }

    private function patch(User $user, array $payload): void
    {
        $this->client->loginUser($user, 'api');
        $this->client->request(
            'PATCH',
            '/api/me/settings',
            server: ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    private function persistUser(): User
    {
        $character = (new Character())
            ->setEveCharacterId($this->nextEveCharacterId++)
            ->setName('Settings Pilot')
            ->setCorporationId(self::CORPORATION_ID)
            ->setCorporationName('Corporation 98249101');
        $user = new User();
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($character);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
