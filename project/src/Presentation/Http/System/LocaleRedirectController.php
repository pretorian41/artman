<?php

declare(strict_types=1);

namespace App\Presentation\Http\System;

use App\Application\Locale\SupportedLocale;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * "/" → home page in the browser language (Accept-Language), Ukrainian by default.
 * The response depends on a header, so it is not cached in shared caches (Vary + private).
 */
final readonly class LocaleRedirectController
{
    public function __construct(
        private UrlGeneratorInterface $urls,
    ) {
    }

    #[Route('/', name: 'root', methods: ['GET'])]
    public function __invoke(Request $request): RedirectResponse
    {
        $locale = $request->getPreferredLanguage(array_map(
            static fn (SupportedLocale $l): string => $l->value,
            SupportedLocale::cases(),
        )) ?? SupportedLocale::DEFAULT;

        $response = new RedirectResponse($this->urls->generate('home', ['_locale' => $locale]), RedirectResponse::HTTP_FOUND);
        $response->setVary('Accept-Language');
        $response->setPrivate();

        return $response;
    }
}
