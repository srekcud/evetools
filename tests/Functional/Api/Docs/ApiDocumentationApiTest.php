<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Docs;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2075')]
final class ApiDocumentationApiTest extends WebTestCase
{
    private const float MAX_CACHED_CALL_SECONDS = 0.1;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    public function testTheSecondDocumentCallIsServedFromTheCacheWithTheSameBody(): void
    {
        $this->client->request('GET', '/api/docs.json');
        self::assertResponseIsSuccessful();
        $firstBody = (string) $this->client->getResponse()->getContent();

        $startedAt = hrtime(true);
        $this->client->request('GET', '/api/docs.json');
        $elapsedSeconds = (hrtime(true) - $startedAt) / 1_000_000_000;

        self::assertResponseIsSuccessful();
        self::assertSame($firstBody, (string) $this->client->getResponse()->getContent());
        self::assertLessThan(self::MAX_CACHED_CALL_SECONDS, $elapsedSeconds);
    }

    public function testACachedDocumentKeepsItsContentType(): void
    {
        $this->client->request('GET', '/api/docs.jsonld');
        $firstContentType = $this->client->getResponse()->headers->get('Content-Type');

        $this->client->request('GET', '/api/docs.jsonld');

        self::assertResponseIsSuccessful();
        self::assertSame($firstContentType, $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('ld+json', (string) $firstContentType);
    }

    public function testTheHtmlDocumentationNoLongerAnswersAServerError(): void
    {
        $this->client->request('GET', '/api/docs', server: ['HTTP_ACCEPT' => 'text/html']);

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
    }

    public function testTheDocumentStaysPublic(): void
    {
        $this->client->request('GET', '/api/docs.json');

        self::assertResponseStatusCodeSame(200);
    }

    public function testOtherApiRoutesStillRequireAuthentication(): void
    {
        $this->client->request('GET', '/api/me', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }
}
