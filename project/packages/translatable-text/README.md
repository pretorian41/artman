# artman/translatable-text

`TranslatableText` — human-facing text without a ready-made string: a translation key + parameters (+ domain).

- Translated at display time (`TranslatableInterface`), in the viewer's language.
- A parameter may be another `TranslatableText` — it is translated into the same language.
- `toArray()` / `fromArray()` — for storing in a JSON column (errors written by a worker).
- The translator returns an unknown key as is, so old records with ready-made text are displayed unchanged.
- `TranslatableExceptionTrait` — an exception whose message is shown to a person; `getMessage()` returns the key and parameters for logs.

```php
throw new SomeException(new TranslatableText('publication.image_processing', ['file' => $name], 'social'));
```

Tests: `composer install && vendor/bin/phpunit`.
