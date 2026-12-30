<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Account;

use App\Service\Account\PostHogDeletionFailedException;
use App\Service\Account\PostHogPersonEraser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(PostHogPersonEraser::class)]
final class PostHogPersonEraserTest extends TestCase
{
    private const string USER_ID = '0190f6c2-0000-7000-8000-000000000001';
    private const string API_KEY = 'phx_fake_personal_key';
    private const string PROJECT_ID = '426169';
    private const string ACCEPTED = '{"persons_found":1,"persons_queued_for_deletion":1,"persons_deleted":0,"deletion_errors":[]}';

    private BufferingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new BufferingLogger();
    }

    public function testDeletesThePersonWithTheirEventsAndRecordingsOnTheEuApi(): void
    {
        $requests = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['normalized_headers']['authorization'], json_decode($options['body'], true)];

            return new MockResponse(self::ACCEPTED, ['http_code' => 202]);
        });

        (new PostHogPersonEraser($httpClient, $this->logger, self::API_KEY, self::PROJECT_ID))->erase(self::USER_ID);

        self::assertSame([[
            'POST',
            'https://eu.posthog.com/api/projects/426169/persons/bulk_delete/',
            ['Authorization: Bearer ' . self::API_KEY],
            ['distinct_ids' => [self::USER_ID], 'delete_events' => true, 'delete_recordings' => true],
        ]], $requests);
        self::assertSame([], $this->logger->cleanLogs());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function incompleteConfigurations(): iterable
    {
        yield 'no key' => ['', self::PROJECT_ID];
        yield 'no project' => [self::API_KEY, ''];
    }

    #[DataProvider('incompleteConfigurations')]
    public function testSendsNothingWhenPostHogIsNotConfigured(string $apiKey, string $projectId): void
    {
        $httpClient = new MockHttpClient();

        (new PostHogPersonEraser($httpClient, $this->logger, $apiKey, $projectId))->erase(self::USER_ID);

        self::assertSame(0, $httpClient->getRequestsCount());
        self::assertSame([LogLevel::WARNING], array_column($this->logger->cleanLogs(), 0));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failedAnswers(): iterable
    {
        yield 'refused key' => [new MockResponse('{}', ['http_code' => 401])];
        yield 'server error' => [new MockResponse('', ['http_code' => 503])];
        yield 'partial deletion' => [new MockResponse('{"deletion_errors":[{"person_uuid":"p","step":"events"}]}', ['http_code' => 202])];
        yield 'unreadable answer' => [new MockResponse('<html></html>', ['http_code' => 202])];
        yield 'network failure' => [new MockResponse('', ['error' => 'Connection refused'])];
    }

    public function testAKeyPastedWithItsLineBreakIsSentWithoutIt(): void
    {
        $response = new MockResponse(self::ACCEPTED, ['http_code' => 202]);

        (new PostHogPersonEraser(new MockHttpClient($response), $this->logger, self::API_KEY . "\r\n", self::PROJECT_ID))->erase(self::USER_ID);

        self::assertSame(['Authorization: Bearer ' . self::API_KEY], $response->getRequestOptions()['normalized_headers']['authorization']);
    }

    #[DataProvider('failedAnswers')]
    public function testAFailureIsLoggedAndThrownSoMessengerRetries(MockResponse $response): void
    {
        $eraser = new PostHogPersonEraser(new MockHttpClient($response), $this->logger, self::API_KEY, self::PROJECT_ID);

        try {
            $eraser->erase(self::USER_ID);
            self::fail('The deletion failure must be thrown.');
        } catch (PostHogDeletionFailedException $exception) {
            self::assertNull($exception->getPrevious());
        }

        $logs = $this->logger->cleanLogs();
        self::assertSame([LogLevel::ERROR], array_column($logs, 0));
        self::assertStringNotContainsString(self::API_KEY, serialize(array_map(static fn (array $log): array => [$log[1], array_filter($log[2], is_scalar(...))], $logs)));
    }
}
