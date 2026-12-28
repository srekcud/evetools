<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Planetary;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Planetary\PlanetaryProductionProfitResource;
use App\Entity\User;
use App\Repository\CachedWalletJournalEntryRepository;
use App\Repository\CachedWalletTransactionRepository;
use App\Repository\CharacterWalletReadingRepository;
use App\Repository\PlanetaryColonyRepository;
use App\Repository\PlanetaryPlanTemplateRepository;
use App\Repository\Sde\PlanetSchematicTypeRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\JitaMarketService;
use App\Service\Planetary\PlanetaryPaidPriceCalculator;
use App\Service\Planetary\PlanetaryProductionCalculator;
use App\Service\Planetary\PlanetaryProductionProfitCalculator;
use App\Service\StructureMarketService;
use App\Service\Sync\WalletReadingStateReader;
use App\Service\TypeNameResolver;
use App\State\Provider\Planetary\PlanetaryProductionProfitProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

#[CoversClass(PlanetaryProductionProfitProvider::class)]
#[Group('issue-1400')]
#[Group('issue-1454')]
final class PlanetaryProductionProfitProviderTest extends TestCase
{
    private const int DEFAULT_HUB = 1049588174021;
    private const string FROZEN_NOW = '2026-11-26T12:00:00+00:00';

    public function testAnAccountWithoutProductionGivesAnEmptyProfitOnTheDefaultHub(): void
    {
        $resource = $this->provide(new User());

        $this->assertSame([[], 0.0, 0, ['days' => 30, 'perDay' => null]], [$resource->lines, $resource->profitPerDay, $resource->unknownLineCount, $resource->taxes]);
        $this->assertSame(self::DEFAULT_HUB, $resource->hub['structureId']);
    }

    public function testTheResourceNamesTheSourcesUsedWhichAreThePaidPriceAndTheHubWithoutAFollowedPlan(): void
    {
        $resource = $this->provide(new User());

        $this->assertSame(['purchase' => 'paid', 'sale' => 'hub', 'followedTemplateName' => null], $resource->sources);
    }

    public function testAnAnonymousVisitorIsRejected(): void
    {
        $this->expectException(UnauthorizedHttpException::class);

        $this->provide(null);
    }

    public function testTheTaxWindowStartsThirtyDaysBeforeTheApplicationClock(): void
    {
        $sinceReceived = null;
        $journalRepository = $this->createStub(CachedWalletJournalEntryRepository::class);
        $journalRepository->method('planetaryTaxesByColonyAndDay')->willReturnCallback(
            static function (array $characters, \DateTimeImmutable $since) use (&$sinceReceived): array {
                $sinceReceived = $since;

                return [];
            },
        );

        $this->provide(new User(), $journalRepository);

        $this->assertNotNull($sinceReceived);
        $this->assertSame('2026-10-27T12:00:00+00:00', $sinceReceived->format(\DATE_ATOM));
    }

    private function provide(?User $user, ?CachedWalletJournalEntryRepository $journalRepository = null): PlanetaryProductionProfitResource
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        $colonyRepository = $this->createStub(PlanetaryColonyRepository::class);
        $colonyRepository->method('findByUser')->willReturn([]);
        $productionCalculator = $this->createStub(PlanetaryProductionCalculator::class);
        $productionCalculator->method('calculateProduction')->willReturn(['tiers' => [], 'totalDailyIsk' => 0.0, 'totalMonthlyIsk' => 0.0]);
        $schematicTypeRepository = $this->createStub(PlanetSchematicTypeRepository::class);
        $schematicTypeRepository->method('getSchematicMap')->willReturn([]);
        $paidPriceCalculator = new PlanetaryPaidPriceCalculator(
            $this->createStub(CachedWalletTransactionRepository::class),
            $schematicTypeRepository,
            $this->createStub(TypeNameResolver::class),
            new WalletReadingStateReader($this->createStub(CharacterWalletReadingRepository::class)),
        );
        if ($journalRepository === null) {
            $journalRepository = $this->createStub(CachedWalletJournalEntryRepository::class);
            $journalRepository->method('planetaryTaxesByColonyAndDay')->willReturn([]);
        }

        $calculator = new PlanetaryProductionProfitCalculator(
            $colonyRepository,
            $productionCalculator,
            $paidPriceCalculator,
            $this->createStub(StructureMarketService::class),
            $this->createStub(JitaMarketService::class),
            $journalRepository,
            $this->createStub(PlanetaryPlanTemplateRepository::class),
            self::DEFAULT_HUB,
            'Default Hub',
        );

        return (new PlanetaryProductionProfitProvider(new AuthenticatedUser($security), $calculator, new MockClock(self::FROZEN_NOW)))->provide(new Get());
    }
}
