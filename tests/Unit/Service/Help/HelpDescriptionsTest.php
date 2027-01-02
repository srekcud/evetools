<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Help;

use App\Message\CheckStructureNotifications;
use App\Message\PurgeExpiredLineReservations;
use App\Message\PurgeInactiveAccounts;
use App\Message\SyncRegionalMarketVolumes;
use App\Scheduler\SyncScheduler;
use App\Service\ESI\AuthenticationService;
use App\Service\Help\HelpDescriptionMissing;
use App\Service\Help\HelpDescriptions;
use App\Service\Help\ScheduledSyncReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(HelpDescriptions::class)]
final class HelpDescriptionsTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        foreach (HelpDescriptions::LANGUAGES as $language) {
            yield $language => [$language];
        }
    }

    #[DataProvider('languages')]
    public function testEveryRequiredScopeHasANonEmptyDescription(string $language): void
    {
        $descriptions = new HelpDescriptions();

        foreach (AuthenticationService::getRequiredScopes() as $scope) {
            self::assertNotSame('', trim($descriptions->scopeUsage($scope, $language)), \sprintf('%s (%s)', $scope, $language));
        }
    }

    #[DataProvider('languages')]
    public function testEveryScheduledMessageHasANonEmptyLabel(string $language): void
    {
        $descriptions = new HelpDescriptions();

        foreach ($this->scheduledMessageClasses() as $messageClass) {
            self::assertNotSame('', trim($descriptions->syncLabel($messageClass, $language)), \sprintf('%s (%s)', $messageClass, $language));
        }
    }

    #[Group('issue-1301')]
    public function testExpiredLineReservationsPurgeIsLabelledInBothLanguages(): void
    {
        $descriptions = new HelpDescriptions();

        self::assertSame('Purge des réservations de lignes expirées', $descriptions->syncLabel(PurgeExpiredLineReservations::class, 'fr'));
        self::assertSame('Purge of expired line reservations', $descriptions->syncLabel(PurgeExpiredLineReservations::class, 'en'));
    }

    #[Group('issue-1990')]
    public function testInactiveAccountsPurgeIsLabelledInBothLanguages(): void
    {
        $descriptions = new HelpDescriptions();

        self::assertSame('Suppression des comptes sans connexion depuis 6 mois et des données de corporation sans personnage actif', $descriptions->syncLabel(PurgeInactiveAccounts::class, 'fr'));
        self::assertSame('Deletion of accounts with no login for 6 months and of corporation data without an active character', $descriptions->syncLabel(PurgeInactiveAccounts::class, 'en'));
    }

    #[Group('issue-2211')]
    #[DataProvider('languages')]
    public function testTheNotificationsScopeSaysTheStructureAlertsAreRelayedAndNoLongerClaimsToBeUnused(string $language): void
    {
        $usage = (new HelpDescriptions())->scopeUsage('esi-characters.read_notifications.v1', $language);

        self::assertStringContainsStringIgnoringCase('structure', $usage);
        self::assertStringNotContainsStringIgnoringCase('à l\'avance', $usage);
        self::assertStringNotContainsStringIgnoringCase('in advance', $usage);
    }

    #[Group('issue-2211')]
    #[DataProvider('languages')]
    public function testTheStructureNotificationsRelayIsLabelledInBothLanguages(string $language): void
    {
        $label = (new HelpDescriptions())->syncLabel(CheckStructureNotifications::class, $language);

        self::assertStringContainsStringIgnoringCase('structure', $label);
    }

    #[Group('issue-1404')]
    public function testTheRegionalMarketVolumesSyncMentionsTheHistoryOfThePlanetaryProductsInBothLanguages(): void
    {
        $descriptions = new HelpDescriptions();

        self::assertSame('Volumes de marché journaliers par région et historique des produits PI', $descriptions->syncLabel(SyncRegionalMarketVolumes::class, 'fr'));
        self::assertSame('Daily market volumes by region and PI product history', $descriptions->syncLabel(SyncRegionalMarketVolumes::class, 'en'));
    }

    #[Group('issue-2222')]
    #[DataProvider('languages')]
    public function testTheSkillQueueScopeIsNotDescribedAsRequestedInAdvance(string $language): void
    {
        $description = (new HelpDescriptions())->scopeUsage('esi-skills.read_skillqueue.v1', $language);

        self::assertStringNotContainsStringIgnoringCase('Requested in advance', $description);
        self::assertStringNotContainsStringIgnoringCase('à l\'avance', $description);
    }

    #[Group('issue-2222')]
    #[DataProvider('languages')]
    public function testTheFleetScopeStaysDescribedAsRequestedInAdvance(string $language): void
    {
        $description = (new HelpDescriptions())->scopeUsage('esi-fleets.read_fleet.v1', $language);

        self::assertMatchesRegularExpression('/advance|avance/', $description);
    }

    #[Group('issue-2219')]
    #[DataProvider('languages')]
    public function testTheFittingsScopeIsDescribedAsTheImportOfSavedFitsIntoADoctrine(string $language): void
    {
        $usage = (new HelpDescriptions())->scopeUsage('esi-fittings.read_fittings.v1', $language);

        self::assertStringContainsStringIgnoringCase('fit', $usage);
        self::assertStringContainsStringIgnoringCase('doctrine', $usage);
    }

    public function testNoDescriptionIsLeftForAScopeThatIsNoLongerRequired(): void
    {
        $required = AuthenticationService::getRequiredScopes();
        $described = (new HelpDescriptions())->describedScopes();

        self::assertSame([], array_values(array_diff($described, $required)));
        self::assertSame([], array_values(array_diff($required, $described)));
    }

    public function testNoDescriptionIsLeftForAMessageThatIsNoLongerScheduled(): void
    {
        $scheduled = $this->scheduledMessageClasses();
        $described = (new HelpDescriptions())->describedSyncMessages();

        self::assertSame([], array_values(array_diff($described, $scheduled)));
        self::assertSame([], array_values(array_diff($scheduled, $described)));
    }

    #[DataProvider('languages')]
    public function testOnDemandSyncsHaveANonEmptyLabel(string $language): void
    {
        $labels = (new HelpDescriptions())->onDemandSyncLabels($language);

        self::assertNotSame([], $labels);
        foreach ($labels as $label) {
            self::assertNotSame('', trim($label));
        }
    }

    public function testAMissingLanguageRaisesAnErrorNamingTheKeyAndTheLanguage(): void
    {
        $descriptions = new HelpDescriptions(['scope-a' => ['fr' => 'Usage']], [], []);

        $this->expectException(HelpDescriptionMissing::class);
        $this->expectExceptionMessage('scope-a');

        $descriptions->scopeUsage('scope-a', 'en');
    }

    public function testAnEmptyDescriptionRaisesAnError(): void
    {
        $descriptions = new HelpDescriptions(['scope-a' => ['fr' => 'Usage', 'en' => '  ']], [], []);

        $this->expectException(HelpDescriptionMissing::class);

        $descriptions->scopeUsage('scope-a', 'en');
    }

    public function testAnUnknownKeyRaisesAnErrorForSyncLabelsToo(): void
    {
        $descriptions = new HelpDescriptions([], [], []);

        $this->expectException(HelpDescriptionMissing::class);
        $this->expectExceptionMessage('App\Message\Unknown');

        $descriptions->syncLabel('App\Message\Unknown', 'fr');
    }

    /** @return list<string> */
    private function scheduledMessageClasses(): array
    {
        $reader = new ScheduledSyncReader([new SyncScheduler(new ArrayAdapter(), new LockFactory(new InMemoryStore()))]);

        return array_map(static fn ($sync): string => $sync->messageClass, $reader->read());
    }
}
