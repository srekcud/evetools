<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Account;

use App\Entity\User;
use App\Service\Account\AuthenticatedUser;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;

final class AuthenticatedUserTest extends TestCase
{
    public function testRequireReturnsTheAuthenticatedUser(): void
    {
        $user = new User();

        self::assertSame($user, $this->authenticatedUserFor($user)->require());
    }

    public function testRequireRejectsAnAnonymousRequestWithA401(): void
    {
        $this->expectException(UnauthorizedHttpException::class);
        $this->expectExceptionMessage('Unauthorized');

        $this->authenticatedUserFor(null)->require();
    }

    public function testRequireRejectsATokenThatIsNotAnApplicationUser(): void
    {
        $this->expectException(UnauthorizedHttpException::class);

        $this->authenticatedUserFor(new InMemoryUser('someone', null))->require();
    }

    public function testTheRejectionAsksForABearerToken(): void
    {
        try {
            $this->authenticatedUserFor(null)->require();
            self::fail('An anonymous request must be rejected');
        } catch (UnauthorizedHttpException $exception) {
            self::assertSame(401, $exception->getStatusCode());
            self::assertSame('Bearer', $exception->getHeaders()['WWW-Authenticate']);
        }
    }

    private function authenticatedUserFor(?UserInterface $user): AuthenticatedUser
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        return new AuthenticatedUser($security);
    }
}
