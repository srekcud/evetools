<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2044')]
final class ProjectReadJsonLdApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;

    private const string JSON = 'application/json';
    private const string JSON_LD = 'application/ld+json';

    public function testBomMembersCarryTheSameRowsInJsonLdAsInJson(): void
    {
        $this->setUpIshtarGroupProject();
        $uri = $this->projectUri($this->ishtarBatch).'/bom';
        $this->em->clear();

        self::assertEquals($this->readRows($uri, self::JSON), $this->readRows($uri, self::JSON_LD));
    }

    public function testPlaceActionMembersCarryTheSameRowsInJsonLdAsInJson(): void
    {
        $this->setUpIshtarGroupProject();
        $this->em->clear();

        $rows = $this->readRows('/api/industry/place-actions', self::JSON);

        self::assertNotSame([], $rows);
        self::assertSame($rows, $this->readRows('/api/industry/place-actions', self::JSON_LD));
    }

    private function readRows(string $uri, string $accept): array
    {
        $this->actAs($this->owner);
        $this->client->request('GET', $uri, server: ['HTTP_ACCEPT' => $accept]);

        self::assertResponseStatusCodeSame(200);
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return self::JSON_LD === $accept ? $decoded['member'] : $decoded;
    }
}
