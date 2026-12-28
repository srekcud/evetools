<?php

declare(strict_types=1);

namespace App\Service\Timing;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

final class TimedHttpClient implements HttpClientInterface
{
    public function __construct(
        private HttpClientInterface $inner,
        private readonly RequestTiming $timing,
    ) {
    }

    /**
     * @param array<mixed> $options
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $this->timing->recordEsiCall();

        return new TimedResponse(
            Stopwatch::measure(fn (): ResponseInterface => $this->inner->request($method, $url, $options), $this->timing->recordEsiTime(...)),
            $this->timing,
        );
    }

    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        $responses = $responses instanceof ResponseInterface ? [$responses] : $responses;
        $unwrapped = [];
        foreach ($responses as $response) {
            $unwrapped[] = $response instanceof TimedResponse ? $response->inner : $response;
        }

        return $this->inner->stream($unwrapped, $timeout);
    }

    /**
     * @param array<mixed> $options
     */
    public function withOptions(array $options): static
    {
        $clone = clone $this;
        $clone->inner = $this->inner->withOptions($options);

        return $clone;
    }
}
