<?php

declare(strict_types=1);

namespace Looot\Tests\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** A PSR-18 client that answers from a queue and records every request. No network. */
final class MockHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface|\Throwable|callable(RequestInterface): ResponseInterface> */
    private array $queue = [];

    public function queue(ResponseInterface|\Throwable|callable ...$items): self
    {
        foreach ($items as $item) {
            $this->queue[] = $item;
        }
        return $this;
    }

    /** @param array<string, string> $headers */
    public function json(int $status, mixed $body, array $headers = []): self
    {
        return $this->queue(new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($body, JSON_UNESCAPED_SLASHES)));
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        if ($this->queue === []) {
            throw new \LogicException('MockHttpClient: no response queued for ' . $request->getMethod() . ' ' . $request->getUri());
        }
        $next = array_shift($this->queue);
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return is_callable($next) ? $next($request) : $next;
    }

    public function last(): RequestInterface
    {
        return $this->requests[count($this->requests) - 1];
    }

    /** @return array<string, string> The last request's query, decoded. */
    public function lastQuery(): array
    {
        parse_str($this->last()->getUri()->getQuery(), $q);
        return $q;
    }

    /** @return array<string, mixed> The last request's JSON body. */
    public function lastBody(): array
    {
        return json_decode((string) $this->last()->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
