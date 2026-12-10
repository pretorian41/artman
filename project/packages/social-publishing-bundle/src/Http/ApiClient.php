<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Http;

use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Text;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * HTTP client for social network APIs: classifies errors (temporary / permanent / authorization / unknown
 * outcome) and guarantees that tokens and secrets never end up in error messages or logs.
 *
 * Symfony HttpClient adds the URL (with access_token in the query) to exception messages, so
 * the client's exceptions are never propagated as is.
 *
 * Each integration creates its own instance with its own ApiErrorParserInterface.
 */
final readonly class ApiClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        /** Platform name for messages ("Instagram"). */
        private string $platform,
        private ApiErrorParserInterface $errors = new JsonApiErrorParser(),
    ) {
    }

    /**
     * @param array<string, mixed> $options    Symfony HttpClient options
     * @param list<string|null>    $secrets    values to mask in messages
     * @param bool                 $idempotent false — for content-creating requests: if no response is received,
     *                                         the outcome is unknown and an automatic retry may create a duplicate
     *
     * @return array<mixed>
     *
     * @throws SocialApiException
     */
    public function request(string $method, string $url, array $options, array $secrets = [], bool $idempotent = true): array
    {
        $options['timeout'] ??= 30;

        try {
            $response = $this->httpClient->request($method, $url, $options);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (ExceptionInterface $e) {
            $message = Text::social('api.connection', ['platform' => $this->platform, 'message' => self::redact($e->getMessage(), $secrets, $url)]);

            throw $idempotent ? SocialApiException::temporary($this->platform, $message) : SocialApiException::uncertain($this->platform, $message);
        }

        try {
            $data = '' === $body ? [] : json_decode($body, true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }

        if ($status >= 200 && $status < 300 && \is_array($data)) {
            return $data;
        }

        $apiMessage = self::redact($this->errors->message($status, $data) ?? \sprintf('HTTP %d', $status), $secrets, $url);
        $message = Text::social('api.response', ['platform' => $this->platform, 'message' => $apiMessage]);

        if ($this->errors->isAuthError($status, $data)) {
            throw SocialApiException::unauthorized($this->platform, $message);
        }
        if ($this->errors->isTransient($status, $data)) {
            throw SocialApiException::temporary($this->platform, $message);
        }
        if ($status >= 500 || !\is_array($data)) {
            throw $idempotent ? SocialApiException::temporary($this->platform, $message) : SocialApiException::uncertain($this->platform, $message);
        }

        throw SocialApiException::permanent($this->platform, $message);
    }

    /**
     * @param list<string|null> $secrets
     */
    public static function redact(string $message, array $secrets, string $url = ''): string
    {
        // URL query parameters may contain tokens — strip them entirely.
        if ('' !== $url && str_contains($url, '?')) {
            $message = str_replace($url, strtok($url, '?').'?…', $message);
        }
        $message = preg_replace('/(access_token|client_secret|refresh_token|code)=[^&\s"]+/i', '$1=***', $message) ?? $message;

        foreach ($secrets as $secret) {
            if (null !== $secret && '' !== $secret) {
                $message = str_replace($secret, '***', $message);
            }
        }

        return mb_substr($message, 0, 1000);
    }
}
