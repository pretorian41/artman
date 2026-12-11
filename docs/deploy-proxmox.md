# Розгортання на Proxmox (домашній сервер) + Cloudflare + MikroTik

Скрипти: [`devops/homelab/`](../devops/homelab). Звіт з етапами: [`deploy-proxmox-report.xml`](deploy-proxmox-report.xml).

## Схема

```
Відвідувач ──HTTPS──► Cloudflare (edge-сертифікат Universal SSL, безкоштовний, оновлює Cloudflare)
                          │  Full (strict): перевіряє сертифікат origin
                          ▼
                   Публічний IP дому :443/tcp
                          │  MikroTik dst-nat — ЛИШЕ з адрес Cloudflare (address-list, оновлюється щотижня)
                          ▼
             VM artman (Proxmox, 192.168.88.50) :443
                  Caddy (Let's Encrypt через DNS-01 — автооновлення, порт 80 не потрібен)
                  └─ php-fpm, workers, scheduler, PostgreSQL, backup (Docker Compose, як і раніше)
```

Чому так:

- **Два сертифікати, обидва безкоштовні й оновлюються самі.** Edge — Cloudflare Universal SSL.
  Origin — Let's Encrypt, який Caddy отримує через DNS-01 (запис `_acme-challenge` у Cloudflare API) і
  оновлює за ~30 днів до закінчення. DNS-01 не потребує вхідного порту 80 і працює за проксі Cloudflare.
  (Альтернатива — Cloudflare Origin CA на 15 років — не оновлюється і не довіряється браузерами напряму.)
- **Порт 443 відкритий лише для Cloudflare**: прямі сканування домашнього IP не бачать сайт, а
  `X-Forwarded-For`/`CF-Connecting-IP` неможливо підробити, бо до origin доходить тільки Cloudflare.
- **Порти 80, 22, 8006 (Proxmox UI) не прокидаються.**
- **Hairpin NAT не потрібен**: домен резолвиться в адреси Cloudflare, тож і з LAN запити йдуть через Cloudflare.
- **VM, а не LXC**: Docker у VM ізольований від ядра хоста й не потребує nesting/привілеїв;
  колекцію фото з хоста прокидаємо через virtiofs.

## Ресурси (хост: 8 ГБ RAM, i5-6200U 2C/4T)

| Що | Скільки |
|---|---|
| Proxmox VE (хост) | ~1–1,5 ГБ; ZFS ARC обмежено до 1 ГБ (якщо ZFS) |
| VM `artman` | 3 vCPU (`cpu=host`), 4 ГБ RAM (balloon до 2 ГБ), диск 40 ГБ (discard, ssd), swap-файл 2 ГБ |
| Усередині VM (оцінка під навантаженням) | PostgreSQL ~0,3 ГБ, php-fpm до ~1 ГБ (20 дітей), 6 воркерів ~0,5 ГБ, Caddy ~50 МБ → ~2 ГБ пік |
| Залишок хоста | ~2,5 ГБ під інші VM/LXC або кеш |

## Передумови

1. Домен додано в Cloudflare (план Free), NS у реєстратора змінено на NS Cloudflare, зона `active`.
2. **Статичний білий IP** від провайдера (підтверджено): CGNAT немає, port forwarding працює.
   Вкажіть його в `PUBLIC_IP` (`homelab.env`); `CF_DDNS=no` — A-запис ставиться один раз на етапі 5.
   Якщо колись IP стане динамічним — `CF_DDNS=yes` і повторний `vm/push-to-vm.sh`: увімкнеться таймер DDNS.
   (Без білого IP port forwarding неможливий — тоді лише Cloudflare Tunnel.)
3. Proxmox VE ≥ 8.1 (для virtiofs-шару колекції фото — ≥ 8.4), RouterOS 7.x.
4. Образи в GHCR зібрані CI (пуш у `main`) — вони вже містять Caddy з модулями Cloudflare.
5. Два API-токени Cloudflare (My Profile → API Tokens):
   - **setup** (тимчасовий): Zone:Zone:Read, Zone:DNS:Edit, Zone:Zone Settings:Edit — для етапу 5, потім видалити;
   - **server** (шаблон «Edit zone DNS», Zone Resources — **усі зони сайту**, напр. `surelo.art` і `surelo.pp.ua`) → `CLOUDFLARE_API_TOKEN` у `.env.prod`
     (Caddy DNS-01; DDNS — лише при `CF_DDNS=yes`).

## Етапи

Підготовка на робочій машині (корінь репозиторію):

```bash
cp devops/homelab/homelab.env.example devops/homelab/homelab.env      # заповнити: DOMAIN, VM_IP, …
cp devops/deploy/.env.prod.example ~/artman.env.prod                 # заповнити секрети + CLOUDFLARE_API_TOKEN
```

`VM_IP` — статична адреса **поза DHCP-пулом** MikroTik (`/ip pool print`).

### Кілька доменів

Основний домен — `DOMAIN` (= `SERVER_NAME`), додаткові — `DOMAIN_ALIASES` (= `SERVER_ALIASES` у `.env.prod`),
через пробіл, без лапок, напр. `www.surelo.art surelo.pp.ua www.surelo.pp.ua`. Caddy отримує сертифікат для
кожного і віддає з додаткових **301 на основний** зі збереженням шляху (один канонічний адрес для SEO і соцмереж).
Усі зони мають бути в Cloudflare, а токен `CLOUDFLARE_API_TOKEN` — мати доступ до кожної. DDNS (`CF_DDNS=yes`)
оновлює лише `DOMAIN` у `CF_ZONE_NAME`; при статичному IP це не потрібно.

Перехід на новий основний домен (напр. з `surelo.pp.ua` на `surelo.art`):

1. Додати нову зону в Cloudflare, змінити NS у реєстратора; додати зону в обидва токени.
2. `homelab.env`: `DOMAIN=surelo.art`, `CF_ZONE_NAME=surelo.art`,
   `DOMAIN_ALIASES=www.surelo.art surelo.pp.ua www.surelo.pp.ua`; те саме в `.env.prod`
   (`SERVER_NAME`, `SERVER_ALIASES`).
3. `CF_SETUP_TOKEN=... cloudflare/setup-zone.sh`, потім `vm/push-to-vm.sh <.env.prod>` і `./deploy.sh <sha>`
   (або наступний push у `main`): Caddy отримає нові сертифікати, старий домен почне віддавати 301.
4. Instagram/Pinterest: додати новий redirect URI в кабінетах розробника (старий лишити до перепідключення).
   Google Search Console — «Зміна адреси».

### 1. Хост Proxmox — `proxmox/prepare-host.sh`

```bash
scp ~/.ssh/id_ed25519.pub root@pve:/root/.ssh/artman.pub     # ключ для VM (VM_SSH_PUBKEY)
scp -r devops/homelab root@pve:/root/artman-homelab
ssh root@pve /root/artman-homelab/proxmox/prepare-host.sh
```

Перевіряє VT-x і пам'ять, обмежує ZFS ARC до 1 ГБ, вмикає `snippets` на сховищі `local`.

### 2. VM — `proxmox/create-vm.sh`

```bash
ssh root@pve /root/artman-homelab/proxmox/create-vm.sh
```

Завантажує Debian 13 cloud image (перевірка SHA512), створює VM (q35, virtio-scsi-single, iothread,
qemu-guest-agent, автостарт), cloud-init: користувач `deploy` з SSH-ключем, статичний IP, оновлення.
Якщо задано `PHOTO_ARCHIVE_HOST_PATH` — створює directory mapping `photo-archive` і virtiofs-шар.

### 3–4. Система у VM і конфіг застосунку — `vm/push-to-vm.sh`

```bash
devops/homelab/vm/push-to-vm.sh ~/artman.env.prod
```

На VM (`vm/bootstrap.sh`, ідемпотентно): Docker Engine + Compose з офіційного репозиторію, swap 2 ГБ,
`vm.swappiness=10`, автоматичні security-оновлення (перезавантаження о 04:30 за потреби),
SSH лише за ключем, ліміт journald, `/opt/artman`, монтування колекції фото `ro`,
встановлений, але вимкнений таймер **DDNS** (`artman-cf-ddns.timer`; вмикається лише при `CF_DDNS=yes` для динамічного IP).
Потім завантажує `compose*.yaml`, `deploy.sh`, `rollback.sh`, `.env.prod` (600) і `/etc/artman/ddns.env`.

### 5. Cloudflare — `cloudflare/setup-zone.sh`

```bash
CF_SETUP_TOKEN=... devops/homelab/cloudflare/setup-zone.sh      # IP береться з PUBLIC_IP, можна з будь-якої мережі
```

A-записи `DOMAIN` і кожного з `DOMAIN_ALIASES` → `PUBLIC_IP` (proxied; зону кожного домену скрипт знаходить сам); для кожної зони — SSL **Full (strict)**, Always Use HTTPS, Automatic HTTPS Rewrites,
min TLS 1.2, TLS 1.3, HTTP/3. Вручну: **Bot Fight Mode — вимкнено** (інакше Instagram/Pinterest не завантажать фото).

### 6. MikroTik — `mikrotik/render-rsc.sh`

```bash
devops/homelab/mikrotik/render-rsc.sh admin@192.168.88.1      # згенерує і імпортує по SSH
# або без аргументу — лише файл devops/homelab/mikrotik/out/artman.rsc для імпорту через WinBox
```

Створює: address-list `cloudflare` (стартовий список + скрипт `artman-cf-ips`, що щотижня синхронізує його з
`https://www.cloudflare.com/ips-v4` і не застосовує підозріло короткий список), dst-nat
`WAN:443/tcp (src = cloudflare) → VM_IP:443`. Повторний імпорт безпечний (усе з позначкою `artman:`).

Перевірте: якщо інтернет через **PPPoE**, інтерфейс `pppoe-out1` має бути в списку `WAN`
(`/interface list member print`). Сервіс `www-ssl` роутера не повинен бути доступний з WAN (у стандартній
конфігурації input з WAN заблоковано).

### 7. Перший deploy і CI/CD

На VM (одноразово): вхід у GHCR (для приватних пакетів — PAT з `read:packages`) і deploy конкретного SHA:

```bash
ssh deploy@192.168.88.50
echo <PAT> | docker login ghcr.io -u <github-user> --password-stdin
cd /opt/artman && ./deploy.sh <git-sha>
docker compose --env-file .env.prod -f compose.yaml -f compose.prod.yaml \
  run --rm php php bin/console app:admin:create you@example.com
```

Перший запуск: Caddy отримує сертифікат (~30–60 с, `docker compose … logs -f web`); доти Cloudflare
віддає помилку 526 — це очікувано.

Автодеплой: VM за NAT, SSH не прокинуто, тому GitHub-hosted runner до неї не достукається.
Встановіть **self-hosted runner** (лише вихідні з'єднання до GitHub):

```bash
scp devops/homelab/github/install-runner.sh deploy@192.168.88.50:
ssh -t deploy@192.168.88.50 ./install-runner.sh <owner>/<repo>
```

і в GitHub Variables: `DEPLOY_ENABLED=true`, `DEPLOY_MODE=self-hosted`. Тоді замість SSH-джоба виконується
`deploy-self-hosted` (`.github/workflows/ci.yml`, лише на push у `main`). ⚠️ Публічний репозиторій: обов'язково увімкніть
«Require approval for all external contributors».

### 8. Перевірка — `verify.sh`

```bash
devops/homelab/verify.sh
```

Cloudflare-заголовки, редирект http→https, edge-сертифікат, `/health`, origin-сертифікат на VM
(видавець Let's Encrypt, днів до закінчення). Вручну з мобільного інтернету:
`curl -vk --connect-timeout 5 https://<публічний IP>/` має завершитися таймаутом.

## Обмеження Cloudflare Free, які стосуються сайту

- Тіло запиту ≤ **100 МБ** — більші фото в адмінці не завантажаться (зменшіть їх або додайте через масовий
  імпорт з колекції, який читає файли локально).
- Таймаут відповіді origin — **100 с** (довгі операції вже виконуються у воркерах асинхронно).
- `/media/*` (WebP, `immutable`) кешуються Cloudflare — менше навантаження на домашній канал.

## Обслуговування

| Що | Де |
|---|---|
| Оновлення origin-сертифіката | автоматично Caddy (`docker compose … logs web \| grep -i certificate`) |
| Оновлення edge-сертифіката | автоматично Cloudflare |
| Зміна публічного IP (статичний — не змінюється) | повторити `cloudflare/setup-zone.sh <новий IP>`; або `CF_DDNS=yes` + `vm/push-to-vm.sh` |
| Список мереж Cloudflare на MikroTik | `/system script run artman-cf-ips`, `/log print where message~"artman"` |
| Оновлення ОС VM | unattended-upgrades (security), решта — `apt upgrade` вручну |
| Backup застосунку | restic (див. [operations.md](operations.md)); додатково — vzdump VM у Proxmox на зовнішній диск/PBS |

## Колекція фото без virtiofs (Proxmox < 8.4)

Експортуйте каталог з хоста по NFS (лише для IP VM, `ro`) і змонтуйте у VM в `PHOTO_ARCHIVE_VM_PATH`
(`/etc/fstab`: `pve:/srv/photos /srv/photo-archive nfs ro,nofail,_netdev 0 0`).
