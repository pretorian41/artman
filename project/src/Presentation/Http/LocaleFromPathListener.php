<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Application\Locale\SupportedLocale;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Determines the request language before routing (RouterListener has priority 32):
 *
 * - site: the path prefix (/uk/…, /en/…), so that the 404 page for /en/non-existent-path is in English;
 *   for matched routes the language is then set by the _locale parameter;
 * - API: ?locale=uk|en — validation errors and Problem Details are returned in the same language.
 *
 * The admin panel has its own language selection (AdminLocaleListener).
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 33)]
final readonly class LocaleFromPathListener
{
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $path = $request->getPathInfo();

        if (1 === preg_match('#^/('.SupportedLocale::ROUTE_REQUIREMENT.')(?:/|$)#', $path, $match)) {
            $request->setLocale($match[1]);

            return;
        }

        if (str_starts_with($path, '/api/')) {
            $request->setLocale(SupportedLocale::tryFrom($request->query->getString('locale'))->value ?? SupportedLocale::DEFAULT);
        }
    }
}
