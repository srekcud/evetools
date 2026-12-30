<?php

declare(strict_types=1);

namespace App\Tests\Functional\Profiler;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2059')]
final class ProfilerFileOpenBlockedTest extends WebTestCase
{
    public function testTheProfilerCannotOpenAProjectFile(): void
    {
        $client = self::createClient();

        $client->request('GET', '/_profiler/open?file=composer.json&line=1');

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheProfilerHomeStaysAvailable(): void
    {
        $client = self::createClient();

        $client->request('GET', '/_profiler/');

        self::assertNotSame(404, $client->getResponse()->getStatusCode());
    }
}
