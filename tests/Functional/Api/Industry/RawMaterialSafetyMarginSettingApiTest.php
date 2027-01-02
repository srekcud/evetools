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

#[Group('issue-2245')]
final class RawMaterialSafetyMarginSettingApiTest extends WebTestCase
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

    public function testAUserWithoutSettingsReadsNoMargin(): void
    {
        $this->request('GET');

        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->responseJson()['rawMaterialSafetyMarginPercent']);
    }

    public function testAPatchedMarginSurvivesAReload(): void
    {
        $this->request('PATCH', ['rawMaterialSafetyMarginPercent' => 10]);
        self::assertResponseIsSuccessful();

        $this->request('GET');

        self::assertSame(10, $this->responseJson()['rawMaterialSafetyMarginPercent']);
    }

    #[DataProvider('refusedMargins')]
    public function testAMarginOutOfBoundsAnswers422AndKeepsTheStoredOne(int $percent): void
    {
        $this->request('PATCH', ['rawMaterialSafetyMarginPercent' => 5]);

        $this->request('PATCH', ['rawMaterialSafetyMarginPercent' => $percent]);
        self::assertResponseStatusCodeSame(422);

        $this->request('GET');
        self::assertSame(5, $this->responseJson()['rawMaterialSafetyMarginPercent']);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedMargins(): iterable
    {
        yield 'negative' => [-1];
        yield 'above fifty percent' => [51];
    }

    /**
     * @param array<string, int>|null $body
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
