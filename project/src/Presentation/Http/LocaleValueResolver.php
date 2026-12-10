<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Application\Locale\SupportedLocale;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * A controller argument of type SupportedLocale = the current request language (from the /{_locale} prefix).
 */
final readonly class LocaleValueResolver implements ValueResolverInterface
{
    /**
     * @return iterable<SupportedLocale>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (SupportedLocale::class !== $argument->getType()) {
            return [];
        }

        return [SupportedLocale::tryFrom($request->getLocale()) ?? SupportedLocale::default()];
    }
}
