<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Intel;

use App\Entity\Character;
use App\Entity\Sde\MapConstellation;
use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\Sde\MapSolarSystemJump;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2209')]
final class IntelRoutePreferenceApiTest extends WebTestCase
{
    private const int REGION_ID = 10_220_901;
    private const int CONSTELLATION_ID = 20_220_901;
    private const int ORIGIN = 32_209_001;
    private const int LOW_SEC_SHORTCUT = 32_209_002;
    private const int DESTINATION = 32_209_003;
    private const int SAFE_DETOUR_FIRST = 32_209_004;
    private const int SAFE_DETOUR_SECOND = 32_209_005;
    private const float LOWEST_HIGH_SEC_TRUE_SECURITY = 0.45;
    private const float HIGHEST_LOW_SEC_TRUE_SECURITY = 0.4499;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testSaferPreferenceTakesTheLongerHighSecPathWhileTheShortestStaysOnTheLowSecShortcut(): void
    {
        $this->loginWithSeededSystems();

        $this->requestRoute('&preference=safer');

        self::assertResponseIsSuccessful();
        $payload = $this->decodedResponse();
        self::assertSame([self::ORIGIN, self::LOW_SEC_SHORTCUT, self::DESTINATION], $this->systemIds($payload['shortest']));
        self::assertSame([self::ORIGIN, self::SAFE_DETOUR_FIRST, self::SAFE_DETOUR_SECOND, self::DESTINATION], $this->systemIds($payload['retained']));
    }

    public function testRouteWithoutPreferenceIsTheShortestOne(): void
    {
        $this->loginWithSeededSystems();

        $this->requestRoute('');

        self::assertResponseIsSuccessful();
        self::assertSame([self::ORIGIN, self::LOW_SEC_SHORTCUT, self::DESTINATION], $this->systemIds($this->decodedResponse()['retained']));
    }

    public function testUnknownPreferenceIsRefusedWith422(): void
    {
        $this->loginWithSeededSystems();

        $this->requestRoute('&preference=fastest');

        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @param array{systems: list<array{solarSystemId: int}>} $path
     *
     * @return list<int>
     */
    private function systemIds(array $path): array
    {
        return array_map(static fn (array $system): int => $system['solarSystemId'], $path['systems']);
    }

    private function requestRoute(string $extraQuery): void
    {
        $this->client->request('GET', '/api/intel/route?fromSolarSystemId='.self::ORIGIN.'&toSolarSystemId='.self::DESTINATION.'&useBridges=0'.$extraQuery, server: ['HTTP_ACCEPT' => 'application/json']);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodedResponse(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function loginWithSeededSystems(): void
    {
        $user = new User();
        $this->em->persist($user);
        $character = (new Character())
            ->setEveCharacterId(2_112_209_001)
            ->setName('Ilsa Verhoeven')
            ->setCorporationId(98_220_901)
            ->setCorporationName('Verhoeven Deep Core');
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($character);

        $region = (new MapRegion())->setRegionId(self::REGION_ID)->setRegionName('Placid Reach');
        $constellation = (new MapConstellation())->setConstellationId(self::CONSTELLATION_ID)->setConstellationName('Quiet Marches')->setRegion($region);
        $this->em->persist($region);
        $this->em->persist($constellation);
        $securityBySystemId = [
            self::ORIGIN => self::LOWEST_HIGH_SEC_TRUE_SECURITY,
            self::LOW_SEC_SHORTCUT => self::HIGHEST_LOW_SEC_TRUE_SECURITY,
            self::DESTINATION => 0.9,
            self::SAFE_DETOUR_FIRST => 0.7,
            self::SAFE_DETOUR_SECOND => 0.6,
        ];
        foreach ($securityBySystemId as $solarSystemId => $security) {
            $this->em->persist((new MapSolarSystem())
                ->setSolarSystemId($solarSystemId)
                ->setSolarSystemName('System '.$solarSystemId)
                ->setConstellation($constellation)
                ->setRegionId(self::REGION_ID)
                ->setSecurity($security));
        }
        $jumps = [
            [self::ORIGIN, self::LOW_SEC_SHORTCUT],
            [self::LOW_SEC_SHORTCUT, self::DESTINATION],
            [self::ORIGIN, self::SAFE_DETOUR_FIRST],
            [self::SAFE_DETOUR_FIRST, self::SAFE_DETOUR_SECOND],
            [self::SAFE_DETOUR_SECOND, self::DESTINATION],
        ];
        foreach ($jumps as [$from, $to]) {
            $this->em->persist((new MapSolarSystemJump())
                ->setFromSolarSystemId($from)
                ->setToSolarSystemId($to)
                ->setFromRegionId(self::REGION_ID)
                ->setFromConstellationId(self::CONSTELLATION_ID)
                ->setToRegionId(self::REGION_ID)
                ->setToConstellationId(self::CONSTELLATION_ID));
        }
        $this->em->flush();
        $this->client->loginUser($user, 'api');
    }
}
