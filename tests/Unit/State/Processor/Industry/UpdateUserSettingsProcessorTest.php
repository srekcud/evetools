<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry;

use ApiPlatform\Metadata\Patch;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Industry\UserSettingsResource;
use App\ApiResource\Input\Industry\UpdateUserSettingsInput;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryUserSettings;
use App\Industry\Domain\RawMaterialSafetyMargin;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\User;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Processor\Industry\UpdateUserSettingsProcessor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use App\Repository\IndustryProjectRepository;

#[CoversClass(UpdateUserSettingsProcessor::class)]
#[Group('issue-200')]
final class UpdateUserSettingsProcessorTest extends TestCase
{
    private const int JITA_SYSTEM_ID = 30000142;
    private const int RENS_SYSTEM_ID = 30002510;
    private const int AMARR_SYSTEM_ID = 30002187;
    private const int PERIMETER_SYSTEM_ID = 30000144;
    private const int DEFAULT_HUB_SYSTEM_ID = 30000772;
    private const int SYSTEM_ID_ABSENT_FROM_THE_SDE = 30099999;
    private const int OTHER_SYSTEM_ID_ABSENT_FROM_THE_SDE = 30088888;

    private User $user;
    private IndustryUserSettings $settings;

    /** @var list<IndustryProject> */
    private array $openProjects = [];

    protected function setUp(): void
    {
        $this->user = new User();
        $this->settings = (new IndustryUserSettings())
            ->setUser($this->user)
            ->setExportCostPerM3(1200.0)
            ->setFavoriteManufacturingSystemId(self::AMARR_SYSTEM_ID)
            ->setFavoriteReactionSystemId(self::PERIMETER_SYSTEM_ID);
    }

    public function testValidatedBoundaryValuesAreStoredAsSentAndFlushedOnce(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->exportCostPerM3 = 0.0;

        $this->patch($input);

        self::assertSame(0.0, $this->settings->getExportCostPerM3());
    }

    #[Group('issue-1905')]
    public function testTheMaxJobDurationIsStoredAndReturned(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->maxJobDurationDays = 3.5;

        $resource = $this->patch($input);

        self::assertSame([3.5, 3.5], [$this->settings->getMaxJobDurationDays(), $resource->maxJobDurationDays]);
    }

    #[Group('issue-1905')]
    public function testAPatchWithoutMaxJobDurationKeepsTheStoredOne(): void
    {
        $this->settings->setMaxJobDurationDays(7.0);
        $input = new UpdateUserSettingsInput();
        $input->exportCostPerM3 = 640.0;

        $this->patch($input);

        self::assertSame(7.0, $this->settings->getMaxJobDurationDays());
    }

    #[Group('issue-2245')]
    public function testTheRawMaterialSafetyMarginIsStoredAndReturned(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->rawMaterialSafetyMarginPercent = 5;

        $resource = $this->patch($input);

        self::assertSame([5, 5], [$this->settings->getRawMaterialSafetyMarginPercent(), $resource->rawMaterialSafetyMarginPercent]);
    }

    #[Group('issue-2245')]
    public function testAPatchWithoutRawMaterialSafetyMarginKeepsTheStoredOne(): void
    {
        $this->settings->setRawMaterialSafetyMarginPercent(7);
        $input = new UpdateUserSettingsInput();
        $input->exportCostPerM3 = 640.0;

        $this->patch($input);

        self::assertSame(7, $this->settings->getRawMaterialSafetyMarginPercent());
    }

    #[Group('issue-2245')]
    public function testANewAccountMarginIsAppliedToTheOpenProjectsThatFollowTheAccountDefaultOnly(): void
    {
        $following = $this->projectWithTritanium(1_250, null);
        $overridden = $this->projectWithTritanium(1_250, 20);
        $this->openProjects = [$following, $overridden];
        $input = new UpdateUserSettingsInput();
        $input->rawMaterialSafetyMarginPercent = 10;

        $this->patch($input);

        self::assertSame([1_375, 1_500], [$following->getBomItems()->first()->getRequiredQuantity(), $overridden->getBomItems()->first()->getRequiredQuantity()]);
    }

    private function projectWithTritanium(int $requiredQuantity, ?int $overridePercent): IndustryProject
    {
        $project = new IndustryProject($this->user);
        $project->changeProductionSettings($project->getProductionSettings()->withRawMaterialSafetyMarginPercent($overridePercent));
        $line = (new IndustryProjectBomLine())->setTypeId(34)->setTypeName('Tritanium')->setIsJob(false)->setRequiredQuantity($requiredQuantity);
        $project->addBomLine($line);
        ProjectRawMaterialSafetyMargins::applyToLine($line, new RawMaterialSafetyMargin($overridePercent ?? 0));

        return $project;
    }

    public function testSettingsAbsentFromThePatchAreUnchanged(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->exportCostPerM3 = 640.0;

        $this->patch($input);

        self::assertSame(
            [640.0, self::AMARR_SYSTEM_ID, self::PERIMETER_SYSTEM_ID],
            [
                $this->settings->getExportCostPerM3(),
                $this->settings->getFavoriteManufacturingSystemId(),
                $this->settings->getFavoriteReactionSystemId(),
            ],
        );
    }

    public function testReturnedResourceCarriesTheStoredSettingsAndTheFavoriteSystemNames(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->favoriteManufacturingSystemId = self::JITA_SYSTEM_ID;
        $input->favoriteReactionSystemId = self::RENS_SYSTEM_ID;
        $input->exportCostPerM3 = 850.0;

        $resource = $this->patch($input);

        self::assertEquals(
            [
                'favoriteManufacturingSystemId' => self::JITA_SYSTEM_ID,
                'favoriteManufacturingSystemName' => 'Jita',
                'favoriteReactionSystemId' => self::RENS_SYSTEM_ID,
                'favoriteReactionSystemName' => 'Rens',
                'exportCostPerM3' => 850.0,
                'courierHubSolarSystemId' => self::DEFAULT_HUB_SYSTEM_ID,
                'courierHubSolarSystemName' => 'C-J6MT',
                'jumpBridgeCostPerM3' => 0.0,
                'maxJobDurationDays' => 2.0,
                'rawMaterialSafetyMarginPercent' => 0,
            ],
            get_object_vars($resource),
        );
    }

    public function testUnchangedFavoriteSystemsAreReturnedWithTheirNames(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->exportCostPerM3 = 640.0;

        $resource = $this->patch($input);

        self::assertSame(
            [self::AMARR_SYSTEM_ID, 'Amarr', self::PERIMETER_SYSTEM_ID, 'Perimeter'],
            [
                $resource->favoriteManufacturingSystemId,
                $resource->favoriteManufacturingSystemName,
                $resource->favoriteReactionSystemId,
                $resource->favoriteReactionSystemName,
            ],
        );
    }

    #[DataProvider('favoriteSystemsSent')]
    public function testFavoriteSystemIdIsStoredWhenPositiveAndClearedOtherwise(
        ?int $sentManufacturingSystemId,
        ?int $sentReactionSystemId,
        ?int $storedManufacturingSystemId,
        ?int $storedReactionSystemId,
    ): void {
        $input = new UpdateUserSettingsInput();
        $input->favoriteManufacturingSystemId = $sentManufacturingSystemId;
        $input->favoriteReactionSystemId = $sentReactionSystemId;

        $resource = $this->patch($input);

        self::assertSame(
            [$storedManufacturingSystemId, $storedReactionSystemId, $storedManufacturingSystemId, $storedReactionSystemId],
            [
                $this->settings->getFavoriteManufacturingSystemId(),
                $this->settings->getFavoriteReactionSystemId(),
                $resource->favoriteManufacturingSystemId,
                $resource->favoriteReactionSystemId,
            ],
        );
    }

    public static function favoriteSystemsSent(): iterable
    {
        yield 'positive ids are stored' => [self::JITA_SYSTEM_ID, self::RENS_SYSTEM_ID, self::JITA_SYSTEM_ID, self::RENS_SYSTEM_ID];
        yield 'zero clears the favorite system' => [0, 0, null, null];
        yield 'negative id clears the favorite system' => [-1, -30000142, null, null];
        yield 'absent ids leave the favorite systems unchanged' => [null, null, self::AMARR_SYSTEM_ID, self::PERIMETER_SYSTEM_ID];
        yield 'manufacturing cleared, reaction stored' => [0, self::RENS_SYSTEM_ID, null, self::RENS_SYSTEM_ID];
        yield 'manufacturing stored, reaction cleared' => [self::JITA_SYSTEM_ID, -7, self::JITA_SYSTEM_ID, null];
    }

    public function testClearedFavoriteSystemsAreReturnedWithoutName(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->favoriteManufacturingSystemId = 0;
        $input->favoriteReactionSystemId = -1;

        $resource = $this->patch($input);

        self::assertSame(
            [null, null, null, null],
            [
                $resource->favoriteManufacturingSystemId,
                $resource->favoriteManufacturingSystemName,
                $resource->favoriteReactionSystemId,
                $resource->favoriteReactionSystemName,
            ],
        );
    }

    public function testFavoriteManufacturingSystemAbsentFromTheSdeIsRefusedAndNothingIsStored(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->favoriteManufacturingSystemId = self::SYSTEM_ID_ABSENT_FROM_THE_SDE;
        $input->favoriteReactionSystemId = self::RENS_SYSTEM_ID;
        $input->exportCostPerM3 = 975.0;

        $refusal = $this->patchExpectingRefusal($input, $this->settings);

        self::assertSame(
            [422, ['favoriteManufacturingSystemId' => self::SYSTEM_ID_ABSENT_FROM_THE_SDE]],
            [$refusal->getStatusCode(), $this->refusedValuesByPropertyPath($refusal)],
        );
        self::assertSame(
            [self::AMARR_SYSTEM_ID, self::PERIMETER_SYSTEM_ID, 1200.0],
            $this->storedSettings(),
        );
    }

    public function testFavoriteReactionSystemAbsentFromTheSdeIsRefusedAndNothingIsStored(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->favoriteManufacturingSystemId = self::JITA_SYSTEM_ID;
        $input->favoriteReactionSystemId = self::OTHER_SYSTEM_ID_ABSENT_FROM_THE_SDE;
        $input->exportCostPerM3 = 700.0;

        $refusal = $this->patchExpectingRefusal($input, $this->settings);

        self::assertSame(
            [422, ['favoriteReactionSystemId' => self::OTHER_SYSTEM_ID_ABSENT_FROM_THE_SDE]],
            [$refusal->getStatusCode(), $this->refusedValuesByPropertyPath($refusal)],
        );
        self::assertSame(
            [self::AMARR_SYSTEM_ID, self::PERIMETER_SYSTEM_ID, 1200.0],
            $this->storedSettings(),
        );
    }

    public function testFavoriteSystemAbsentFromTheSdeIsRefusedWithoutWritingTheSettingsOfANewUser(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->favoriteReactionSystemId = self::SYSTEM_ID_ABSENT_FROM_THE_SDE;
        $input->exportCostPerM3 = 975.0;

        $refusal = $this->patchExpectingRefusal($input, null);

        self::assertSame(
            [422, ['favoriteReactionSystemId' => self::SYSTEM_ID_ABSENT_FROM_THE_SDE]],
            [$refusal->getStatusCode(), $this->refusedValuesByPropertyPath($refusal)],
        );
    }

    #[Group('issue-1286')]
    public function testCourierHubAndBridgeRateAreStoredAsSentAndReturnedWithTheNameOfTheHubSystem(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->courierHubSolarSystemId = self::RENS_SYSTEM_ID;
        $input->jumpBridgeCostPerM3 = 75.5;

        $resource = $this->patch($input);

        self::assertSame(
            [self::RENS_SYSTEM_ID, 75.5, self::RENS_SYSTEM_ID, 'Rens', 75.5],
            [
                $this->settings->getCourierHubSolarSystemId(),
                $this->settings->getJumpBridgeCostPerM3(),
                $resource->courierHubSolarSystemId,
                $resource->courierHubSolarSystemName,
                $resource->jumpBridgeCostPerM3,
            ],
        );
    }

    #[Group('issue-1286')]
    public function testZeroBridgeRateIsStoredAsSent(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->jumpBridgeCostPerM3 = 0.0;

        $resource = $this->patch($input);

        self::assertSame([0.0, 0.0], [$this->settings->getJumpBridgeCostPerM3(), $resource->jumpBridgeCostPerM3]);
    }

    #[Group('issue-1286')]
    public function testCourierHubAndBridgeRateAbsentFromThePatchAreUnchanged(): void
    {
        $this->settings->setCourierHubSolarSystemId(self::AMARR_SYSTEM_ID)->setJumpBridgeCostPerM3(35.0);
        $input = new UpdateUserSettingsInput();
        $input->exportCostPerM3 = 640.0;

        $resource = $this->patch($input);

        self::assertSame(
            [self::AMARR_SYSTEM_ID, 35.0, self::AMARR_SYSTEM_ID, 'Amarr', 35.0],
            [
                $this->settings->getCourierHubSolarSystemId(),
                $this->settings->getJumpBridgeCostPerM3(),
                $resource->courierHubSolarSystemId,
                $resource->courierHubSolarSystemName,
                $resource->jumpBridgeCostPerM3,
            ],
        );
    }

    #[Group('issue-1286')]
    public function testCourierHubAbsentFromTheSdeIsRefusedAndNothingIsStored(): void
    {
        $input = new UpdateUserSettingsInput();
        $input->courierHubSolarSystemId = self::SYSTEM_ID_ABSENT_FROM_THE_SDE;
        $input->jumpBridgeCostPerM3 = 80.0;
        $input->exportCostPerM3 = 975.0;

        $refusal = $this->patchExpectingRefusal($input, $this->settings);

        self::assertSame(
            [422, ['courierHubSolarSystemId' => self::SYSTEM_ID_ABSENT_FROM_THE_SDE]],
            [$refusal->getStatusCode(), $this->refusedValuesByPropertyPath($refusal)],
        );
        self::assertSame(
            [self::DEFAULT_HUB_SYSTEM_ID, 0.0, 1200.0],
            [$this->settings->getCourierHubSolarSystemId(), $this->settings->getJumpBridgeCostPerM3(), $this->settings->getExportCostPerM3()],
        );
    }

    #[Group('issue-1286')]
    public function testUserWithoutSettingsRowGetsTheDefaultCourierHubAndBridgeRateAfterAPatchOfAnotherSetting(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);
        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturn(null);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('persist')->with($this->isInstanceOf(IndustryUserSettings::class));
        $entityManager->expects($this->once())->method('flush');
        $input = new UpdateUserSettingsInput();
        $input->exportCostPerM3 = 700.0;

        $resource = (new UpdateUserSettingsProcessor(new AuthenticatedUser($security), $settingsRepository, $this->solarSystemRepository(), $entityManager, $this->createStub(IndustryProjectRepository::class), new ProjectRawMaterialSafetyMargins($settingsRepository)))
            ->process($input, new Patch());

        self::assertSame(
            [700.0, self::DEFAULT_HUB_SYSTEM_ID, 'C-J6MT', 0.0],
            [$resource->exportCostPerM3, $resource->courierHubSolarSystemId, $resource->courierHubSolarSystemName, $resource->jumpBridgeCostPerM3],
        );
    }

    #[Group('issue-347')]
    public function testSalesFeeRatesAreNoLongerPartOfTheUserSettings(): void
    {
        $remaining = [];
        foreach ([UpdateUserSettingsInput::class, UserSettingsResource::class, IndustryUserSettings::class] as $class) {
            foreach (['brokerFeeRate', 'salesTaxRate'] as $property) {
                if (property_exists($class, $property)) {
                    $remaining[] = $class.'::$'.$property;
                }
            }
        }

        self::assertSame([], $remaining);
    }

    private function patchExpectingRefusal(UpdateUserSettingsInput $input, ?IndustryUserSettings $storedSettings): ValidationException
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);
        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturn($storedSettings);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        try {
            (new UpdateUserSettingsProcessor(new AuthenticatedUser($security), $settingsRepository, $this->solarSystemRepository(), $entityManager, $this->createStub(IndustryProjectRepository::class), new ProjectRawMaterialSafetyMargins($settingsRepository)))
                ->process($input, new Patch());
        } catch (ValidationException $refusal) {
            return $refusal;
        }

        self::fail('The settings update was not refused.');
    }

    private function refusedValuesByPropertyPath(ValidationException $refusal): array
    {
        $refusedValues = [];
        foreach ($refusal->getConstraintViolationList() as $violation) {
            $refusedValues[$violation->getPropertyPath()] = $violation->getInvalidValue();
        }

        return $refusedValues;
    }

    private function storedSettings(): array
    {
        return [
            $this->settings->getFavoriteManufacturingSystemId(),
            $this->settings->getFavoriteReactionSystemId(),
            $this->settings->getExportCostPerM3(),
        ];
    }

    private function patch(UpdateUserSettingsInput $input): UserSettingsResource
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);
        $settingsRepository = $this->createMock(IndustryUserSettingsRepository::class);
        $settingsRepository->expects($this->once())
            ->method('findOneBy')
            ->with($this->identicalTo(['user' => $this->user]))
            ->willReturn($this->settings);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->once())->method('flush');

        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('findOpenOwnedBy')->willReturnCallback(fn (User $owner): array => $owner === $this->user ? $this->openProjects : []);

        return (new UpdateUserSettingsProcessor(new AuthenticatedUser($security), $settingsRepository, $this->solarSystemRepository(), $entityManager, $projectRepository, new ProjectRawMaterialSafetyMargins($settingsRepository)))
            ->process($input, new Patch());
    }

    private function solarSystemRepository(): MapSolarSystemRepository
    {
        $solarSystemsInTheSde = [
            self::JITA_SYSTEM_ID => (new MapSolarSystem())->setSolarSystemId(self::JITA_SYSTEM_ID)->setSolarSystemName('Jita'),
            self::RENS_SYSTEM_ID => (new MapSolarSystem())->setSolarSystemId(self::RENS_SYSTEM_ID)->setSolarSystemName('Rens'),
            self::AMARR_SYSTEM_ID => (new MapSolarSystem())->setSolarSystemId(self::AMARR_SYSTEM_ID)->setSolarSystemName('Amarr'),
            self::PERIMETER_SYSTEM_ID => (new MapSolarSystem())->setSolarSystemId(self::PERIMETER_SYSTEM_ID)->setSolarSystemName('Perimeter'),
            self::DEFAULT_HUB_SYSTEM_ID => (new MapSolarSystem())->setSolarSystemId(self::DEFAULT_HUB_SYSTEM_ID)->setSolarSystemName('C-J6MT'),
        ];
        $solarSystemRepository = $this->createStub(MapSolarSystemRepository::class);
        $solarSystemRepository->method('find')
            ->willReturnCallback(static fn (mixed $solarSystemId): ?MapSolarSystem => $solarSystemsInTheSde[$solarSystemId] ?? null);

        return $solarSystemRepository;
    }
}
