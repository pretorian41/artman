# artman/content-pages-bundle

Editable content pages for a Symfony site: per locale a title, a lead, a rich text body and SEO texts,
addressed by a key (`about`, `contacts`, `home`, …). A page is created on its first save — nothing to seed.

- **Entities**: `Page` (`content_page`) and `PageTranslation` (`content_page_translation`), one row per locale.
- **Safety**: bodies are sanitized by `RichTextSanitizer` (symfony/html-sanitizer) on save and again on output.
  Allowed: `p h2 h3 strong b em i s ul ol li blockquote br hr a[href]` (http, https, mailto, tel; `rel="noopener"`).
  `h1` becomes `h2`, `h4–h6` become `h3`.
- **Locale fallback**: title, lead and body fall back to `fallback_locale`; SEO texts never do.

## Configuration

```yaml
# config/packages/content_pages.yaml
content_pages:
    locales: [uk, en]     # form tabs; the first is the default
    fallback_locale: uk
```

Create the tables with a Doctrine migration (`doctrine:migrations:diff`).

## Templates

```twig
{% set about = page('about') %}            {# PageView|null in the request locale #}
<h1>{{ about.title ?? 'about.title'|trans }}</h1>
{{ about.bodyHtml|raw }}                   {# sanitized #}
{{ any_html|rich_text }}                   {# sanitize other HTML with the same allowlist #}
```

## Forms (EasyAdmin or any Symfony form)

```php
$page = $pageService->edit('about');                       // stored page or a new one, every locale present
$form = $formFactory->create(PageType::class, $page, ['with_lead' => false]);
// … handle the request …
$pageService->save($page);                                  // sanitizes and flushes
```

`PageType` renders locale tabs (Bootstrap 5 markup); `RichTextType` is a textarea upgraded to TipTap.
The form theme `@ContentPages/form/theme.html.twig` is registered automatically when TwigBundle is installed.

## The editor (AssetMapper + Stimulus)

The controller is served by AssetMapper as `@artman/content-pages/controllers/rich_text_controller.js`.
Install TipTap into the importmap and register the controller:

```bash
php bin/console importmap:require @tiptap/core @tiptap/starter-kit
```

```php
// importmap.php — a bare name for the controller's logical path
'@artman/content-pages/rich_text_controller.js' => ['path' => '@artman/content-pages/controllers/rich_text_controller.js'],
```

```js
// assets/admin.js
import { app } from './stimulus_bootstrap.js';
import RichTextController from '@artman/content-pages/rich_text_controller.js';
app.register('rich-text', RichTextController);
```

Without JavaScript the field stays a textarea with HTML; the server sanitizes it either way.

## Tests

```bash
composer install && vendor/bin/phpunit
```
