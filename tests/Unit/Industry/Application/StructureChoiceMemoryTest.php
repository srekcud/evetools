<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\StructureChoice;
use App\Industry\Application\StructureChoiceMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StructureChoiceMemory::class)]
#[Group('issue-1569')]
final class StructureChoiceMemoryTest extends TestCase
{
    public function testAChoiceIsComputedOncePerKey(): void
    {
        $memory = new StructureChoiceMemory();
        $computed = [];
        $choiceOf = static function (string $key) use ($memory, &$computed): StructureChoice {
            return $memory->choiceOf($key, static function () use ($key, &$computed): StructureChoice {
                $computed[] = $key;

                return StructureChoice::notConfigured();
            });
        };

        $first = $choiceOf('manufacturing');
        $repeated = $choiceOf('manufacturing');
        $choiceOf('reaction');

        self::assertSame($first, $repeated);
        self::assertSame(['manufacturing', 'reaction'], $computed);
    }
}
