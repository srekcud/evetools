<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Admin;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class ListableInMemoryTransport extends InMemoryTransport
{
    private ?\Throwable $failure = null;
    private ?int $idRemovedRightAfterTheNextListing = null;

    public function failWith(\Throwable $failure): void
    {
        $this->failure = $failure;
    }

    public function removeRightAfterTheNextListing(int $id): void
    {
        $this->idRemovedRightAfterTheNextListing = $id;
    }

    public function get(int $fetchSize = 1): iterable
    {
        $this->throwConfiguredFailure();

        return parent::get($fetchSize);
    }

    public function reject(Envelope $envelope): void
    {
        $this->throwConfiguredFailure();

        parent::reject($envelope);
    }

    public function all(?int $limit = null): array
    {
        $this->throwConfiguredFailure();
        $envelopes = parent::all($limit);

        if (null !== $this->idRemovedRightAfterTheNextListing) {
            $removed = parent::find($this->idRemovedRightAfterTheNextListing);
            $this->idRemovedRightAfterTheNextListing = null;
            if (null !== $removed) {
                parent::reject($removed);
            }
        }

        return $envelopes;
    }

    public function find(mixed $id): ?Envelope
    {
        $this->throwConfiguredFailure();

        return parent::find($id);
    }

    public function getMessageCount(): int
    {
        $this->throwConfiguredFailure();

        return parent::getMessageCount();
    }

    private function throwConfiguredFailure(): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }
    }
}
