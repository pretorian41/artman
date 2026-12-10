<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Request;

use App\Application\Locale\SupportedLocale;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * ?locale=uk|en — language of texts in the response (falls back to Ukrainian for untranslated content).
 */
final readonly class LocaleQuery
{
    public function __construct(
        #[Assert\Choice(choices: ['uk', 'en'], message: 'api.locale.invalid')]
        public string $locale = SupportedLocale::DEFAULT,
    ) {
    }

    public function supportedLocale(): SupportedLocale
    {
        return SupportedLocale::from($this->locale);
    }
}
