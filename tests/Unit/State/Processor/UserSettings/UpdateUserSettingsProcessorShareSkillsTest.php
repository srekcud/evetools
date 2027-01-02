<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\UserSettings;

use ApiPlatform\Metadata\Patch;
use App\ApiResource\UserSettings\UserSettingsResource;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedStructureRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Processor\UserSettings\UpdateUserSettingsProcessor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

#[CoversClass(UpdateUserSettingsProcessor::class)]
#[Group('issue-2249')]
final class UpdateUserSettingsProcessorShareSkillsTest extends TestCase
{
    public function testTheOptInIsStoredAndAnsweredWhenSent(): void
    {
        $user = new User();
        $data = new UserSettingsResource();
        $data->shareSkillsWithCorporation = true;

        $resource = $this->process($user, $data);

        self::assertTrue($user->sharesSkillsWithCorporation());
        self::assertTrue($resource->shareSkillsWithCorporation);
    }

    public function testTheOptInCanBeWithdrawn(): void
    {
        $user = (new User())->setShareSkillsWithCorporation(true);
        $data = new UserSettingsResource();
        $data->shareSkillsWithCorporation = false;

        $resource = $this->process($user, $data);

        self::assertFalse($user->sharesSkillsWithCorporation());
        self::assertFalse($resource->shareSkillsWithCorporation);
    }

    public function testAnAbsentOptInLeavesTheStoredChoiceUnchanged(): void
    {
        $granted = (new User())->setShareSkillsWithCorporation(true);
        $refused = new User();

        $grantedResource = $this->process($granted, new UserSettingsResource());
        $refusedResource = $this->process($refused, new UserSettingsResource());

        self::assertTrue($granted->sharesSkillsWithCorporation());
        self::assertTrue($grantedResource->shareSkillsWithCorporation);
        self::assertFalse($refused->sharesSkillsWithCorporation());
        self::assertFalse($refusedResource->shareSkillsWithCorporation);
    }

    private function process(User $user, UserSettingsResource $data): UserSettingsResource
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        return (new UpdateUserSettingsProcessor(
            new AuthenticatedUser($security),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(CachedStructureRepository::class),
            $this->createStub(CachedAssetRepository::class),
            1049588174021,
            'Default structure',
        ))->process($data, new Patch());
    }
}
