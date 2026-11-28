# DEPLOYMENT — Книга памяти: Символы Победы

Документ описывает **целевой** процесс развёртывания. На дату 2026-11-27 реальный деплой не выполнялся; локально проверены только синтаксис и два dry-run `deploy-beget.sh` (TEST-39), все остальные пункты ниже — команды, а не подтверждённые результаты.

## 1. Выбор окружения

| Окружение | Пригодность | Ограничения |
|---|---|---|
| Local | SQLite + `php artisan serve` + Vite build | Только разработка |
| Beget shared | Web + MySQL + собранные ассеты; database queue через cron | Требуется PHP **8.4.1+** (проект приведён к 8.4, Composer platform 8.4.1); Composer 2 ставится явно, постоянные workers/FFmpeg/root/Redis/S3/CDN/домен не гарантированы |
| VPS / Docker / Kubernetes | Полный пайплайн: queue worker, FFmpeg, при необходимости Redis/S3/CDN | Требует администрирования и стоимости |

**Рекомендация V1:** Beget shared для web-слоя, при приоритете видео — сразу VPS. Не переносить на shared хостинг предположение, что `ffmpeg` доступен.

## 2. Beget: обязательный preflight

- [ ] Уточнить версию PHP на аккаунте: нужна **8.4.1 или новее** (Symfony 8.1 требует >=8.4.1). Точный patch 8.4.x всё ещё стоит подтвердить.
- [ ] Проверить `composer --version`. Если Composer 1 — установить/вызвать Composer 2 явно.
- [ ] Проверить расширения: `pdo_mysql`, `dom`, `gd`, `zip`, `mbstring`, `fileinfo`, `bcmath` (по фактическим требованиям пакетов).
- [ ] Проверить доступ к MySQL/MariaDB и созданную БД/пользователя.
- [ ] Проверить cron и право запуска `php artisan schedule:run`.
- [ ] Проверить, доступен ли `ffmpeg` (`ffmpeg -version`) и какой `FFMPEG_PATH` использовать. Если нет — видео-задачи будут честно переходить в `failed`.
- [ ] Проверить наличие S3-совместимого хранилища/CDN/Redis/домена/HTTPS. Отсутствие не блокирует V1, но меняет `.env`.
- [ ] Уточнить текущий статус Beget после киберинцидента ноября 2026 и актуальные тарифы — данные считаем непроверенными.

## 3. Build (локально или CI)

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
npm ci --ignore-scripts
npm run build
```

Node/npm нужны только здесь. На production копируются готовые `public/build/*`; Node runtime не требуется.

Если версия PHP локально отличается от серверной, не «просто скопировать vendor»: либо запустить Composer 2 на сервере, либо зафиксировать platform-версию в конфигурации Composer **после согласования изменения**.

## 3.1 Automated upload

Из корня проекта на Windows (Git Bash / WSL / Linux / macOS):

```bash
BEGET_SSH_HOST=user@server \
BEGET_REMOTE_ROOT=/home/user/qr-space \
BEGET_DRY_RUN=1 \
bash deploy-beget.sh
```

Скрипт собирает ассеты, загружает код по SSH/TAR (без `.env`, `node_modules`, `storage`, тестов и логов), обновляет `public/build`, запускает `composer2 install --no-dev`, `migrate --force`, `storage:link`, `config:cache` и `view:cache`. `BEGET_DRY_RUN=1` показывает команды без изменений; уберите его только после проверки preflight и создания `.env` на сервере.

Возможные override'ы: `BEGET_VENDOR_MODE=local` (vendor собирается локально в temporary-каталоге), `BEGET_COMPOSER_BIN=composer`, `BEGET_PHP_BIN=php8.4`.

Скрипт **не** заменяет ручной preflight: docroot, cron, Super Admin и smoke `/q` → `/p` всё равно нужно проверить вручную и записать в `TESTING.md`. Локально проверены только `bash -n` и dry-run в режимах `remote` и `local`; вывод зафиксирован в [TESTING.md](TESTING.md) §5.2.6.

## 4. Beget shared: setup

1. Загрузить код в каталог проекта (например, `~/qr-space`), исключив `.env`, `node_modules`, тесты и dev-артефакты.
2. Настроить document root: symlink `public_html` → `public`:

   ```bash
   ln -s /path/to/qr-space/public /path/to/public_html
   ```

   Если `public_html` уже существует как каталог — сначала согласовать его замену с хостингом. Альтернатива (копирование содержимого `public/`) менее желательна: ассеты и пути должны оставаться в `public/`.

3. Создать `.env` на сервере:

   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://example.test
   APP_KEY=base64:...        # сгенерирован локально, не попадает в репозиторий

   DB_CONNECTION=mysql
   DB_HOST=...
   DB_PORT=3306
   DB_DATABASE=...
   DB_USERNAME=...
   DB_PASSWORD=...

   FILESYSTEM_DISK=public
   MEDIA_DISK=public
   BACKUP_DISK=backups
   QUEUE_CONNECTION=database
   MEDIA_VIDEO_MODE=original     # original — видео сразу доступно; queue — только с FFmpeg и воркером
   FFMPEG_PATH=/path/to/ffmpeg   # только если бинарник реально найден
   # S3_*/REDIS_* — только после подтверждения доступа
   ```

4. Права: `storage/` и `bootstrap/cache/` доступны для записи web-пользователем; `public_html` читается web-сервером.
5. Миграции и кеши:

   ```bash
   php artisan migrate --force
   php artisan storage:link          # если MEDIA_DISK=public и нужен public/storage
   php artisan config:cache
   php artisan view:cache
   # php artisan route:cache — только после удаления closure-маршрутов из routes/web.php
   ```

6. Cron (после того как расписание будет описано в `routes/console.php`):

   ```cron
   * * * * * cd /path/to/qr-space && php artisan schedule:run >> /dev/null 2>&1
   ```

   Для database queue без постоянного воркера в расписании можно использовать `queue:work --stop-when-empty` каждую минуту; это компромисс задержки и надёжности, который нужно проверить на нагрузке. Расписание также вызывает `media:fail-stale-processing` каждые 15 минут: в режиме `queue` видео, которое воркер не взял за `MEDIA_PROCESSING_TIMEOUT_MINUTES`, переходит в `Failed` с причиной; в режиме `original` зависшие ассеты получают `ready` и оригинальный файл.

7. Создать первого Super Admin:

   ```bash
   php artisan qr:admin --login=admin@example.test --name="Главный администратор" --password="CHANGE_ME_123456" --temporary
   ```

## 5. VPS / Docker alternative

- Отдельный process manager (systemd/Supervisor) для `php artisan queue:work --tries=2`.
- FFmpeg ставится явно; `FFMPEG_PATH` проверяется smoke-тестом.
- При необходимости Redis (`QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`) и S3/CDN.
- Zero-downtime: release-каталоги + переключение symlink; миграции — перед переключением, с совместимыми schema changes.
- Логи: `php artisan pail` в dev; в prod — systemd journal + centralized log sink без секретов.

## 6. Deployment checklist

| # | Проверка | Статус |
|---|---|---|
| 1 | PHP/Composer version подтверждены | ⛔ не выполнено |
| 2 | Build ассетов создан, manifest есть | ⛔ не выполнено |
| 3 | `.env` production, `APP_DEBUG=false` | ⛔ не выполнено |
| 4 | `APP_KEY` сгенерирован и не в репозитории | ⛔ не выполнено |
| 5 | MySQL доступен, миграции применены | ⛔ не выполнено |
| 6 | Symlink/public root работает | ⛔ не выполнено |
| 7 | Cron и queue strategy проверены | ⛔ не выполнено |
| 8 | FFmpeg доступен или video-failure UX принят | ⛔ не выполнено |
| 9 | HTTPS и безопасные cookie flags | ⛔ не выполнено |
| 10 | Бэкап до деплоя создан, offsite-копия подтверждена | ⛔ не выполнено |
| 11 | Smoke: логин, `/p`, `/q`, QR download, analytics | ⛔ не выполнено |
| 12 | Результаты занесены в [TESTING.md](TESTING.md) | ⛔ не выполнено |

## 7. Smoke commands (после деплоя)

```bash
php artisan about
php artisan route:list --except-vendor
php artisan migrate:status
php artisan config:show app.env
curl -I https://example.test/p/PUBLIC_ID
curl -I https://example.test/q/QR_TOKEN
php artisan queue:failed
```

Ожидаемо: `/q` отвечает `302` на `/p`; `/p` отдаёт опубликованный документ; в очереди нет неожиданных failed jobs, кроме осознанных FFmpeg-ошибок.

## 8. Rollback

1. Включить maintenance mode: `php artisan down`.
2. Переключить symlink на предыдущий release.
3. При несовместимой миграции — `php artisan migrate:rollback` только после проверки [BACKUP.md](BACKUP.md); preference — forward-fix.
4. Восстановить `.env`/`APP_KEY` из предыдущего release (ключ должен совпадать, иначе инвалидируются сессии и хеши).
5. `php artisan config:clear && php artisan cache:clear && php artisan up`.
6. Повторить smoke-команды и записать результат.

## 9. Известные оговорки

- `route:cache` не сработает, пока в `routes/web.php` есть closure-маршрут.
- `BackupService` на момент написания формирует manifest через `sqlite_master` независимо от драйвера — перед MySQL-релизом проверить/исправить.
- Постоянные воркеры и FFmpeg на Beget shared не подтверждены; при необходимости видеообработка деградирует до `failed`.
- `DemoContentSeeder` создаёт демо-админов с известными паролями только в `local`/`testing`; в production первого Super Admin создавайте через `php artisan qr:admin`.
- Все проверки этого документа **не выполнялись** в рамках подготовки документации. Реально выполнены только `bash -n` и два dry-run локально (§5.2.6); деплой, preflight на сервере, cron, `/q` → `/p`, нагрузка и security audit остаются «не выполнено».
