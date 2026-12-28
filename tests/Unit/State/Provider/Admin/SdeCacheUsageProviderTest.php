<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Admin;

use ApiPlatform\Metadata\Get;
use App\Entity\Character;
use App\Entity\User;
use App\Industry\Infrastructure\Sde\SdeCacheUsage;
use App\Security\AdminChecker;
use App\Service\Account\AuthenticatedUser;
use App\State\Provider\Admin\SdeCacheUsageProvider;
use App\Tests\Unit\Industry\Infrastructure\Sde\InMemoryApcuAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

#[CoversClass(SdeCacheUsageProvider::class)]
#[Group('issue-1867')]
final class SdeCacheUsageProviderTest extends TestCase
{
    private const int ADMIN_EVE_CHARACTER_ID = 90_000_001;
    private const int OTHER_EVE_CHARACTER_ID = 90_000_002;

    public function testAnonymousReaderIsUnauthorized(): void
    {
        $this->expectException(UnauthorizedHttpException::class);

        $this->provider(null)->provide(new Get());
    }

    public function testNonAdminIsRefused(): void
    {
        $user = $this->createStub(User::class);
        $user->method('getMainCharacter')->willReturn((new Character())->setEveCharacterId(self::OTHER_EVE_CHARACTER_ID)->setName('Pilot'));

        $this->expectException(AccessDeniedHttpException::class);

        $this->provider($user)->provide(new Get());
    }

    private function provider(?User $user): SdeCacheUsageProvider
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $apcu = new InMemoryApcuAccess();

        return new SdeCacheUsageProvider(new AuthenticatedUser($security), new AdminChecker((string) self::ADMIN_EVE_CHARACTER_ID), $apcu, new SdeCacheUsage($apcu));
    }
}
