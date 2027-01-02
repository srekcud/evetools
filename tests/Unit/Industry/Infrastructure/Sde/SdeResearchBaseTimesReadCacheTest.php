<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Industry\Domain\ActivityKind;
use App\Industry\Infrastructure\Sde\SdeReadCache;
use App\Industry\Infrastructure\Sde\SdeResearchBaseTimes;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivityRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(SdeResearchBaseTimes::class)]
#[Group('issue-2041')]
final class SdeResearchBaseTimesReadCacheTest extends TestCase
{
    private const int PRODUCT = 587;

    public function testABaseTimeIsReadOnceFromTheSdeForEachProductAndActivity(): void
    {
        $products = $this->createMock(IndustryActivityProductRepository::class);
        $products->expects($this->exactly(2))->method('findBlueprintForProduct')->willReturn(null);
        $times = new SdeResearchBaseTimes($products, $this->createStub(IndustryActivityRepository::class), $this->memorizingCache());

        foreach ([ActivityKind::Copying, ActivityKind::Copying, ActivityKind::ResearchTime, ActivityKind::ResearchTime] as $activity) {
            self::assertNull($times->of(self::PRODUCT, $activity));
        }
    }

    private function memorizingCache(): SdeReadCache
    {
        return new class implements SdeReadCache {
            private array $values = [];

            public function remember(string $key, \Closure $load): mixed
            {
                if (!\array_key_exists($key, $this->values)) {
                    $this->values[$key] = $load();
                }

                return $this->values[$key];
            }
        };
    }
}
