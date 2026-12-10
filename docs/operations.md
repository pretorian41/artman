# Експлуатація

Production-сервер: `/opt/artman` (compose-файли, `deploy.sh`, `rollback.sh`, `.env.prod`).
Нижче `dc` = `docker compose --env-file .env.prod -f compose.yaml -f compose.prod.yaml`.

## Підключення Instagram і Pinterest

Публікація працює лише через офіційні API, з професійними акаунтами.

### Instagram (Instagram API with Instagram Login)

1. Акаунт Instagram — **Business** або **Creator** (Facebook-сторінка не потрібна).
2. [developers.facebook.com](https://developers.facebook.com/apps) → створити застосунок (тип «Business») →
   продукт **Instagram** → *API setup with Instagram login*.
3. *Business login settings* → OAuth redirect URI: `https://<домен>/admin/social-account/instagram/callback`.
4. Дозволи: `instagram_business_basic`, `instagram_business_content_publish`.
   Поки застосунок у режимі Development, додайте акаунт художниці в *Roles → Instagram testers* і прийміть
   запрошення в Instagram (Settings → Apps and websites). App Review потрібен лише для чужих акаунтів.
5. Instagram App ID / App Secret → `INSTAGRAM_APP_ID` / `INSTAGRAM_APP_SECRET` у `.env.prod`, `./deploy.sh <tag>` або `dc up -d`.
6. Адмінка → Соцмережі → Акаунти → «Підключити».

Обмеження API: до 100 публікацій на добу; carousel — до 10 фото; співвідношення сторін 4:5…1.91:1
(перевіряється ще при створенні публікації); фото Instagram завантажує сам за публічним HTTPS URL —
тому сайт має бути доступний з інтернету.

Токен живе 60 днів; scheduler оновлює його щодня о 03:30, якщо до кінця лишилося < 7 днів.

### Pinterest (API v5)

1. Акаунт Pinterest — **Business**.
2. [developers.pinterest.com/apps](https://developers.pinterest.com/apps) → Connect app → redirect URI
   `https://<домен>/admin/social-account/pinterest/callback`; scopes `boards:read`, `pins:read`, `pins:write`, `user_accounts:read`.
3. Новий застосунок отримує **Trial access**: Pins можна створювати лише в sandbox —
   `PINTEREST_API_BASE=https://api-sandbox.pinterest.com/v5`. Після схвалення **Standard access** —
   `https://api.pinterest.com/v5`.
4. App ID / secret → `PINTEREST_APP_ID` / `PINTEREST_APP_SECRET`, далі «Підключити» в адмінці.

Access token — 30 днів, refresh token — 1 рік (оновлюється автоматично). Через рік — підключити заново.

### Токени

Зберігаються в БД зашифрованими (`SOCIAL_TOKEN_KEY`, libsodium). Зміна ключа = повторне підключення акаунтів.
Токени не потрапляють у логи й повідомлення про помилки.

## Публікації

Адмінка → Роботи → редагування → вкладка «Соцмережі»: галочка на кожну підключену платформу, її поля
(Instagram — фото, обкладинка, підпис, хештеги; Pinterest — дошка, фото, заголовок, опис) і дата
(київський час; порожньо — одразу). Публікації створюються після збереження роботи й виконуються у фоні.

- Порожні текстові поля беруть назву, опис і теги роботи — тоді зміни роботи самі доходять до соцмереж:
  **Pinterest** оновлює вже опубліковані Pins, **Instagram** не дозволяє редагувати пост — публікація
  позначається «На платформі стара версія».
- Зняти галочку — скасувати ще не виконані публікації; опубліковані пости лишаються на платформі.
- Публікація чернетки чи приватної роботи не створюється; після «Опублікувати» робота піде в соцмережі сама.

| Статус | Що означає | Що робити |
|---|---|---|
| Заплановано | чекає своєї дати | можна скасувати |
| У черзі | чекає на worker платформи (`social-instagram-worker`, `social-pinterest-worker`) | якщо довго — перевірити worker (`/health` → `queue_stalled`) |
| Публікується | worker викликає API | — |
| Опубліковано | платформа підтвердила; є посилання на пост | — |
| Помилка | текст помилки — у деталях | виправити причину → «Повторити» або зберегти роботу ще раз |

Тимчасові помилки (мережа, 5xx, rate limit) повторюються автоматично: через 1, 4 і 16 хв, далі — «Помилка».
Помилки, які повтор не виправить (недійсне фото, відкликаний токен, робота стала приватною), — одразу «Помилка».

Якщо результат невідомий (зв'язок обірвався саме на кроці публікації або worker зупинився посеред
неї), публікація отримує «Помилку» з текстом «Результат невідомий» і **не** повторюється автоматично,
щоб не створити дубль: перевірте акаунт і, якщо поста немає, натисніть «Повторити».

## SEO-тексти

- **Робота**: вкладки «SEO» і «English» у формі роботи.
- **Категорія**: опис показується над роботами на її сторінці; вкладка «SEO» — заголовок і опис для пошуку (uk/en).
- **Тег**: опис робить сторінку тегу індексованою (без опису вона `noindex` і не потрапляє в sitemap).
- Порожні SEO-поля — тексти генеруються з назви й опису; англійська версія не бере українські SEO-тексти.
- WebP-варіанти фото для старих робіт: `dc exec php php bin/console app:media:generate-variants` (deploy робить це сам).

## Масовий імпорт фото (JSON-RPC)

Реалізовано в бандлі `artman/bulk-import-bundle` (`project/packages/bulk-import-bundle`, README — англійською).

Колекція фото імпортується як **чернетки**: нічого не публікується, поки ви не перевірите роботу й не натиснете
«Опублікувати». Перегляд — Адмінка → Контент → **Чернетки за роками**, журнал — **Імпорт фото**.

### Налаштування на сервері

1. Тека з колекцією на хості (напр., прилінкована на Proxmox) — у `.env.prod`: `IMPORT_HOST_DIR=/srv/photo-archive`.
   Монтується лише для читання в `php` і `import-worker` як `/var/import`; файли тільки копіюються в сховище сайту.
2. Токен: `IMPORT_RPC_TOKEN=$(openssl rand -hex 32)` у `.env.prod`. Порожній токен — шлюз закритий (401).
3. `dc up -d` — запуститься `import-worker` (окрема черга `import`: великий імпорт не гальмує мініатюри з адмінки).

### Запит

`POST https://<домен>/api/rpc`, `Authorization: Bearer <IMPORT_RPC_TOKEN>`, тіло — JSON-RPC 2.0.
Один запит = одна робота: кілька фото зі спільним описом і тегами (перше фото — обкладинка).

```json
{"jsonrpc": "2.0", "id": 1, "method": "works.import", "params": {
  "photos": ["2019/sunset/cover.jpg", "2019/sunset/detail.jpg"],
  "description": "Захід сонця над морем\nОлія, полотно",
  "tags": ["олія", "пейзаж"],
  "title": "Захід сонця",
  "date": "2019-06",
  "externalId": "archive-0001"
}}
```

| Параметр | Обов'язковий | Що це |
|---|---|---|
| `photos` | так | 1–20 шляхів **відносно теки колекції** |
| `description` | ні | опис роботи (до 5000 символів) |
| `tags` | ні | до 30 тегів; нові створюються автоматично |
| `title` | ні | назва; без неї — перший рядок опису або назва файлу обкладинки |
| `date` | ні | `РРРР`, `РРРР-ММ` або `РРРР-ММ-ДД` |
| `externalId` | ні, але рекомендовано | ваш ID: повторна відправка повертає той самий імпорт, а невдалий — повторює |

Відповідь (і `works.importStatus` з `{"jobId": …}` або `{"externalId": …}`):
`status` = `queued` → `processing` → `done` (є `draftId`, `draftUrl` — посилання на чернетку в адмінці) | `duplicate` | `failed` (`error` — причина).

- Пакети: масив запитів в одному HTTP-виклику, до 500. Запит без `id` (notification) виконується без відповіді.
- Дублікати: фото, яке вже є в портфоліо (той самий файл, SHA-256), пропускається (`skippedPhotos`);
  якщо пропущено всі — `duplicate` з посиланням на наявну роботу.
- Помилка будь-якого фото (не знайдено, не JPEG/PNG/WebP, понад 25 МБ) — `failed`, чернетка не створюється.
  Виправте файл і надішліть запит ще раз з тим самим `externalId`.
- Мова повідомлень про помилки — `?locale=en|uk`.

### Дата роботи (групування за роками)

1. `date` із запиту; 2. EXIF «дата зйомки» (найраніша серед фото); 3. дата в назві файлу (`2019-06-12_…`, `IMG_20190612_…`)
або рік/дата в назві теки (`…/2019/…`, `2019-06/…`). Рік у назві файлу ігнорується (`DSC_2045.jpg` — лічильник камери).
Дати до 1950 року й у майбутньому відкидаються. Нерозпізнані — група «Без дати». Джерело дати видно в адмінці;
змінена вручну дата стає точною.

### Приклад скрипта

```bash
curl -s https://<домен>/api/rpc -H "Authorization: Bearer $IMPORT_RPC_TOKEN" -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"works.import","params":{"photos":["2019/a.jpg"],"externalId":"2019/a.jpg"}}'
```

## Моніторинг і логи

`GET /health`:

```json
{"status": "ok|degraded|fail", "checks": {"database": true, "storage": true}, "warnings": []}
```

- `fail` (HTTP 503) — недоступна БД або сховище; deploy у цьому стані автоматично відкочується.
- `degraded` (HTTP 200) — сайт працює, але: `queue_stalled` (повідомлення чекають > 15 хв — worker не працює),
  `scheduler_stalled` (заплановані публікації прострочені > 10 хв), `failed_messages` (є повідомлення в транспорті `failed`).

Рекомендовано: зовнішній uptime-монітор (UptimeRobot, Better Stack тощо) на `https://<домен>/health`
з перевіркою ключового слова `"status":"ok"` — так сповіщення прийде і при `degraded`.
Для backup — heartbeat `BACKUP_HEARTBEAT_URL` (напр., healthchecks.io: період 1 день, grace 2 год).

Логи — JSON у stdout/stderr контейнерів (ротація: 5 × 20 МБ на контейнер):

```bash
dc logs -f --tail=200 messenger-worker     # обробка фото
dc logs -f --tail=200 social-instagram-worker social-pinterest-worker   # публікації
dc logs -f --tail=200 import-worker        # масовий імпорт фото
dc logs --since 24h php | grep '"level_name":"ERROR"'
dc exec php php bin/console messenger:failed:show      # повідомлення, що впали після всіх retry
dc exec php php bin/console messenger:failed:retry
```

## Backup

Контейнер `backup` (образ `…/backup`, `devops/docker/backup`) за розкладом (Europe/Kyiv):

| Коли | Що |
|---|---|
| щодня 02:30 | `pg_dump` (перевірка `pg_restore --list`) + тека фото → restic; retention 7 днів / 4 тижні / 12 місяців; `restic check` 2 % даних |
| неділя 05:00 | перевірка відновлення: останній дамп → тимчасова БД `restore_check_*`, звірка кількості записів з робочою, відновлення фото зі snapshot; тимчасова БД видаляється |

Репозиторій restic (`RESTIC_REPOSITORY`) — **поза сервером**: S3-сумісне сховище (Backblaze B2, Hetzner
Object Storage…) або SFTP (Hetzner Storage Box; ключ і `known_hosts` — у `/opt/artman/backup-ssh/`).
Це лише сховище резервних копій; фото сайту, як і раніше, зберігаються локально. Дані шифруються
паролем `RESTIC_PASSWORD` — **збережіть його поза сервером**, без нього відновлення неможливе.

```bash
dc exec backup backup             # backup зараз
dc exec backup verify-restore     # перевірка відновлення зараз
dc exec backup restore list       # список snapshots
dc logs --since 48h backup        # результати
```

## Відновлення

### БД

```bash
dc stop php messenger-worker social-instagram-worker social-pinterest-worker scheduler web   # ніхто не пише в БД
dc exec backup restore list
dc exec backup restore db latest                    # або ID snapshot; один транзакційний pg_restore --clean
dc up -d                                            # міграції не потрібні, якщо версія коду та сама
```

Якщо після відновлення старої БД розгортається новіший код — `dc run --rm php php bin/console doctrine:migrations:migrate -n`.

### Фото

Том `media` у контейнері backup змонтовано лише для читання; для відновлення — окремий запуск з томом на запис:

```bash
dc run --rm --no-deps -v artman_media:/var/storage/media-rw backup restore media latest
```

Похідні версії (optimized/thumbnails) можна також перегенерувати з оригіналів, якщо їх немає:
фото без них обробить `messenger-worker` після повторного завантаження.

### Новий сервер (повне відновлення)

1. Установити Docker, створити `/opt/artman`, скопіювати `.env.prod` (з менеджера паролів) і `backup-ssh/`.
2. Запустити deploy з GitHub Actions (або `./deploy.sh <tag>` після копіювання compose-файлів) — створить порожню БД.
3. `dc stop php messenger-worker social-instagram-worker social-pinterest-worker scheduler web` → `dc exec backup restore db latest` → відновити фото (див. вище) → `dc up -d`.
4. Перевірити `/health`, сайт, адмінку; при зміні домену — оновити redirect URI в кабінетах Instagram/Pinterest.

### Перевірка відновлення на тестовому середовищі

Щотижнева автоматична перевірка (вище) не замінює повного навчального відновлення. Раз на квартал:
підняти копію на окремій VM за кроками «Новий сервер» з іншим `SERVER_NAME` і **іншим** `SOCIAL_TOKEN_KEY`, а одразу
після відновлення БД і до `dc up -d` виконати `dc run --rm --no-deps php php bin/console dbal:run-sql "DELETE FROM social_account"` —
інакше тестова копія опублікує заплановані пости від імені справжніх акаунтів. Перевірити сайт і адмінку,
записати дату й тривалість відновлення.
