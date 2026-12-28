<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\Character;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1905')]
final class MaxJobDurationSettingApiTest extends WebTestCase
{
    private const string PATH = '/api/industry/settings';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $pilot;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $character = (new Character())
            ->setEveCharacterId(random_int(2_100_000_000, 2_140_000_000))
            ->setName('Aria Solberg')
            ->setCorporationId(98_190_501)
            ->setCorporationName('Solberg Industries');
        $this->pilot = new User();
        $this->pilot->addCharacter($character);
        $this->pilot->setMainCharacter($character);
        $this->em->persist($this->pilot);
        $this->em->persist($character);
        $this->em->flush();
    }

    public function testAUserWithoutSettingsReadsTwoDays(): void
    {
        $this->request('GET');

        self::assertResponseIsSuccessful();
        self::assertEquals(2.0, $this->responseJson()['maxJobDurationDays']);
    }

    public function testAPatchedDurationSurvivesAReload(): void
    {
        $this->request('PATCH', ['maxJobDurationDays' => 3.5]);
        self::assertResponseIsSuccessful();

        $this->request('GET');

        self::assertEquals(3.5, $this->responseJson()['maxJobDurationDays']);
    }

    #[DataProvider('refusedDurations')]
    public function testADurationOutOfBoundsAnswers422AndKeepsTheStoredOne(float $days): void
    {
        $this->request('PATCH', ['maxJobDurationDays' => 3.0]);

        $this->request('PATCH', ['maxJobDurationDays' => $days]);
        self::assertResponseStatusCodeSame(422);

        $this->request('GET');
        self::assertEquals(3.0, $this->responseJson()['maxJobDurationDays']);
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function refusedDurations(): iterable
    {
        yield 'under half a day' => [0.2];
        yield 'negative' => [-1.0];
        yield 'over ten years' => [4000.0];
    }

    /**
     * @param array<string, float>|null $body
     */
    private function request(string $method, ?array $body = null): void
    {
        $this->client->getKernel()->boot();
        $this->client->loginUser($this->em->find(User::class, $this->pilot->getId()), 'api');
        $this->client->request(
            $method,
            self::PATH,
            server: ['CONTENT_TYPE' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
