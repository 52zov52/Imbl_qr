# TESTING — QR-space

Журнал проверок обновлён **2026-11-23** по локальному окружению Windows / PHP 8.5.4 / Laravel 13.43.0 / SQLite. Статусы ниже отражают реально выполненные команды; проверки деплоя на Beget и production-нагрузки не выполнялись и остаются «не выполнено».

## 1. Стек и организация

- PHPUnit 12, `php artisan test --compact`, feature-тесты приоритетнее unit.
- Фабрики моделей обязательны; Faker — по соглашению в репозитории.
- Новые тесты создавать через `php artisan make:test --phpunit SomeFeatureTest` (без `Feature/` в имени).
- Unit-тесты — для чистых функций нормализации/санитизации; feature — для HTTP, ролей, БД, QR, медиа, бэкапов.
- Browser/load/security проверки фиксируются отдельно и не заменяются unit-тестами.

## 2. Уровни

| Уровень | Что покрываем | Где |
|---|---|---|
| Unit | `PageDocument::normalize`, `RichTextSanitizer`, `SafeUrl`, `StyleCompiler`, QR target generation | `tests/Unit/` |
| Feature | Auth/roles, page lifecycle, `/q` → `/p`, media limits, analytics, backup, settings | `tests/Feature/` |
| Browser | Editor drag/drop, autosave, publish diff, keyboard walkthrough, QR decode via jsqr+sharp | встроенный браузер OpenCode, §6 |
| Performance | Время открытия `/p`, sized HTML, lazy media, p95 на синтетической нагрузке | §7, dev-сервер |
| Security | `composer audit`, `npm audit`, XSS-пейлоады, CSRF-negative, role matrix | §8, [SECURITY.md](SECURITY.md) |

## 3. Команды

```bash
# Весь набор
php artisan test --compact

# Узкий тест / фильтр
php artisan test --compact tests/Feature/PageLifecycleTest.php
php artisan test --compact --filter=qr_scan_redirect

# Подготовка БД и сиды
php artisan migrate:fresh --force --seed

# backups
php artisan backup:run --no-media

# Frontend (Node только для сборки)
npm ci --ignore-scripts
npm run build
npm run typecheck

# Статика/инфраструктура
vendor/bin/pint --dirty --format agent
php artisan route:list --except-vendor
php artisan about --only=environment
composer audit --format=json
npm audit --omit=dev --json
```

## 4. Evidence table

| ID | Проверка | Команда / метод | Ожидаемый результат | Статус | Дата | Артефакт |
|---|---|---|---|---|---|---|
| TEST-01 | Миграции применяются | `php artisan migrate:fresh --force --seed` | Без ошибок; таблицы из ARCHITECTURE созданы | выполнено ✅ | 2026-11-23 | §5.1 |
| TEST-02 | Super Admin и forced change | browser login + feature `test_user_can_replace_a_forced_temporary_password` | Сброс → `must_change_password` → редирект на `/admin/password` → смена | выполнено ✅ | 2026-11-23 | §5.2, §6.2 |
| TEST-03 | Блокировка пользователя | feature `test_blocked_user_is_logged_out_and_cannot_use_admin_sections` | Выход из сессии, редирект на логин | выполнено ✅ (feature) | 2026-11-23 | §5.2 |
| TEST-04 | Role matrix `/api/v1/admin/*` | feature `AuthAndAccessTest`, `PolicyMatrixTest` + browser 401 | Admin получает 403, Super — 200; аноним — 401 JSON | выполнено ✅ | 2026-11-23 | §5.2, §8.2 |
| TEST-05 | Page lifecycle | feature `PageLifecycleTest` | draft → publish → status; token'ы неизменны | выполнено ✅ | 2026-11-23 | §5.2 |
| TEST-06 | Snapshot неизменяем | feature `test_draft_edits_do_not_change_the_published_snapshot_or_tokens` | После правки draft снимок совпадает с publication | выполнено ✅ | 2026-11-23 | §5.2 |
| TEST-07 | Версии/restore | feature `test_restoring_a_version_appends_a_restore_version` | `VersionKind::Restore`, draft обновлён | выполнено ✅ | 2026-11-23 | §5.2 |
| TEST-08 | `/q` → `/p` | feature `test_public_scan_redirects_with_302_and_records_a_scan` + browser | 302, `qr_scans+1`, `page_views.is_qr=true` | выполнено ✅ | 2026-11-23 | §5.2, §6.4 |
| TEST-09 | QR decode | jsqr + sharp на PNG из `/qr/{publicId}.png` | PNG декодируется в `/q/{token}` | выполнено ✅ | 2026-11-23 | §6.5 |
| TEST-10 | XSS/sanitizer | unit `PageDocumentTest` + feature `test_page_does_not_render_raw_script_from_rich_text` | `<script>`, `on*`, `javascript:` не попадают в HTML | выполнено ✅ | 2026-11-23 | §5.2 |
| TEST-11 | URL/embed allowlist | unit `SafeUrl` data provider | IP/local/неразрешённые схемы отклонены | выполнено ✅ | 2026-11-23 | §5.2 |
| TEST-12 | SVG sanitize | feature `test_svg_is_sanitized_before_it_is_written_to_storage` | script/event handlers удалены до записи | выполнено ✅ | 2026-11-23 | §5.2 |
| TEST-13 | Upload limits | feature `test_image_larger_than_100_mb_is_rejected_without_creating_an_asset` | >100MB image → 422, ассет не создан | выполнено ✅ | 2026-11-23 | §5.3 |
| TEST-14 | FFmpeg отсутствует | feature `test_video_processing_fails_honestly_when_ffmpeg_is_unavailable` | `MediaStatus::Failed`, причина в metadata | выполнено ✅ | 2026-11-23 | §5.2 |
| TEST-15 | Аналитика/боты | feature `AnalyticsTest` | Бот не инкрементит счётчики; только хеши в БД | выполнено ✅ | 2026-11-23 | §5.2 |
| TEST-16 | CSV export | feature `test_admin_can_export_period_csv` | Строки CSV совпадают с фильтрованным дашбордом | выполнено ✅ | 2026-11-23 | §5.2 |
| TEST-17 | Backup + restore drill | `php artisan backup:run --no-media` + feature backup test | completed-архив создан; restore в staging | частично ⚠️ | 2026-11-23 | §5.4; restore drills не было |
| TEST-18 | Сборка ассетов | `npm run build`, `npm run typecheck` | Vite manifest создан, TypeScript без ошибок | выполнено ✅ | 2026-11-23 | §5.5 |
| TEST-19 | Editor browser smoke | встроенный браузер OpenCode | Добавление блока, autosave/save, publish, публичный рендер | выполнено ✅ | 2026-11-23 | §6.3 |
| TEST-20 | Accessibility smoke | accessibility tree + skip-link/ARIA в браузере | Имена элементов, skip-link, aria-pressed; axe не запускался | частично ⚠️ | 2026-11-23 | §6.2; axe/lighthouse — не выполнено |
| TEST-21 | Load smoke | Node fetch, 100 запросов, concurrency 5 | `/p` p95 в согласованном лимите, без 5xx | выполнено ✅ (dev) | 2026-11-23 | §7; production-лимит не согласовывался |
| TEST-22 | Dependency audit | `composer audit`, `npm audit --omit=dev` | Нет unfixed high/critical | выполнено ✅ | 2026-11-23 | §8.1 |
| TEST-23 | Beget deploy smoke | — | `about`/`route:list`/`migrate:status` + `/q`,`/p` на хостинге | не выполнено | — | деплой не выполнялся |

## 5. Командные проверки

### 5.1 Миграции и сиды

```
php artisan migrate:fresh --force --seed
Dropping all tables .. DONE
Running migrations .. 11 migrations DONE
Seeding: RolePermissionSeeder, DemoContentSeeder .. DONE
```

### 5.2 PHPUnit

```
php artisan test --compact
{"tool":"phpunit","result":"passed","tests":95,"passed":95,"assertions":259,"duration_ms":3166}
```

Узкие проверки перед финальной сборкой:

```
php artisan test --compact tests/Feature/QrCodeGenerationTest.php
{"result":"passed","tests":5,"passed":5,"assertions":20}

php artisan test --compact tests/Feature/MediaUploadTest.php
{"result":"passed","tests":8,"passed":8,"assertions":25}
```

### 5.3 Найденные и исправленные дефекты

- `ViteManifestNotFoundException` — собран Vite-манифест.
- `@php(...)` в `node.blade.php` ломал компиляцию Blade (`unexpected "elseif"`) — заменён на `@php … @endphp`.
- `AnalyticsController::export()` возвращал `StreamedResponse` при объявленном `Illuminate\Http\Response` — тип исправлен.
- Гость получал 500 вместо редиректа на `/admin/login` — задан `redirectGuestsTo`.
- `MediaService` вызывал `getimagesize()` для SVG — добавлена проверка типа.
- Публичная страница использовала `/q/{token}` как `src` QR-изображения (битая картинка) — добавлен endpoint `/qr/{publicId}.{png|svg|pdf}` и `Page::qrImageUrl()`; скан не записывается. Покрыто feature-тестом.
- Провайдеры данных в `PolicyMatrixTest` возвращали строки вместо массивов — исправлено; в наборе стало 95 тестов.

### 5.4 Бэкап и окружение

```
php artisan backup:run --no-media
Резервная копия создана: backup-2026-11-23_232452.zip (32324 байт)

php artisan about --only=environment
Laravel Version .. 13.43.0
PHP Version .. 8.5.4
Composer Version .. 2.10.3
Environment .. local
Debug Mode .. ENABLED
URL .. localhost:8000
Timezone .. Europe/Moscow
```

### 5.5 Frontend

```
npm run build
✓ 27 modules transformed.
✓ built in 380ms
public/build/manifest.json  2.08 kB
assets/editor-BBjvgZBa.js   283.21 kB │ gzip: 87.77 kB

npm run typecheck
> tsc --noEmit
(no output, exit 0)
```

Предупреждение сборки: `Optimized font fallbacks require the optional "fontaine" package` — не ошибка, сборка успешна. Добавлен `tsconfig.json` (`jsx: react-jsx`, `strict: true`) и npm-скрипт `typecheck`.

```
vendor/bin/pint --dirty --format agent
{"result":"passed"}
```

## 6. Browser smoke

Сервер: `php artisan serve --host=127.0.0.1 --port=8123` (8000 был занят другим процессом). Браузер — встроенный OpenCode Chromium.

### 6.1 Публичная главная

`http://127.0.0.1:8123/` → 200, заголовок «QR-space — цифровые страницы Southern University (IMBL)», каталог/категории/подвал отрисованы, `console.level=error` пусто.

### 6.2 Авторизация и роли

- `/admin/login` → логин `superadmin@iubip.local` → редирект на `/admin/password` (`must_change_password`).
- Смена пароля → `/admin`, доступны страницы/медиа/шаблоны/аналитика.
- Accessible snapshot содержит подписи полей, `skip-link`, `aria-pressed` у переключателей редактора. Отдельный axe/Lighthouse audit **не запускался**.

### 6.3 Editor smoke

- Создана страница «Проверка QR-space» из шаблона «Информационная страница».
- Редактор смонтирован: панели, холст, инспектор, device-переключатели, `data-page-id`.
- Добавлен блок «Текст», изменён контент на `Browser smoke: проверка редактора`, нажато «Сохранить» → «Черновик сохранён, создана новая версия».
- «Опубликовать» + confirm → «Страница опубликована», `status=published` в БД.
- Console errors на всех шагах редактора — 0.

### 6.4 Публичная страница и `/q`

- `/p/nnlbrhwgzm` → 200, заголовок и добавленный текст видны, QR-изображение загрузилось (`naturalWidth=760` после исправления).
- `/q/8czu9kcpyzbf` → 302 → `/p/nnlbrhwgzm?src=qr`.
- Счётчики до: `views=0, scans=0`; после: `views=1, scans=1`. `is_qr=0` у единственной view объясняется дедупликацией повторного визита с тем же cookie; feature-тест на свежем посетителе подтверждает `is_qr=true`.

### 6.5 Декодирование QR

PNG сохранён из `/qr/nnlbrhwgzm.png`, декодирован `jsqr` + `sharp`:

```json
{"width":760,"height":760,"decoded":"http://127.0.0.1:8123/q/8czu9kcpyzbf"}
```

## 7. Load smoke

 Node 22+, `fetch`, 100 запросов к `/p/nnlbrhwgzm`, concurrency 5, локальный dev-сервер:

```json
{"requests":100,"concurrency":5,"status_not_200":0,"p50_ms":110.3,"p95_ms":119.8,"max_ms":143}
```

Это синтетическая проверка dev-окружения, не production benchmark; SLA не согласовывался.

## 8. Security evidence

### 8.1 Сканеры

```
composer audit --format=json
{"advisories":[],"abandoned":[],"filter":[]}

npm audit --omit=dev --json
"vulnerabilities": {}, "total": 0
```

### 8.2 Поведенческие проверки

- Свежий origin (`localhost` вместо `127.0.0.1`, другой session cookie): `GET /api/v1/admin/media` → **401** `{"message":"Unauthenticated."}`.
- `POST /admin/login` без CSRF-токена и без браузерного `Sec-Fetch-Site: same-origin` (curl) → **419**.
- Роль admin не открывает users/settings/audit/backups — feature `AuthAndAccessTest`.
- XSS/URL/SVG/limits — feature и unit тесты из §5.2.
- `laravel-boost browser-logs`: файл `storage/logs/browser.log` отсутствует, записей нет; браузерные ошибки проверялись через `browser.console(level:"error")`.
- Security headers, CSP, production HTTPS, real WAF/IDS, semgrep — **не проверены**.

## 9. Текущие gap'ы

- Beget: PHP 8.5, Composer 2, constant queue workers, FFmpeg, Redis/CDN/S3, root и домен — не подтверждены; деплой не выполнялся.
- FFmpeg локально отсутствует; видео переходит в `MediaStatus::Failed` и это проверено тестом.
- Restore drill, offsite/encrypted backups, security headers и axe/Lighthouse не выполнены.
- Production load/secure audit и реальный QR-скан с телефона не выполнялись.

## 10. Состояние репозитория

```bash
git add -A
git commit -m "Initial implementation of QR-space platform (v0.1.0)"
git push -u origin main
git status --short
git log -1 --format='%H %s'
git ls-remote origin refs/heads/main
```

Результат (2026-11-23):

```
[main (root-commit) b4cfeb4] Initial implementation of QR-space platform (v0.1.0)
 410 files changed, 119639 insertions(+)
 * [new branch]      main -> main
branch 'main' set up to track 'origin/main'.
b4cfeb4b0d3422f041c2f5a192d644fe819f388f Initial implementation of QR-space platform (v0.1.0)
b4cfeb4b0d3422f041c2f5a192d644fe819f388f  refs/heads/main
```

`git status --short` после пуша — пусто (working tree clean). Локальный dev-сервер и браузерные вкладки, использованные для smoke-проверок, закрыты.
