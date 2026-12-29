<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use App\Message\PurgeInactiveAccounts;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

#[CoversNothing]
#[Group('issue-1990')]
final class InactiveAccountsPurgeMessengerRoutingTest extends TestCase
{
    private const string MESSENGER_CONFIG = __DIR__ . '/../../../config/packages/messenger.yaml';

    public function testTheInactiveAccountsPurgeIsRoutedToTheAsyncTransport(): void
    {
        $routing = Yaml::parseFile(self::MESSENGER_CONFIG)['framework']['messenger']['routing'];

        self::assertArrayHasKey(PurgeInactiveAccounts::class, $routing);
        self::assertSame('async', $routing[PurgeInactiveAccounts::class]);
    }
}
