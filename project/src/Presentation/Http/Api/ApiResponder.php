<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api;

use App\Application\Locale\SupportedLocale;
use App\Presentation\Http\Web\PublicCache;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * The single shape of successful API responses: {"data": …, "meta"?: …, "links"?: …}.
 */
final readonly class ApiResponder
{
    private const array CONTEXT = [
        DateTimeNormalizer::FORMAT_KEY => \DATE_ATOM,
        AbstractObjectNormalizer::SKIP_NULL_VALUES => false,
        'json_encode_options' => \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION,
    ];

    public function __construct(
        private SerializerInterface $serializer,
    ) {
    }

    /**
     * @param array<string, mixed>|null  $meta
     * @param array<string, string|null> $links
     */
    public function data(mixed $data, SupportedLocale $locale, ?array $meta = null, array $links = []): JsonResponse
    {
        $payload = ['data' => $data];
        if (null !== $meta) {
            $payload['meta'] = $meta;
        }
        if ([] !== $links) {
            $payload['links'] = $links;
        }

        $response = new JsonResponse($this->serializer->serialize($payload, 'json', self::CONTEXT), json: true);
        $response->headers->set('Content-Language', $locale->value);

        // The public read-only API is cached the same way as HTML pages.
        return PublicCache::apply($response);
    }
}
