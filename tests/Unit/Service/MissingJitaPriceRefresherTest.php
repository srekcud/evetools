<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Message\RefreshJitaPrices;
use App\Service\MissingJitaPriceRefresher;
use App\Tests\Unit\Industry\Infrastructure\Market\RecordingMessageBus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(MissingJitaPriceRefresher::class)]
final class MissingJitaPriceRefresherTest extends TestCase
{
    private RecordingMessageBus $bus;
    private MissingJitaPriceRefresher $refresher;

    protected function setUp(): void
    {
        $this->bus = new RecordingMessageBus();
        $this->refresher = new MissingJitaPriceRefresher($this->bus, new ArrayAdapter());
    }

    public function testNothingIsPostedWithoutMissingType(): void
    {
        $this->refresher->request([]);

        $this->assertSame([], $this->bus->dispatched);
    }

    public function testMissingTypesArePostedInOneMessage(): void
    {
        $this->refresher->request([100, 101]);

        $this->assertEquals([new RefreshJitaPrices([100, 101])], $this->bus->dispatched);
    }

    public function testTypeAlreadyRequestedInTheWindowIsNotPostedAgain(): void
    {
        $this->refresher->request([100]);
        $this->refresher->request([100]);
        $this->refresher->request([100, 101]);

        $this->assertEquals([new RefreshJitaPrices([100]), new RefreshJitaPrices([101])], $this->bus->dispatched);
    }
}
