<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain\JobMatching;

use App\Industry\Domain\JobMatching\CandidateJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CandidateJob::class)]
#[Group('issue-1719')]
final class CandidateJobTest extends TestCase
{
    public function testAJobIsNotSpreadOverSeveralLinesUnlessSaidSo(): void
    {
        $job = new CandidateJob(9_101, 12, 'installer-2117');

        $this->assertFalse($job->spreadable);
    }
}
