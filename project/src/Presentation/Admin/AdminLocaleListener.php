<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Application\Locale\SupportedLocale;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Admin panel language: the EasyAdmin switcher adds ?_locale=uk|en to the current URL,
 * and the choice is remembered in the session. Defaults to Ukrainian.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 33)]
final readonly class AdminLocaleListener
{
    public const string SESSION_KEY = '_admin_locale';

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if ('/admin' !== $path && !str_starts_with($path, '/admin/')) {
            return;
        }

        $chosen = SupportedLocale::tryFrom($request->query->getString('_locale'));
        if (null !== $chosen) {
            $request->getSession()->set(self::SESSION_KEY, $chosen->value);
            $request->setLocale($chosen->value);

            return;
        }

        $stored = $request->hasPreviousSession() ? $request->getSession()->get(self::SESSION_KEY) : null;
        $request->setLocale(SupportedLocale::tryFrom(\is_string($stored) ? $stored : '')->value ?? SupportedLocale::DEFAULT);
    }
}
