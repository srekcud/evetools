<?php

declare(strict_types=1);

namespace App\Service\Timing;

use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class TimedResponse implements ResponseInterface
{
    public function __construct(
        public ResponseInterface $inner,
        private RequestTiming $timing,
    ) {
    }

    public function getStatusCode(): int
    {
        return Stopwatch::measure($this->inner->getStatusCode(...), $this->timing->recordEsiTime(...));
    }

    /**
     * @return array<string, list<string>>
     */
    public function getHeaders(bool $throw = true): array
    {
        return Stopwatch::measure(fn (): array => $this->inner->getHeaders($throw), $this->timing->recordEsiTime(...));
    }

    public function getContent(bool $throw = true): string
    {
        return Stopwatch::measure(fn (): string => $this->inner->getContent($throw), $this->timing->recordEsiTime(...));
    }

    /**
     * @return array<mixed>
     */
    public function toArray(bool $throw = true): array
    {
        return Stopwatch::measure(fn (): array => $this->inner->toArray($throw), $this->timing->recordEsiTime(...));
    }

    public function cancel(): void
    {
        $this->inner->cancel();
    }

    public function getInfo(?string $type = null): mixed
    {
        return $this->inner->getInfo($type);
    }
}
