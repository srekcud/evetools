<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Industry\Domain\LaunchJobGroup;
use App\Service\Industry\Project\Action\LaunchJobGroupPresenter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LaunchJobGroupPresenter::class)]
final class LaunchJobGroupPresenterTest extends TestCase
{
    public function testGroupsKeepTheirOrderInTheArrayForm(): void
    {
        $arrays = LaunchJobGroupPresenter::toArrays([new LaunchJobGroup('Bravo', 116, 3), new LaunchJobGroup(null, 115, 1)]);

        self::assertSame([['characterName' => 'Bravo', 'runs' => 116, 'count' => 3], ['characterName' => null, 'runs' => 115, 'count' => 1]], $arrays);
    }

    public function testNoGroupGivesNoArray(): void
    {
        self::assertSame([], LaunchJobGroupPresenter::toArrays([]));
    }
}
