<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\WorkerDatabaseConnectionKeeper;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Query;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(WorkerDatabaseConnectionKeeper::class)]
final class WorkerDatabaseConnectionKeeperTest extends TestCase
{
    private const string WORKER_RUNTIME_MODE = 'web=1&worker=1';
    private const string WEB_RUNTIME_MODE = 'web=1';

    public function testAWorkerRequestChecksTheConnectionBeforeTheApplicationUsesIt(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('executeQuery')->with('SELECT 1');

        $this->keeper($connection)->check($this->event(self::WORKER_RUNTIME_MODE));
    }

    public function testAConnectionClosedByTheServerDoesNotFailTheRequestAndIsLogged(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('executeQuery')->willThrowException(new ConnectionLost($this->createStub(DriverException::class), new Query('SELECT 1', [], [])));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        $this->keeper($connection, $logger)->check($this->event(self::WORKER_RUNTIME_MODE));
    }

    public function testARequestOutsideWorkerModeDoesNotTouchTheDatabase(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('executeQuery');

        $this->keeper($connection)->check($this->event(self::WEB_RUNTIME_MODE));
    }

    public function testASubRequestDoesNotTouchTheDatabase(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('executeQuery');

        $this->keeper($connection)->check($this->event(self::WORKER_RUNTIME_MODE, HttpKernelInterface::SUB_REQUEST));
    }

    private function keeper(Connection $connection, ?LoggerInterface $logger = null): WorkerDatabaseConnectionKeeper
    {
        return new WorkerDatabaseConnectionKeeper($connection, $logger ?? $this->createStub(LoggerInterface::class));
    }

    private function event(string $runtimeMode, int $requestType = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        $request = Request::create('/api/me', server: ['APP_RUNTIME_MODE' => $runtimeMode]);

        return new RequestEvent($this->createStub(HttpKernelInterface::class), $request, $requestType);
    }
}
