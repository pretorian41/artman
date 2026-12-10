<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Test;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * A fake social network API on top of MockHttpClient (for integration tests): responses by "METHOD URL-fragment",
 * all requests are recorded for assertions. A request without a configured response fails the test.
 *
 *     $api = new FakeHttpApi($mockHttpClient);
 *     $api->on('POST', '/media_publish', ['id' => '178']);
 *     $api->on('GET', '/boards', fn () => new MockResponse('{}', ['http_code' => 500]));
 */
final class FakeHttpApi
{
    /** @var list<array{method: string, needle: string, response: array<mixed>|\Closure(): MockResponse, times: int|null}> */
    private array $routes = [];

    /** @var list<array{method: string, url: string, options: array<mixed>}> */
    public array $requests = [];

    public function __construct(MockHttpClient $client)
    {
        $client->setResponseFactory(function (string $method, string $url, array $options): ResponseInterface {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            foreach ($this->routes as $i => $route) {
                if ($route['method'] !== $method || !str_contains($url, $route['needle'])) {
                    continue;
                }
                $times = $route['times'];
                if (null !== $times) {
                    if (0 === $times) {
                        continue;
                    }
                    $this->routes[$i]['times'] = $times - 1;
                }

                $response = $route['response'];

                return $response instanceof \Closure ? $response() : new MockResponse(json_encode($response, \JSON_THROW_ON_ERROR), ['http_code' => 200]);
            }

            throw new \LogicException(\sprintf('Unexpected social API request: %s %s', $method, $url));
        });
    }

    /**
     * @param array<mixed>|\Closure(): MockResponse $response
     * @param int|null                              $times    how many times to respond (null — always)
     */
    public function on(string $method, string $needle, array|\Closure $response, ?int $times = null): self
    {
        $this->routes[] = ['method' => $method, 'needle' => $needle, 'response' => $response, 'times' => $times];

        return $this;
    }

    /**
     * @param array<mixed> $body
     *
     * @return \Closure(): MockResponse
     */
    public static function error(int $status, array $body): \Closure
    {
        return static fn (): MockResponse => new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), ['http_code' => $status]);
    }

    /**
     * @return list<array{method: string, url: string, options: array<mixed>}>
     */
    public function requestsTo(string $method, string $needle): array
    {
        return array_values(array_filter($this->requests, static fn (array $r): bool => $r['method'] === $method && str_contains($r['url'], $needle)));
    }

    /**
     * Body of a form request (MockHttpClient passes the body as a string).
     *
     * @param array{options: array<mixed>} $request
     *
     * @return array<mixed>
     */
    public static function formBody(array $request): array
    {
        $body = $request['options']['body'] ?? '';
        if (\is_string($body)) {
            parse_str($body, $parsed);

            return $parsed;
        }

        return \is_array($body) ? $body : [];
    }

    /**
     * @param array{options: array<mixed>} $request
     *
     * @return array<mixed>
     */
    public static function jsonBody(array $request): array
    {
        $body = $request['options']['body'] ?? '';

        return \is_string($body) ? (array) json_decode($body, true, 64, \JSON_THROW_ON_ERROR) : [];
    }
}
