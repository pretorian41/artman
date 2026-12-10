# Архітектура

Symfony — незалежний backend. Twig, EasyAdmin і майбутній SPA (через `/api/v1`) —
лише клієнти одних і тих самих application-сценаріїв.

## Шари (`src/`)

| Шар | Namespace | Що містить | Залежить від |
|---|---|---|---|
| Domain | `App\Domain\<Контекст>\{Entity,Enum,ValueObject,…}` | Сутності (Doctrine attributes), стани, доменні правила | — |
| Application | `App\Application\<Контекст>\…` | Use cases (команди + обробники), DTO, інтерфейси портів (`SocialPublisherInterface`, сховище файлів) | Domain |
| Infrastructure | `App\Infrastructure\…` | Doctrine repositories, локальне файлове сховище, API Instagram/Pinterest, Scheduler, health check | Domain, Application |
| Presentation | `App\Presentation\{Http\Web,Http\Api\V1,Admin}` | Тонкі контролери, Twig, API DTO-відповіді, EasyAdmin | Application |

Правила:

- Контролери: прийняти запит → валідувати → викликати use case → сформувати відповідь.
- Бізнес-операції, що змінюють стан, живуть лише в Application і однаково викликаються з Twig, EasyAdmin, API чи консолі.
- API ніколи не повертає Doctrine-сутності — тільки Response DTO через Symfony Serializer.
- Авторизація не проникає в Domain/Application: use case отримує ідентифікатор актора, а не сесію.

Doctrine мапить сутності з `src/Domain` (attribute mapping), тож окремі
mapping-класи не потрібні — це свідомий компроміс на користь простоти.
Репозиторії: інтерфейси в `Domain\*\Repository`, реалізації — `Infrastructure\Persistence\Doctrine`.

## Каталог

| Сутність | Ключові правила |
|---|---|
| `Project` | Id — UUID v7 (генерується в конструкторі). Статус змінюється лише `publish()` / `archive()` / `moveToDraft()`. Публікація без фото заборонена. `publishedAt` — дата **першої** публікації. Порядок фото — лише через `addImage()` / `removeImage()` / `reorderImages()`. |
| `ProjectImage` | Шляхи відносні до кореня сховища. `optimizedPath`/`thumbnailPath` = `null`, доки фото не оброблене. |
| `Category`, `Tag` | Slug генерується з назви, якщо порожній (`SlugGenerator`, українська транслітерація). Тег унікальний за slug: «Акрил» і «акрил» — один тег. |

Видимість: `PUBLIC` — у портфоліо і соцмережах; `PRIVATE` — лише адмін;
`SOCIAL_ONLY` — лише соцмережі (`Project::isListedPublicly()`, `isSocialPublishable()`).

Усі дати — `timestamptz` (абсолютний момент часу; важливо для планування публікацій).

Use cases (`Application\Catalog\*Service`, `Application\Media\*`) викликаються з EasyAdmin
через `persistEntity()`/`updateEntity()`/`deleteEntity()` і кастомні дії; ті самі методи
використовуватиме API.

## Публічний сайт (read side)

`Application\Catalog\PublicCatalog` повертає лише view-DTO (`Application\Catalog\View\*`),
ніколи сутності. Ці самі DTO використає `/api/v1` (етап 4), тож правила видимості
й формування URL зображень описані один раз — у `CatalogViewFactory` і репозиторіях.

| Що | Де показується |
|---|---|
| `PUBLISHED` + `PUBLIC` | портфоліо, категорії, теги, головна, sitemap |
| `PUBLISHED` + `SOCIAL_ONLY` | лише за прямим посиланням `/work/{slug}` з `noindex` (на неї ведуть пости в соцмережах) |
| `PRIVATE`, `DRAFT`, `ARCHIVED` | 404 |

Маршрути (з префіксом мови): `/{uk|en}`, `/portfolio`, `/portfolio/category/{slug}`, `/portfolio/tag/{slug}`, `/work/{slug}`,
`/about`, `/contacts`; без префікса — `/sitemap.xml`, `/robots.txt`, `/site.webmanifest`. Пагінація — `?page=N`
(кожна сторінка має свій canonical і `rel=prev/next` у `<head>`).

SEO:

| Що | Як |
|---|---|
| title / description | унікальні; для категорій і тегів — власні SEO-поля (uk/en окремо, без підстановки іншої мови), інакше з назви й опису |
| canonical, hreflang | на кожній сторінці; `x-default` = uk |
| robots | `noindex` для `SOCIAL_ONLY`-робіт, помилок і тегів без опису (`noindex, follow` — тонкий дубль сітки портфоліо) |
| Open Graph | `og:image` з розмірами й alt; сторінки без власного фото — обкладинка рекомендованої роботи (`default_og_image()`) |
| sitemap.xml | uk/en з hreflang, усі фото кожної роботи (image sitemap), `lastmod` (для списків — найсвіжіша зміна), теги з описом |
| robots.txt | закриває `/admin` і `/api/` (JSON-версія для власних клієнтів), посилання на sitemap |
| хлібні крихти | видимі (`web/_breadcrumbs.html.twig`) і в JSON-LD — з одного списку |
| іконки | `favicon.svg`/PNG/ICO, `apple-touch-icon`, webmanifest, `theme-color` |

Швидкість (Core Web Vitals):

- фото: `srcset` з WebP — мініатюра 800, варіанти 1280 і 2048 px (`ProjectImage::$variants`, без збільшення
  маленьких фото); JPEG 2048 лишається в `src` (fallback, лайтбокс, соцмережі). Фото, оброблені до появи варіантів, —
  `app:media:generate-variants` (виконується в `deploy.sh`, ідемпотентно);
- перше фото роботи — `<link rel="preload" as="image" imagesrcset … fetchpriority="high">` (LCP), решта — `loading="lazy"`;
  явні `width`/`height` (без зсувів макета);
- стиснення zstd/gzip і `immutable`-кеш для медіа й версіонованих assets — у Caddy.

Кешування: публічні відповіді — `Cache-Control: public, max-age=60, s-maxage=300`
(`Presentation\Http\Web\PublicCache`); у prod їх тримає Symfony HttpCache. Слабкий ETag з тіла і `304 Not Modified`
на повторних запитах (`ConditionalGetListener`). Публічні сторінки не відкривають сесію. Зміни з адмінки видно на сайті
не пізніше ніж за 5 хв.

Тексти «Про мене», контакти, соцмережі — `SiteSettings` (адмінка → Налаштування).

## Мови (uk / en)

- URL: `/uk/…` і `/en/…` (`/` → мова браузера за `Accept-Language`, 302 + `Vary`). Slug спільний для обох мов.
  Без префікса: `/health`, `/sitemap.xml`, `/robots.txt`, `/api/…`, `/admin`.
- Усі тексти для людей — лише у `project/translations/` (обидві мови, однаковий набір ключів; сторожі —
  `tests/Unit/Translation/*`, `AdminTranslationsTest`). Службові тексти (логи, внутрішні винятки, опис команд) — англійською в коді.

  | Домен | Файли | Де використовується |
  |---|---|---|
  | `messages` | `messages+intl-icu.{uk,en}.yaml` | публічний сайт |
  | `admin` | `admin+intl-icu.{uk,en}.yaml` | EasyAdmin (`setTranslationDomain('admin')`), шаблони `admin/*`, flash, консольні команди |
  | `errors` | `errors+intl-icu.{uk,en}.yaml` | доменні винятки (`TranslatableText`) |
  | `social`, `instagram`, `pinterest` | `packages/*/translations/` | форма каналів, помилки публікацій і API — переклади постачають бандли |
  | `api` | `api+intl-icu.{uk,en}.yaml` | Problem Details у `/api/v1` |
  | `validators` | `validators.{uk,en}.yaml` | власні повідомлення `Assert` (формат Symfony, `{{ limit }}`); стандартні — з Symfony |
- Повідомлення винятків — `Artman\TranslatableText\TranslatableText` (пакет `artman/translatable-text`; ключ + параметри, вкладені тексти). Помилки, які пише worker
  (`publication.error`, `social_account.last_error`), зберігаються як JSON цього об'єкта й перекладаються під час показу —
  мовою того, хто дивиться. Старі записи (готовий текст) показуються як є: невідомий ключ translator повертає без змін.
- Flash в адмінці — `AdminFlashTrait`: переклад + екранування (шаблон EasyAdmin виводить flash через `|raw`).
- Контент: англійські поля `*En` поруч з українськими (`titleEn`, `descriptionEn`, `nameEn`, `altTextEn`, …),
  fallback на українське — `SupportedLocale::pick()`. Свідомий компроміс для двох мов; для третьої — перейти на таблиці перекладів.
- Мова в контролерах — аргумент `SupportedLocale` (`LocaleValueResolver`); у read-сценаріях — явний параметр.
- SEO: `<html lang>`, `hreflang` (uk, en, x-default=uk) у `<head>` і в sitemap (`xhtml:link`), `og:locale` + `og:locale:alternate`.
- API: `?locale=uk|en`, заголовок `Content-Language`, `url` веде на сторінку тією ж мовою; тією ж мовою —
  помилки валідації та Problem Details (`LocaleFromPathListener` встановлює мову запиту з `?locale`).
- Адмінка: uk (за замовчуванням) або en — перемикач EasyAdmin у меню користувача (`?_locale=`), вибір зберігається
  в сесії (`AdminLocaleListener`). Англійські поля контенту — у вкладці/блоці «English».

## Структуровані дані (JSON-LD)

Один `@graph` на сторінку (`Presentation\Twig\SeoExtension`), сутності пов'язані через `@id`:

| Сторінка | Вузли |
|---|---|
| Головна | `WebSite` (publisher → Person), `Person` (sameAs = соцмережі) |
| Портфоліо / категорія / тег | `CollectionPage` + `ItemList` робіт, `BreadcrumbList` |
| Робота | `VisualArtwork` (`ImageObject` для кожного фото, creator → Person), `BreadcrumbList`, `Person` |
| Про мене / Контакти | `ProfilePage` / `ContactPage`, `Person`, `BreadcrumbList` |

## Сторінки помилок

- 404 (`error404.html.twig`): у layout сайту, мовою з префікса URL, з категоріями й останніми роботами
  (дані через `ErrorPageExtension` з try/catch).
- Інші (`error.html.twig`, 500/503/403): без layout і без звернень до БД, вбудовані стилі, мовою з URL.
- Під `/api/` — Problem Details JSON (див. нижче).

## Public API `/api/v1`

Контракт — [`project/openapi/v1.yaml`](../project/openapi/v1.yaml) (OpenAPI 3.1, також віддається на `GET /api/v1/openapi.yaml`).
Функціональні тести валідують **кожну** відповідь за цією схемою (`additionalProperties: false`), тож
перейменування поля без оновлення контракту ламає CI.

| Endpoint | Що повертає |
|---|---|
| `GET /projects?page&perPage&category&tag` | Сторінка робіт + `meta` (пагінація, активні фільтри) + `links` |
| `GET /featured-projects?limit` | Рекомендовані роботи |
| `GET /projects/{slug}` | Робота з галереєю, тегами та готовими SEO-метаданими |
| `GET /categories`, `GET /tags` | Таксономія з кількістю публічних робіт |
| `GET /site` | Художниця, тексти, контакти, соцмережі |

Шари: контролер → `PublicCatalog` (ті самі view-DTO, що й Twig) → `ResourceMapper` → Resource-класи
(`Presentation\Http\Api\V1\Resource`) — публічний контракт, незалежний від внутрішніх DTO.
Вхідні параметри — Request-DTO з Symfony Validator (`#[MapQueryString]`).

Помилки — RFC 9457 Problem Details (`application/problem+json`, `ProblemDetailsSubscriber`):
404/405/422 (з `violations`), 5xx без внутрішніх деталей. API stateless, без сесії; успішні
відповіді кешуються як HTML-сторінки. Авторизацію для Admin API/SPA визначимо окремо (ТЗ 3.4).

## Соцмережі та публікації

Публікація — окремі Composer-пакети в `project/packages/` (path repositories, кожен зі своїми тестами):

| Пакет | Що робить |
|---|---|
| `artman/translatable-text` | `TranslatableText` — ключ перекладу + параметри, зберігається як JSON (спільний формат помилок застосунку й бандлів) |
| `artman/social-publishing-bundle` | Ядро: канали (чекбокси у формі), публікації, синхронізація, черга, повтори, захист від дублів, OAuth-акаунти, шифрування токенів |
| `artman/instagram-bundle` | Інтеграція Instagram: пост / carousel, OAuth професійного акаунта |
| `artman/pinterest-bundle` | Інтеграція Pinterest: Pin на кожне обране фото, редагування Pins, дошки |
| `artman/bulk-import-bundle` | Масовий імпорт фото в чернетки через JSON-RPC і чергу (див. «Масовий імпорт») |

Інтеграція — сервіс із `SocialIntegrationInterface` (тег `social_publishing.integration`). Ядро саме додає її
чекбокс і поля у форму роботи, картку на сторінку «Акаунти», чергу `social_<ключ>` і пункт у фільтрі публікацій.
Нова платформа: `composer require`, рядок у `config/bundles.php`, транспорт у `messenger.yaml`, worker у `devops/compose.yaml`.

```
Форма роботи, вкладка «Соцмережі» (SocialChannelsType: чекбокс + поля кожної інтеграції + дата)
   │ валідація = PublicationSynchronizer::validate (правила платформи, акаунт, видимість роботи)
   ▼
ProjectService::save / publish / reorderImages, ProjectImageService::delete, ProjectImageUploader
   └─► подія PublishableSubjectSaved ─► PublicationSynchronizer::sync
          SocialChannel (галочка + поля) ─► SocialIntegrationInterface::drafts() ─► PublicationDraft[варіант]
          зіставлення з Publication за варіантом:
            нова                         → Publication (PENDING → черга | SCHEDULED)
            ще не виконана               → новий контент піде з першою спробою
            FAILED                       → новий контент + повтор
            PUBLISHED, платформа редагує → PENDING (оновлення поста: Pinterest PATCH /pins/{id})
            PUBLISHED, не редагує        → «застаріла» (Instagram)
            без чернетки / канал вимкнено → CANCELLED, якщо ще не виконана (опубліковане не видаляється)

scheduler: DispatchDuePublications (щохв.) ── SCHEDULED → PENDING + повідомлення (SKIP LOCKED, одна транзакція)
                                                                                     ▼
social-<платформа>-worker: PublishPublication ─► PublicationRunner
      claimForProcessing: UPDATE … SET status='PROCESSING' WHERE id=? AND status='PENDING' (атомарно)
      SocialAccountService::credentials (розшифрувати, за потреби оновити токен)
      integration->publish(request, credentials, PublishContext) | ->update(externalId, …)
      ├─ успіх (є зовнішній ID)        → PUBLISHED (+ відбиток опублікованої версії)
      ├─ тимчасова помилка, retry < 3  → PENDING + PublishPublication з DelayStamp 1 / 4 / 16 хв
      └─ постійна / невідомий результат / ліміт вичерпано → FAILED (error) → ручний «Повторити»
```

| Що | Де |
|---|---|
| `SocialChannel` | Налаштування роботи на платформі: увімкнено + поля інтеграції. Порожні текстові поля = тексти роботи, тож зміна роботи доходить до соцмереж без повторного заповнення форми. |
| `Publication` | (робота, платформа, варіант): payload для API, фото, `contentHash` / `publishedContentHash`, контрольні точки, статус, результат. Статус — лише доменними методами. |
| `Revision` | Результат застосування нової версії: Unchanged / Updated / Requeued / Outdated. |
| `SocialIntegrationInterface` / `UpdatableIntegrationInterface` | Контракт бандла інтеграції. Інтеграція лише перетворює контент на виклики API. |
| `SubjectProviderInterface` | Реалізує застосунок (`App\Application\Social\ProjectSocialSubjects`): видимість, тексти, фото, посилання. `Project` реалізує `PublishableSubjectInterface` (Doctrine `resolve_target_entities`). |
| `ApiClient` + `ApiErrorParserInterface` | Класифікація помилок HTTP (тимчасова / постійна / авторизація / невідомий результат) і маскування токенів. Meta і Pinterest — власні парсери. |

Захист від дублів (у ядрі, спільний для всіх інтеграцій):

- **Повторне створення** — частковий унікальний індекс `(subject_id, platform, variant) WHERE status <> 'CANCELLED'`.
- **Повторна доставка повідомлення** — атомарний claim лише з PENDING; другий worker отримує 0 рядків.
- **Збій посередині** — PROCESSING ставиться до виклику API; невідомий результат (немає відповіді на створення,
  5xx) і PROCESSING довше 15 хв (`RecoverStuckPublications`) — FAILED без автоповтору.
- **Багатокрокові API** — `PublishContext` одразу зберігає проміжні ID: Instagram не створює контейнер повторно,
  а контейнер у статусі PUBLISHED забороняє повторну публікацію.

Ізоляція платформ: окремі публікації, черги (`social_instagram`, `social_pinterest`) і worker'и.
Retry transport'а Messenger спрацьовує лише на інфраструктурні збої; помилки API обробляє `PublicationRunner`.

Тести ніколи не звертаються до реальних API: HTTP-клієнт інтеграцій (`social_publishing.http_client`) у
test-оточенні — `MockHttpClient`, який кидає виняток на будь-який незапланований запит (`FakeHttpApi`).
Пакети тестуються й автономно (`make test-packages`): unit-тести + kernel-тест на `IntegrationTestKernel`
(мінімальний застосунок без БД).

Налаштування платформ, OAuth, ліміти — [operations.md](operations.md).

## Масовий імпорт

Бандл `artman/bulk-import-bundle` (шлюз, журнал, черга, воркер, безпечні шляхи, дата, дублікати); застосунок
реалізує один порт — `ImportTargetInterface` (`App\Application\Import\ProjectImportTarget`), адмінка — в застосунку.

```
скрипт ── POST /api/rpc (JSON-RPC 2.0, Bearer) ─► Rpc\JsonRpcController ─► WorkImportService
              works.import / works.importStatus       перевірка параметрів і шляхів (ImportDirectory: лише всередині теки)
                                                       WorkImport (QUEUED) + ImportWork ─► черга `import` (одна транзакція)
import-worker ─► ImportWorkHandler
      claim (UPDATE … WHERE status='QUEUED') → PROCESSING
      SHA-256 фото → ImportTargetInterface::findByPhotoHashes → пропустити / DUPLICATE
      WorkDateDetector: запит → EXIF → назва файлу/теки → без дати
      ImportTargetInterface::createDraft ─► ProjectImportTarget: Project (DRAFT), теги, work_date,
            ProjectImageUploader (копія в сховище, sha256) ─► ProcessProjectImage (messenger-worker); помилка → нічого не лишається
      FAILED з причиною (повтор — той самий externalId)
```

| Що | Де |
|---|---|
| `WorkImport` (бандл) | журнал запитів: фото, опис, теги, дата, статус, чернетка (`draft_id`), пропущені фото, помилка |
| `Project::workDate` (+ precision, source) | дата створення роботи; «Чернетки за роками» (`admin_project_drafts`) |
| `ProjectImage::sha256` | хеш оригіналу: те саме фото не імпортується двічі |

## Обробка фото

```
upload ─► ProjectImageUploader ── перевірка (finfo MIME, розмір, роздільна здатність)
          │                       оригінал → originals/xx/<random>.<ext>
          └─► ProcessProjectImage (Messenger, async) ─► worker
                 ImagickImageProcessor: EXIF orientation, CMYK→sRGB, видалення метаданих
                 optimized/xx/<random>.jpg   ≤ 2048 px, JPEG q85 (сумісно з Instagram)
                 thumbnails/xx/<random>.webp ≤ 800 px,  WebP q80
                 optimized/xx/<random>-1280.webp, -2048.webp — WebP q80 для srcset
```

- Ім'я файлу — випадкові 128 біт, не пов'язані з id фото (URL неможливо вгадати).
- Обробник ідемпотентний: повторна доставка обробленого або видаленого фото нічого не робить.
- Файли видаляються лише після успішного видалення запису з БД.
- Обмеження: 25 МБ на файл (`app.media.max_upload_bytes`), ≤ 80 Мпікс.

## Сервіси Docker

| Сервіс | Призначення |
|---|---|
| `web` | Caddy: HTTPS, статичні файли, `/media/optimized/*` і `/media/thumbnails/*` з volume (лише читання; `originals/` не публікуються) |
| `php` | PHP-FPM 8.5 + Symfony |
| `messenger-worker` | `messenger:consume async` — обробка фото |
| `social-instagram-worker`, `social-pinterest-worker` | `messenger:consume social_<платформа>` — публікації, worker на платформу |
| `import-worker` | `messenger:consume import` — масовий імпорт фото в чернетки |
| `scheduler` | `messenger:consume scheduler_default` — розклад (`App\Infrastructure\Scheduler\MainSchedule`): публікації, час яких настав (щохв.), «зависли» (кожні 5 хв), оновлення OAuth-токенів (щодня 03:30) |
| `database` | PostgreSQL 17 |
| `backup` (лише prod) | `pg_dump` + фото → restic (поза сервером), retention, щотижнева перевірка відновлення — [operations.md](operations.md) |

Черги — Doctrine transport на PostgreSQL (`SELECT … FOR UPDATE SKIP LOCKED`; Redis/RabbitMQ не потрібні на
поточному масштабі, а повідомлення фіксуються в одній транзакції з даними). Перехід — зміна DSN.
Retry: 3 спроби, exponential backoff 1 → 4 → 16 хв, далі — транспорт `failed`.

## Локальне сховище фотографій

- Корінь: `MEDIA_STORAGE_DIR` (у prod — `/var/storage/media` на named volume `media`).
- Підкаталоги: `originals/`, `optimized/`, `thumbnails/`.
- У БД зберігаються лише відносні шляхи від кореня сховища.
- Сховище знаходиться поза `public/`, тому PHP-файли з нього не виконуються.
- Похідні зображення віддає Caddy без перевірки видимості роботи. Захист фото приватних
  робіт — неможливість вгадати URL (128 біт випадковості) і те, що ці URL ніде не
  публікуються. Якщо знадобиться жорсткий контроль доступу — віддавати фото приватних
  робіт через PHP (`X-Accel`-подібний підхід) замість прямого `file_server`.
