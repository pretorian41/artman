<?php

declare(strict_types=1);

namespace App\Presentation\Http\Web;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Conditional GET for public cacheable responses (pages, sitemap, robots, API): a weak ETag from the body,
 * and 304 Not Modified when the client already has this version. Saves bandwidth for crawlers that revalidate.
 *
 * Runs late (negative priority), after PublicCache headers are set and the body is final.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -100)]
final class ConditionalGetListener
{
    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        if (!$event->isMainRequest() || !$request->isMethodCacheable() || 200 !== $response->getStatusCode()
            || !$response->headers->hasCacheControlDirective('public') || null !== $response->getEtag()) {
            return;
        }

        $content = $response->getContent();
        if (false === $content || '' === $content) {
            return; // streamed or binary file responses
        }

        $response->setEtag(hash('xxh128', $content), weak: true);
        $response->isNotModified($request);
    }
}
