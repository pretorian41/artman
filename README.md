# Artman — сайт-портфоліо художниці

Сайт-портфоліо художниці з автоматичною публікацією в Instagram та Pinterest.
Symfony 8.1 · PHP 8.5 · PostgreSQL 17 · Caddy · Docker.

Архітектура: [docs/architecture.md](docs/architecture.md) · Експлуатація (соцмережі, backup, відновлення, моніторинг): [docs/operations.md](docs/operations.md).
Розгортання на домашньому Proxmox за Cloudflare і MikroTik: [docs/deploy-proxmox.md](docs/deploy-proxmox.md).

## Структура репозиторію

```
project/            Symfony-застосунок: src, config, migrations, templates, assets, tests, composer.*
  packages/         власні Composer-пакети (path repositories): бандли соцмереж і масового імпорту, translatable-text
devops/
  docker/           Dockerfile (контекст — корінь репо), php/ (ini, fpm, entrypoint), caddy/, backup/ (restic)
  deploy/           deploy.sh, rollback.sh, .env.prod.example
  homelab/          Proxmox VM, Cloudflare (зона, DDNS), MikroTik (port forwarding), self-hosted runner
  compose*.yaml     dev (base + override) і prod (base + prod)
docs/               документація
.github/workflows/  CI/CD
Makefile            точка входу для локальної розробки
```

Усередині контейнерів `project/` змонтовано в `/app`, тож усі шляхи в коді й конфігах — відносно `project/`.

## Локальна розробка

Потрібні лише Docker і Docker Compose (PHP на хості не потрібен).

```bash
make build        # зібрати dev-образ
make up           # запустити все → http://localhost:8080
make install      # composer install (перший запуск)
make migrate      # міграції БД
make test-db      # підготувати тестову БД (один раз)
make qa           # PHP-CS-Fixer + PHPStan + PHPUnit (застосунок + пакети)
make test-packages # тести кожного пакета окремо, з власними залежностями
make help         # усі команди
```

Службовий endpoint: `GET /health` → `ok | degraded | fail` (БД, сховище, черга, scheduler).

Соцмережі в dev: задайте `INSTAGRAM_*` / `PINTEREST_*` у `project/.env.local`. Instagram і Pinterest
завантажують фото за публічним HTTPS URL (`DEFAULT_URI`), тож справжня публікація з `localhost` не спрацює —
потрібен публічний тунель або staging.

## Адмінка

`/admin` (EasyAdmin). Створити адміністратора або змінити пароль:

```bash
make admin EMAIL=you@example.com          # пароль буде запитано приховано
```

У production (один раз після першого deploy, на сервері в `/opt/artman`):

```bash
docker compose --env-file .env.prod -f compose.yaml -f compose.prod.yaml \
  run --rm php php bin/console app:admin:create you@example.com
```

Фото завантажуються на сторінці «Галерея» роботи. Мініатюри генерує `messenger-worker`,
тож без запущеного worker фото залишаться в статусі «Обробляється».

## Тести

- `tests/Unit` — без контейнера й БД.
- `tests/Integration` — `App\Tests\Support\IntegrationTestCase` (реальний контейнер і PostgreSQL).
- `tests/Functional` — HTTP через `WebTestCase`.

Кожен тест виконується в транзакції DAMA з відкатом, тому БД між тестами не очищується
й не перерозгортається. Фікстури — Alice YAML у `tests/DataFixtures`, завантажуються
в самому тесті лише ті, що потрібні:

```php
use App\Tests\Support\FixturesTrait;

$objects = self::loadOrm(['Project/published.yaml']);
$project = $objects['project_1'];
```

Не хардкодьте числові id: послідовності PostgreSQL при відкаті не повертаються.

## Розгортання (production)

Пуш у `main` → GitHub Actions: перевірки (+ shellcheck скриптів) → збірка образів `php`, `caddy`, `backup` →
push у GHCR `ghcr.io/pretorian41/artman/*` (теги `<git-sha>` і `latest`) → deploy на сервер.
Pull request лише проходять перевірки: збірка й deploy запускаються тільки на push у `main`.

```
Інтернет → Cloudflare (proxy, HTTPS) → роутер :443 (лише з адрес Cloudflare) → VM :443
           Caddy (Let's Encrypt через DNS-01) → php-fpm, workers, scheduler, PostgreSQL, backup (Docker Compose)
```

Два режими deploy (змінна репозиторію `DEPLOY_MODE`):

| Режим | Коли | Як |
|---|---|---|
| `self-hosted` (основний) | сервер за NAT, напр. домашній Proxmox | self-hosted runner на VM забирає задачу і локально виконує `deploy.sh`; вхідний SSH не потрібен |
| SSH (за замовчуванням) | VPS з публічним SSH | GitHub-hosted runner заходить по SSH і виконує `deploy.sh` |

### Домашній сервер: Proxmox + Cloudflare + MikroTik

Покроково — [docs/deploy-proxmox.md](docs/deploy-proxmox.md); скрипти — `devops/homelab/`.

```bash
cp devops/homelab/homelab.env.example devops/homelab/homelab.env    # домен, IP VM, публічний IP
cp devops/deploy/.env.prod.example ~/artman.env.prod                # секрети (див. нижче)

# 1–2. хост Proxmox і VM (Debian 13, cloud-init)
scp ~/.ssh/id_ed25519.pub root@<pve>:/root/.ssh/artman.pub
scp -r devops/homelab root@<pve>:/root/artman-homelab
ssh root@<pve> /root/artman-homelab/proxmox/prepare-host.sh
ssh root@<pve> /root/artman-homelab/proxmox/create-vm.sh

# 3–4. Docker і конфіг застосунку у VM
devops/homelab/vm/push-to-vm.sh ~/artman.env.prod

# 5–6. Cloudflare (DNS, SSL Full strict) і MikroTik (port forward 443 лише з Cloudflare)
CF_SETUP_TOKEN=... devops/homelab/cloudflare/setup-zone.sh
devops/homelab/mikrotik/render-rsc.sh admin@<router>

# 7. self-hosted runner на VM, далі — автодеплой з кожного push у main
scp devops/homelab/github/install-runner.sh deploy@<vm>:
ssh -t deploy@<vm> ./install-runner.sh pretorian41/artman

# 8. перевірка
devops/homelab/verify.sh
```

### Секрети (`.env.prod`)

Шаблон — `devops/deploy/.env.prod.example`. Файл живе лише на сервері (`/opt/artman/.env.prod`, `chmod 600`)
і ніколи не потрапляє в репозиторій.

- Згенерувати: `APP_SECRET` (`openssl rand -hex 32`), `POSTGRES_PASSWORD`, `SOCIAL_TOKEN_KEY`, `RESTIC_PASSWORD`
  (`openssl rand -base64 32`). Копію `RESTIC_PASSWORD` зберегти поза сервером — без нього backup не відновити.
- `SERVER_NAME` — основний домен; `SERVER_ALIASES` — додаткові через пробіл (301 на основний), напр.
  `SERVER_ALIASES=www.surelo.art surelo.pp.ua www.surelo.pp.ua`.
- `CLOUDFLARE_API_TOKEN` — токен «Edit zone DNS» для всіх зон сайту (Caddy отримує й оновлює сертифікати).
- `RESTIC_REPOSITORY` — сховище backup **поза** сервером (S3/B2, Storage Box).
- `INSTAGRAM_*`, `PINTEREST_*` — необов'язкові; без них сайт працює, публікація в соцмережі вимкнена
  (підключення — [docs/operations.md](docs/operations.md)).

### Налаштування GitHub

- **Variables**: `DEPLOY_ENABLED=true`; `DEPLOY_MODE=self-hosted` для домашнього сервера; опційно `DEPLOY_PATH`
  (за замовчуванням `/opt/artman`).
- **Secrets** (лише для режиму SSH): `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS` (`ssh-keyscan <host>`),
  `DEPLOY_HOST`, `DEPLOY_USER`.
- **Environments → `production`**: Deployment branches — лише `main` (можна ввімкнути ручне підтвердження).
- **Actions → General → Fork pull request workflows**: «Require approval for all external contributors» —
  обов'язково для публічного репозиторію з self-hosted runner, інакше код чужого PR може виконатися на сервері.
- **Packages → artman → Package settings**: видимість Public — тоді сервер завантажує образи без `docker login`.

### Перший запуск на сервері

```bash
ssh deploy@<vm>
cd /opt/artman && ./deploy.sh <git-sha>
docker compose --env-file .env.prod -f compose.yaml -f compose.prod.yaml \
  run --rm php php bin/console app:admin:create you@example.com
```

Поки Caddy отримує сертифікат (~30–60 с), Cloudflare віддає 526 — це очікувано.

### Що робить `deploy.sh`

pull образів (`php`, `caddy`, `backup`) → міграції (`--all-or-nothing`) → перезапуск контейнерів
(workers коректно завершуються по SIGTERM) → health check `https://<домен>/health`.
Якщо health check не пройшов — автоматичне повернення на попередній тег.

Ручний rollback на сервері: `./rollback.sh` або `./rollback.sh <git-sha>`.
Міграції БД при rollback не відкочуються. Backup, відновлення і моніторинг — [docs/operations.md](docs/operations.md).

## Ліцензія

Код — [MIT](LICENSE) © 2026 pretorian41.
Роботи художниці, фотографії та тексти, опубліковані на сайті, не є частиною коду, під ліцензію MIT
не підпадають і захищені авторським правом їхніх авторів.
