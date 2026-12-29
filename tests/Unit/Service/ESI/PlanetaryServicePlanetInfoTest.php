<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Service\ESI\Dto\PlanetInfo;
use App\Service\ESI\EsiClient;
use App\Service\ESI\PlanetaryService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlanetaryService::class)]
#[CoversClass(PlanetInfo::class)]
final class PlanetaryServicePlanetInfoTest extends TestCase
{
    private const int PLANET_ID = 40009077;
    private const string PLANET_NAME = 'Planet I';
    private const int SOLAR_SYSTEM_ID = 30002187;
    private const int PLANET_TYPE_ID = 2016;

    public function testThePlanetResponseIsReadIntoATypedPlanetInfo(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::once())
            ->method('get')
            ->with('/universe/planets/' . self::PLANET_ID . '/')
            ->willReturn($this->response());

        $planet = (new PlanetaryService($esiClient))->fetchPlanetInfo(self::PLANET_ID);

        self::assertEquals(new PlanetInfo(self::PLANET_ID, self::PLANET_NAME, self::SOLAR_SYSTEM_ID, self::PLANET_TYPE_ID), $planet);
    }

    #[DataProvider('missingOrMistypedFields')]
    public function testAPlanetResponseLackingAFieldIsAnExplicitErrorNotADefault(string $field, mixed $replacement): void
    {
        $response = $this->response();
        if ($replacement === null) {
            unset($response[$field]);
        } else {
            $response[$field] = $replacement;
        }
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturn($response);

        $this->expectException(\UnexpectedValueException::class);

        (new PlanetaryService($esiClient))->fetchPlanetInfo(self::PLANET_ID);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function missingOrMistypedFields(): iterable
    {
        yield 'name absent' => ['name', null];
        yield 'planet id absent' => ['planet_id', null];
        yield 'system id absent' => ['system_id', null];
        yield 'type id absent' => ['type_id', null];
        yield 'name not a string' => ['name', 42];
        yield 'system id not an integer' => ['system_id', '30002187'];
    }

    /**
     * @return array<string, mixed>
     */
    private function response(): array
    {
        return [
            'name' => self::PLANET_NAME,
            'planet_id' => self::PLANET_ID,
            'system_id' => self::SOLAR_SYSTEM_ID,
            'type_id' => self::PLANET_TYPE_ID,
        ];
    }
}
