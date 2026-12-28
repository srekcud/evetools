<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Assets;

use ApiPlatform\Metadata\Put;
use App\ApiResource\Assets\CorpAssetVisibilityResource;
use App\ApiResource\Input\Assets\UpdateCorpVisibilityInput;
use App\Entity\Character;
use App\Entity\CorpAssetVisibility;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Repository\CorpAssetVisibilityRepository;
use App\Repository\UserRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\CharacterService;
use App\Service\ESI\CorporationService;
use App\State\Processor\Assets\UpdateCorpVisibilityProcessor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Uid\Uuid;

#[CoversClass(UpdateCorpVisibilityProcessor::class)]
#[Group('issue-358')]
class UpdateCorpVisibilityProcessorTest extends TestCase
{
    private const string ALICE_ID = '0199a1f0-0000-7000-8000-000000358001';
    private const string BOB_ID = '0199a1f0-0000-7000-8000-000000358002';
    private const string OTHER_CORPORATION_PLAYER_ID = '0199a1f0-0000-7000-8000-000000358003';

    private Security&Stub $security;
    private EntityManagerInterface&MockObject $em;
    private CorpAssetVisibilityRepository&Stub $visibilityRepository;
    private CharacterService&Stub $characterService;
    private CorporationService&Stub $corporationService;
    private UserRepository&Stub $userRepository;
    private UpdateCorpVisibilityProcessor $processor;

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->visibilityRepository = $this->createStub(CorpAssetVisibilityRepository::class);
        $this->characterService = $this->createStub(CharacterService::class);
        $this->corporationService = $this->createStub(CorporationService::class);
        $this->userRepository = $this->createStub(UserRepository::class);
        $this->userRepository->method('findPlayersOfCorporation')->willReturnCallback(
            fn (int $corporationId): array => $corporationId === 98000001
                ? [$this->player(self::ALICE_ID, 'Alice Voss'), $this->player(self::BOB_ID, 'Bob Tamm')]
                : [],
        );

        $this->processor = new UpdateCorpVisibilityProcessor(
            new AuthenticatedUser($this->security),
            $this->em,
            $this->visibilityRepository,
            $this->characterService,
            $this->corporationService,
            $this->userRepository);
    }

    // ===========================================
    // Successful operations
    // ===========================================

    public function testDirectorCanSaveValidDivisions(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->visibilityRepository->method('findByCorporationId')->willReturn(null);
        $this->corporationService->method('getDivisions')->willReturn([
            1 => 'Materials',
            2 => 'Ships',
            3 => 'Ammo',
        ]);

        $this->em->expects($this->once())->method('persist');
        $this->em->expects($this->once())->method('flush');

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [1, 3];

        $result = $this->processor->process($input, new Put());

        $this->assertInstanceOf(CorpAssetVisibilityResource::class, $result);
        $this->assertSame([1, 3], $result->visibleDivisions);
        $this->assertTrue($result->isDirector);
        $this->assertSame('TestDirector', $result->configuredByName);
        $this->assertNotNull($result->updatedAt);
    }

    public function testEmptyArrayIsValid(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->visibilityRepository->method('findByCorporationId')->willReturn(null);
        $this->corporationService->method('getDivisions')->willReturn([1 => 'Materials']);

        $this->em->expects($this->once())->method('persist');
        $this->em->expects($this->once())->method('flush');

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [];

        $result = $this->processor->process($input, new Put());

        $this->assertSame([], $result->visibleDivisions);
    }

    public function testUpsertUpdatesExistingConfig(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->corporationService->method('getDivisions')->willReturn([1 => 'Materials', 2 => 'Ships']);

        $existing = new CorpAssetVisibility();
        $existing->setCorporationId(98000001);
        $existing->setVisibleDivisions([1]);
        $existing->setConfiguredBy($user);
        $this->visibilityRepository->method('findByCorporationId')->willReturn($existing);

        $this->em->expects($this->once())->method('persist');
        $this->em->expects($this->once())->method('flush');

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [1, 2];

        $result = $this->processor->process($input, new Put());

        $this->assertSame([1, 2], $result->visibleDivisions);
    }

    public function testBlueprintsOfHiddenDivisionsAreSharedByDefault(): void
    {
        $saved = $this->savedVisibilityOfADirector();

        $result = $this->processor->process(new UpdateCorpVisibilityInput(), new Put());

        $this->assertTrue($saved->sharesBlueprintsOfHiddenDivisions());
        $this->assertTrue($result->shareBlueprintsOfHiddenDivisions);
    }

    public function testDirectorCanStopSharingTheBlueprintsOfHiddenDivisions(): void
    {
        $saved = $this->savedVisibilityOfADirector();
        $input = new UpdateCorpVisibilityInput();
        $input->shareBlueprintsOfHiddenDivisions = false;

        $result = $this->processor->process($input, new Put());

        $this->assertFalse($saved->sharesBlueprintsOfHiddenDivisions());
        $this->assertFalse($result->shareBlueprintsOfHiddenDivisions);
    }

    public function testDuplicateDivisionsAreDeduped(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->visibilityRepository->method('findByCorporationId')->willReturn(null);
        $this->corporationService->method('getDivisions')->willReturn([1 => 'Materials']);

        $this->em->expects($this->once())->method('persist');

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [1, 1, 3, 3];

        $result = $this->processor->process($input, new Put());

        $this->assertSame([1, 3], $result->visibleDivisions);
    }

    // ===========================================
    // Division names fetch errors (issue #14 follow-up)
    // ===========================================

    public function testDivisionsFetchFailurePropagatesAndSavesNothing(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->visibilityRepository->method('findByCorporationId')->willReturn(null);

        $esiFailure = EsiApiException::fromResponse(503, 'ESI request failed', '/corporations/98000001/divisions/');
        $this->corporationService->method('getDivisions')->willThrowException($esiFailure);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [1, 3];

        // EsiAuthFailureListener turns this exception into an HTTP 503 ESI_API_ERROR response
        $this->expectExceptionObject($esiFailure);

        $this->createProcessorThatMustNotSave()->process($input, new Put());
    }

    public function testMissingDirectorTokenPropagatesEveAuthRequiredAndSavesNothing(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->visibilityRepository->method('findByCorporationId')->willReturn(null);

        $authRequired = new EveAuthRequiredException('2112000001');
        $this->corporationService->method('getDivisions')->willThrowException($authRequired);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [1];

        // EsiAuthFailureListener turns this exception into an HTTP 401 EVE_AUTH_REQUIRED response
        $this->expectExceptionObject($authRequired);

        $this->createProcessorThatMustNotSave()->process($input, new Put());
    }

    // ===========================================
    // Authorization errors
    // ===========================================

    public function testThrowsUnauthorizedWhenNoUser(): void
    {
        $this->security->method('getUser')->willReturn(null);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [1];

        $this->expectException(UnauthorizedHttpException::class);

        $this->processor->process($input, new Put());
    }

    public function testThrowsAccessDeniedWhenNoMainCharacter(): void
    {
        $user = $this->createStub(User::class);
        $user->method('getMainCharacter')->willReturn(null);
        $this->security->method('getUser')->willReturn($user);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [1];

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('No main character set');

        $this->processor->process($input, new Put());
    }

    public function testNonDirectorCannotUpdateVisibility(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(false);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [1];

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('Only Directors can configure asset visibility');

        $this->processor->process($input, new Put());
    }

    // ===========================================
    // Validation errors
    // ===========================================

    public function testThrowsBadRequestForDivisionZero(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [0];

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Each division must be an integer between 1 and 7');

        $this->processor->process($input, new Put());
    }

    public function testThrowsBadRequestForDivisionEight(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [8];

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Each division must be an integer between 1 and 7');

        $this->processor->process($input, new Put());
    }

    public function testThrowsBadRequestForNegativeDivision(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [-1];

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Each division must be an integer between 1 and 7');

        $this->processor->process($input, new Put());
    }

    // ===========================================
    // Restricted divisions (issue #358)
    // ===========================================

    public function testRestrictedDivisionIsSavedWithItsPlayersDedupedAndReturnedWithTheirNames(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->corporationService->method('getDivisions')->willReturn([1 => 'Materials', 2 => 'Ships', 3 => 'Ammo']);
        $existing = new CorpAssetVisibility();
        $existing->setCorporationId(98000001);
        $this->visibilityRepository->method('findByCorporationId')->willReturn($existing);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [2];
        $input->restrictedDivisions = [3 => [self::BOB_ID, self::ALICE_ID, self::BOB_ID]];

        $result = $this->processor->process($input, new Put());

        $this->assertSame([3 => [self::BOB_ID, self::ALICE_ID]], $existing->getRestrictedDivisions());
        $this->assertSame([2], $existing->getVisibleDivisions());
        $this->assertSame(
            [3 => [['id' => self::BOB_ID, 'name' => 'Bob Tamm'], ['id' => self::ALICE_ID, 'name' => 'Alice Voss']]],
            $result->restrictedDivisions,
        );
    }

    public function testDivisionBothVisibleToAllMembersAndRestrictedToAListIsRejectedAndNothingIsSaved(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->visibilityRepository->method('findByCorporationId')->willReturn(null);

        $input = new UpdateCorpVisibilityInput();
        $input->visibleDivisions = [1];
        $input->restrictedDivisions = [1 => [self::ALICE_ID]];

        $this->expectException(BadRequestHttpException::class);

        $this->createProcessorThatMustNotSave()->process($input, new Put());
    }

    public function testPlayerOfAnotherCorporationInAListIsRejectedAndNothingIsSaved(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->visibilityRepository->method('findByCorporationId')->willReturn(null);

        $input = new UpdateCorpVisibilityInput();
        $input->restrictedDivisions = [3 => [self::ALICE_ID, self::OTHER_CORPORATION_PLAYER_ID]];

        $this->expectException(BadRequestHttpException::class);

        $this->createProcessorThatMustNotSave()->process($input, new Put());
    }

    public function testDivisionWithAnEmptyListIsSavedMaskedAndLeavesTheRestrictedDivisions(): void
    {
        $user = $this->createDirectorUser();
        $this->security->method('getUser')->willReturn($user);
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->corporationService->method('getDivisions')->willReturn([1 => 'Materials', 3 => 'Ammo']);
        $existing = new CorpAssetVisibility();
        $existing->setCorporationId(98000001);
        $existing->setRestrictedDivisions([3 => [self::ALICE_ID]]);
        $this->visibilityRepository->method('findByCorporationId')->willReturn($existing);

        $input = new UpdateCorpVisibilityInput();
        $input->restrictedDivisions = [3 => [], 1 => [self::BOB_ID]];

        $result = $this->processor->process($input, new Put());

        $this->assertSame([1 => [self::BOB_ID]], $existing->getRestrictedDivisions());
        $this->assertSame([], $existing->getVisibleDivisions());
        $this->assertSame([1], array_keys($result->restrictedDivisions));
    }

    // ===========================================
    // Helpers
    // ===========================================

    /**
     * Division names are fetched before saving: an ESI failure must leave the visibility config untouched.
     */
    private function createProcessorThatMustNotSave(): UpdateCorpVisibilityProcessor
    {
        $this->em->expects($this->never())->method('persist');
        $this->em->expects($this->never())->method('flush');

        return $this->processor;
    }

    private function player(string $userId, string $name): User&Stub
    {
        $character = $this->createStub(Character::class);
        $character->method('getName')->willReturn($name);

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(Uuid::fromString($userId));
        $user->method('getMainCharacter')->willReturn($character);

        return $user;
    }

    private function createDirectorUser(): User&Stub
    {
        $character = $this->createStub(Character::class);
        $character->method('getCorporationId')->willReturn(98000001);
        $character->method('getName')->willReturn('TestDirector');

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(Uuid::v4());
        $user->method('getMainCharacter')->willReturn($character);

        return $user;
    }

    private function savedVisibilityOfADirector(): CorpAssetVisibility
    {
        $this->security->method('getUser')->willReturn($this->createDirectorUser());
        $this->characterService->method('canReadCorporationAssets')->willReturn(true);
        $this->corporationService->method('getDivisions')->willReturn([1 => 'Materials']);
        $saved = (new CorpAssetVisibility())->setCorporationId(98000001);
        $this->visibilityRepository->method('findByCorporationId')->willReturn($saved);
        $this->em->expects($this->once())->method('flush');

        return $saved;
    }
}
