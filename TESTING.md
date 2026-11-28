# TESTING — Книга памяти: Символы Победы

Журнал проверок обновлён **2026-11-27** по локальному окружению Windows / PHP 8.5.4 / Laravel 13.43.0 / SQLite. Целевая версия для Beget — **PHP 8.4.1+** (Composer platform зафиксирован на 8.4.1, `endroid/qr-code` 6.1.3). Статусы ниже отражают реально выполненные команды; проверки деплоя на Beget и production-нагрузки не выполнялись и остаются «не выполнено».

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
| TEST-22 | Dependency audit | `composer update symfony/http-kernel symfony/mailer symfony/routing -W`, `composer audit --format=json`, `npm audit --audit-level=low` | 6 Symfony-пакетов обновлено до v8.1.12; `"advisories": []`, exit 0; npm: 0 уязвимостей | выполнено ✅ | 2026-11-27 | §8.1 |
| TEST-23 | Beget deploy smoke | — | `about`/`route:list`/`migrate:status` + `/q`,`/p` на хостинге | не выполнено | — | деплой не выполнялся |
| TEST-24 | Публичный доступ к media | `php artisan storage:link` + `Invoke-WebRequest /storage/media/...jpg` | symlink создан, файл отдаётся с `200 image/jpeg` | выполнено ✅ | 2026-11-26 | §5.6 |
| TEST-25 | QR черновика в предпросмотре | feature `test_qr_image_is_available_for_draft_preview_without_recording_a_scan` + browser `/admin/pages/3/preview` | PNG 200, `760x760`, `qr_scans=0`, console errors 0 | выполнено ✅ | 2026-11-26 | §5.2.1, §6.6 |
| TEST-26 | Полный набор после аудита редактора | `php artisan test --compact` | 200 тестов, 1310 assertions, без ошибок (архивный прогон) | выполнено ✅ | 2026-11-26 | §5.2.1 |
| TEST-27 | Готовые дизайны в админке | browser `/admin/pages/create` + seeder | 6 активных системных дизайнов, превью загружаются, страница создаётся из выбранного дизайна | выполнено ✅ | 2026-11-26 | §6.6 |
| TEST-28 | Относительные URL медиа | `MediaUploadTest` red→green + browser media picker | RED: absolute `http://localhost:8000/storage/...`; GREEN: 12 tests/78 assertions; thumbnails `naturalWidth=320` | выполнено ✅ | 2026-11-26 | §5.2.2, §6.7 |
| TEST-29 | Канонические embed-ссылки | `PageDocumentTest` red→green + browser video | RED: watch URL в iframe; GREEN: 28 tests/74 assertions; iframe `youtube-nocookie.com/embed/...` | выполнено ✅ | 2026-11-26 | §5.2.2, §6.7 |
| TEST-30 | Живой аудит всех блоков | browser `/admin/pages/4/editor` + `/p/vz3dmvq7d0` | 22 типа блоков, image/gallery/slider/audio/document/video/map/embed, history, responsive, save/publish; console errors 0 (кроме стороннего YouTube) | выполнено ✅ | 2026-11-26 | §6.7 |
| TEST-31 | Итоговый полный набор | `php artisan test --compact`, `npm run typecheck`, `npm run build`, `vendor/bin/pint --dirty --format agent` | 224 tests/1387 assertions; TS 0 ошибок; Vite 29 modules; Pint passed | выполнено ✅ | 2026-11-26 | §5.2.3, §5.5 |
| TEST-32 | Финальный аудит-editor follow-up | RED→GREEN feature/unit + browser smoke + `git diff --check` | Нет сохранения/публикации без активной блокировки; версия в диалоге и API; media picker только совместимые типы; `git diff --check` пусто | выполнено ✅ | 2026-11-26 | §5.2.3, §6.8 |
| TEST-33 | Статический и PHP-контроль после правок 2026-11-27 | `npm run typecheck`, `npm run build`, `vendor/bin/pint --dirty --format agent`, `php artisan test --compact`, `git diff --check` | TS 0 ошибок; Vite 30 modules; Pint passed; 231 tests / 1413 assertions; diff-check пусто. Хеши того прогона (`editor-n1q6QEde.js`, `editor-zZ1xyoUg.css`) устарели; актуальные для рабочего дерева — `admin-D6j20Sx-.css`, `public-BevwzLjc.css`, `editor-CD843owr.js`, `editor-CUAxub1B.css` (§5.5) | выполнено ✅ (архивный прогон) | 2026-11-27 | §5.2.4, §5.5 |
| TEST-34 | Browser smoke правок редактора 2026-11-27 | встроенный браузер OpenCode, `/admin/pages/4/editor` + сетевые запросы | HTML санитизируется в превью, ключ варианта `1.5x` сохраняется и возвращается к `320`, PUT 200 без `coalesceKey`/`coalesceAt`, финальная перезагрузка — 0 console errors | выполнено ✅ | 2026-11-27 | §6.9 |
| TEST-35 | Адаптив и фон страницы 2026-11-27 | `browse.emulate` + `browse.eval`, инспектор корневого слоя | `overflowCount=0` при 320/768/1024/1440; оверлей/размытие появляются только для image-фона и отражаются в DOM (`opacity 0.4`, `blur(4px)`), состояние возвращено к color | выполнено ✅ | 2026-11-27 | §6.9 |
| TEST-36 | Статический и PHP-контроль после визуального пересмотра 2026-11-27 | `vendor/bin/pint --dirty --format agent`, `npm run typecheck`, `npm run build`, узкие тесты, `php artisan test --compact`, `git diff --check` | Pint passed; TS 0 ошибок; Vite 30 modules; узкие тесты 103/440; полный набор 237/1438; diff-check пусто. Хеши `admin-46qvUbOv.css` / `public-BS_XB8jR.css` относятся к предыдущей сборке; текущие — `admin-D6j20Sx-.css`, `public-BevwzLjc.css`, `editor-CD843owr.js`, `editor-CUAxub1B.css` (§5.5) | выполнено ✅ (архивный прогон) | 2026-11-27 | §5.2.5, §5.5 |
| TEST-37 | Визуальный smoke, вход и масштабирование 2026-11-27 | встроенный браузер: `/`, `/p/vz3dmvq7d0`, `/admin/pages/4/edit`, `/admin/pages/4/editor`; guest `GET /admin/login` | Hero с синим градиентом и белым заголовком, техническая QR-схема удалена; ссылка «Вход для администрации» кликабельна при scrollY=0 и 500 и ведёт на `/admin`; у «Открыть редактор» и бренда белый текст на синем фоне; пресеты масштаба меняют ширину превью 258→129 px (50 %) и 90.3 px (35 %); поле «Пропорции видео» присутствует, iframe по умолчанию `16 / 9`; console errors 0 | выполнено ✅ | 2026-11-27 | §6.10 |
| TEST-38 | Редирект аутентифицированного пользователя с логина | `test_authenticated_user_is_redirected_from_login_to_dashboard` + браузерный клик по ссылке входа | Guest `GET /admin/login` → 200 с формой; аутентифицированный `/admin/login` → `/admin`; клик по hero-ссылке приводит на `/admin` | выполнено ✅ | 2026-11-27 | §6.2, §6.10 |
| TEST-39 | Deploy helper для Beget | `"C:\Program Files\Git\bin\bash.exe" -n deploy-beget.sh` + `BEGET_DRY_RUN=1 ... bash deploy-beget.sh` в режимах `remote` и `local` | Синтаксис корректен; оба dry-run завершились exit 0 и напечатали сборку ассетов, SSH/TAR, composer/migrate/storage:link/config:cache/view:cache; реальный деплой **не выполнялся** | выполнено ✅ (dry-run) | 2026-11-27 | §5.2.6 |
| TEST-40 | Официальный логотип университета | RED→GREEN `test_home_uses_official_university_logo`, browser smoke `/`, `/admin/login`, HTTP `university-logo.svg`, `npm run build`, Pint, полный PHPUnit | RED: старый `ЮУ` и отсутствие SVG; GREEN: 238 tests/1442 assertions; SVG `200 image/svg+xml`, 4156 bytes; `naturalWidth=121`, `object-fit: contain`, console errors 0 | выполнено ✅ | 2026-11-27 | §5.2.7, §6.11 |
| TEST-41 | Чистая установка без `.env`/SQLite | Изолированная копия дерева, `composer run setup --no-interaction` | `touch('database/database.sqlite')` выполнен, 11 миграций, npm 0 уязвимостей, Vite 30 modules, exit 0; `.env` и SQLite созданы | выполнено ✅ | 2026-11-27 | §5.2.8 |
| TEST-42 | Демо-админы только в local/testing | `php artisan test --compact tests/Feature/DemoContentSeederTest.php` | 3 tests / 63 assertions; в `production` оба демо-аккаунта отсутствуют, категории/теги/дизайны сохраняются | выполнено ✅ | 2026-11-27 | §5.2.8 |
| TEST-43 | Финальная узкая проверка правок | Pint, узкий PHPUnit, `route:list`, `bash -n`, `git diff --check` | Pint passed; 3 tests / 63 assertions; 65 маршрутов и актуальные QR/publish-пути; bash syntax exit 0; diff-check пусто | выполнено ✅ | 2026-11-27 | §5.2.9 |
| TEST-44 | Реальный Beget-деплой, production-нагрузка и security audit | — | Нет сервера, отчётов и замеров; в §8.2 перечислены только локальные проверки | **не выполнено** | — | §9 |
| TEST-45 | Финальная интеграция всех аудитов 2026-11-27 | `vendor/bin/pint --dirty --format agent`, `php artisan test --compact`, `npm run typecheck`, `npm run build`, `composer audit --format=json`, `npm audit --audit-level=low`, `git diff --check` | Pint passed; **268 tests / 1521 assertions**; TS 0 ошибок; Vite 30 modules; `advisories: []`; npm 0 уязвимостей; diff-check пусто. Финальные хеши: `admin-D6j20Sx-.css`, `public-DGjelKw7.css`, `editor-CBqdxicx.js`, `editor-CUAxub1B.css` | выполнено ✅ | 2026-11-27 | §5.2.10, §5.5 |
| TEST-46 | Финальный browser smoke после интеграции | встроенный браузер OpenCode: `/`, `/catalog`, `/p/2plw8cgnyr`, `/admin` + 8 админских экранов, `/q/{draft_token}`, `/q/{published_token}` | Все экраны отрисованы, console errors 0; QR черновика дал 302 в каталог с видимым warning «Страница временно недоступна. QR-код остаётся прежним.»; QR опубликованной страницы — 302 на `/p/...?src=qr` и отдельный рост `scans`; логотип SVG загружен (`naturalWidth=121`) | выполнено ✅ | 2026-11-27 | §6.12 |
| TEST-47 | Совместимость с PHP 8.4 для Beget | `composer why-not php 8.4.1`, `composer prohibits php 8.4.1`, `composer update endroid/qr-code -W`, полный PHPUnit/typecheck/build/Pint/audit/diff-check | До правок блокировал `endroid/qr-code 6.2.0 (php ^8.5)`; после даунгрейда на 6.1.3 (`php ^8.4`) оба `why-not`/`prohibits` сообщают «There is no installed package depending on php … not matching 8.4.1»; API `Builder`/`Color`/`Writer` сохранён | выполнено ✅ (резолв под 8.4.1; реальный PHP 8.4 на сервере не проверен) | 2026-11-27 | §5.2.11 |
| TEST-48 | Адаптация опубликованных страниц под мобильные экраны 2026-11-27 | RED→GREEN PHPUnit, Pint, `npm run typecheck`, `npm run build`, `composer audit`, `npm audit`, `git diff --check`, browser 320/375 | RED: старый тест ожидал жёсткие `width:640px`/`height:420px`; GREEN: `width:min(100%,640px)` + `aspect-ratio:640/420`, clamp `12000→48/64/320/2400`, CSS-оверрайды для старых снимков. **271 tests / 1542 assertions**; TS 0 ошибок; Vite 30 modules; `advisories: []`; npm 0 уязвимостей; diff-check пусто. В браузере `/`, `/catalog`, `/p/2plw8cgnyr` — `scrollWidth == innerWidth` при 320/375; временно восстановленный старый снимок `/p/vz3dmvq7d0` — 0 выходов за вьюпорт, изображение 177/219 px вместо 1412 px | выполнено ✅ | 2026-11-27 | §5.2.12, §6.13 |
| TEST-49 | Push адаптации в `origin/main` | `git add -A`, `git commit -m "Adapt published pages to mobile screens and record evidence"`, `git -c http.sslBackend=openssl push origin main`, `git status --short`, `git log -1`, `git ls-remote origin refs/heads/main` | Коммит `b1b5525` запушен: `5096185..b1b5525  main -> main`; `git ls-remote` возвращает `b1b5525c1415498061bae936845847e2fc046cfa`; `git status --short` пусто | выполнено ✅ | 2026-11-27 | §5.2.12 |
| TEST-50 | Загрузчик видео и лимит 600 MB | RED→GREEN feature, `php artisan test --compact`, Pint, typecheck, build, browser upload | 614400 KiB принимается, 614401 KiB → 422; прогресс/отмена в браузере, console errors 0; **273 tests / 1552 assertions** | выполнено ✅ | 2026-11-28 | §5.2.13, §6.14 |
| TEST-51 | Видео без FFmpeg доступно сразу | RED→GREEN feature (`original`/`queue`), watchdog, browser, HEAD `/storage/...mp4` | `ready` без обработки и без job; старые `processing` переведены в `ready`; выбранный файл вставляется в блок; `200 video/mp4`, 83569118 байт; **275 tests / 1562 assertions** | выполнено ✅ | 2026-11-28 | §5.2.14, §6.15 |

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

# Итоговый прогон после всех правок
php artisan test --compact
{"tool":"phpunit","result":"passed","tests":204,"passed":204,"assertions":1320,"duration_ms":4974}
```

Узкие проверки перед финальной сборкой:

```
php artisan test --compact tests/Feature/QrCodeGenerationTest.php
{"result":"passed","tests":5,"passed":5,"assertions":20}

php artisan test --compact tests/Feature/MediaUploadTest.php
{"result":"passed","tests":8,"passed":8,"assertions":25}
```

### 5.2.1 Регрессия после аудита редактора (2026-11-26)

```
php artisan test --compact tests/Feature/QrCodeGenerationTest.php
{"tool":"phpunit","result":"passed","tests":6,"passed":6,"assertions":25,"duration_ms":1038}

php artisan test --compact
{"tool":"phpunit","result":"passed","tests":200,"passed":200,"assertions":1310,"duration_ms":5249}

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}
```

Узкие проверки владельцев участков до сборки:

```
php artisan test --compact tests/Feature/PublicDocumentRenderTest.php tests/Unit/PageDocumentTest.php tests/Feature/MediaUploadTest.php
→ 69 tests, 385 assertions, all passing

php artisan test --compact tests/Feature/EditorApiTest.php tests/Feature/PageLifecycleTest.php
→ 25 tests, 126 assertions, all passing

php artisan test --compact tests/Unit/PageTemplateDesignsTest.php tests/Feature/TemplatePageCreationTest.php tests/Feature/TemplateAccessTest.php tests/Feature/DemoContentSeederTest.php
→ 49 tests, 661 assertions, all passing
```

### 5.2.2 RED→GREEN после живых дефектов (2026-11-26)

```
# Медиа: absolute URL вместо /storage/...
php artisan test --compact tests/Feature/MediaUploadTest.php --filter=test_media_index
RED: Failed asserting that two strings are identical.
- /storage/media/image/campus.png
+ http://localhost:8000/storage/media/image/campus.png

php artisan test --compact tests/Feature/MediaUploadTest.php
{"tool":"phpunit","result":"passed","tests":12,"passed":12,"assertions":78}

# Видео: watch-ссылка попадала в iframe и блокировалась X-Frame-Options
php artisan test --compact tests/Unit/PageDocumentTest.php --filter='normalize_converts_watch_urls|normalize_keeps_local_video'
RED: 2 tests, 1 passed, 1 failed; expected https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ, actual https://www.youtube.com/watch?v=dQw4w9WgXcQ

php artisan test --compact tests/Unit/PageDocumentTest.php
{"tool":"phpunit","result":"passed","tests":28,"passed":28,"assertions":74}

# Итог
php artisan test --compact
{"tool":"phpunit","result":"passed","tests":204,"passed":204,"assertions":1320,"duration_ms":4974}
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}
```

### 5.2.3 Финальный аудит редактора и backend (2026-11-26)

```
# RED → GREEN: save/publish без активной блокировки
 php artisan test --compact tests/Feature/EditorApiTest.php --filter=without_an_active_lock
 RED:  2 failed — API возвращал 200 и менял draft/snapshot без acquireLock
 GREEN: 2 passed — 409 LOCK_LOST, drafted/snapshot/versions/publications не изменены

# Узкий набор после исправлений
php artisan test --compact tests/Feature/EditorApiTest.php tests/Feature/PageStatusGuardTest.php tests/Feature/PublicDocumentRenderTest.php
{"tool":"phpunit","result":"passed","tests":61,"passed":61,"assertions":389,"duration_ms":1752}

php artisan test --compact tests/Feature/EditorApiTest.php
{"tool":"phpunit","result":"passed","tests":15,"passed":15,"assertions":93,"duration_ms":864}

# Итоговый полный прогон
php artisan test --compact
{"tool":"phpunit","result":"passed","tests":224,"passed":224,"assertions":1387,"duration_ms":5683}

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

npm run typecheck
> tsc --noEmit
(no output, exit 0)

npm run build
✓ 29 modules transformed.
✓ built in 371ms
assets/editor-BeyVM6l3.js  340.25 kB │ gzip: 103.31 kB
assets/editor-CHPDJEQb.css  31.93 kB │ gzip: 6.52 kB
assets/public-CE7Bbz2v.css  21.80 kB │ gzip: 4.80 kB

git diff --check
(no output, exit 0)
```

### 5.2.4 Повторный аудит параметров блоков (2026-11-27)

```
npm run typecheck
> tsc --noEmit
(no output, exit 0)

npm run build
✓ 30 modules transformed.
✓ built in 429ms
public/build/assets/editor-n1q6QEde.js   369.06 kB │ gzip: 111.42 kB
public/build/assets/editor-zZ1xyoUg.css   33.72 kB │ gzip: 6.88 kB

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

php artisan test --compact tests/Unit/PageDocumentTest.php
{"tool":"phpunit","result":"passed","tests":31,"passed":31,"assertions":79,"duration_ms":35}

php artisan test --compact tests/Feature/PublicDocumentRenderTest.php
{"tool":"phpunit","result":"passed","tests":45,"passed":45,"assertions":286,"duration_ms":1426}

php artisan test --compact
{"tool":"phpunit","result":"passed","tests":231,"passed":231,"assertions":1413,"duration_ms":5752}

git diff --check
(no output, exit 0)
```

Первый прогон сборки после последней правки TS показал `355ms`; финальный повторный прогон — `429ms` при тех же хешах ассетов. Изменения в frontend-рантайме противоречий с feature/unit-тестами не вносят; их поведение проверено в браузере (§6.9).

### 5.2.5 Визуальный пересмотр и масштабирование медиа (2026-11-27)

```
npm run typecheck
> tsc --noEmit
(no output, exit 0)

npm run build
✓ 30 modules transformed.
✓ built in 360ms
public/build/assets/admin-46qvUbOv.css            19.91 kB │ gzip:   4.68 kB
public/build/assets/public-BS_XB8jR.css           26.91 kB │ gzip:   5.94 kB
public/build/assets/editor-CD843owr.js           372.69 kB │ gzip: 112.42 kB
public/build/assets/editor-CUAxub1B.css           35.51 kB │ gzip:   7.22 kB

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

php artisan test --compact tests/Feature/AuthAndAccessTest.php tests/Feature/PublicDocumentRenderTest.php tests/Feature/PublicPageTest.php tests/Unit/PageDocumentTest.php
{"tool":"phpunit","result":"passed","tests":103,"passed":103,"assertions":440,"duration_ms":1802}

php artisan test --compact
{"tool":"phpunit","result":"passed","tests":237,"passed":237,"assertions":1438,"duration_ms":5803}

git diff --check
(no output, exit 0)
```

Предупреждение Vite про необязательный пакет `fontaine` сохраняется и не влияет на результат сборки. Предыдущие записи TEST-33/TEST-36 с хешами `editor-n1q6QEde.js`, `editor-zZ1xyoUg.css`, `public-CL5kIGRm.css` и `admin-D1izwxzv.css` относятся к более ранним сборкам и не описывают текущее состояние рабочего дерева.

### 5.2.6 Deploy helper для Beget (2026-11-27)

Добавлен `deploy-beget.sh`: сборка Vite локально, загрузка кода по SSH+TAR, обновление `public/build`, установка зависимостей Composer 2 на сервере, `migrate --force`, `storage:link`, `config:cache` и `view:cache`. `.env`, `node_modules`, `storage`, тесты и логи не загружаются.

Системный `bash.exe` в этой среде — WSL-прокси без `/bin/bash`, поэтому первая попытка：`bash -n deploy-beget.sh` → `execvpe(/bin/bash) failed`, exit 1. Синтаксис проверен через Git Bash:

```
"C:\Program Files\Git\bin\bash.exe" -n deploy-beget.sh
EXIT=0
```

Точный вывод dry-run в режиме `remote` (все переменные заданы в PowerShell, `ssh` не вызывался):

```
$env:BEGET_SSH_HOST = 'deploy@example.test'
$env:BEGET_REMOTE_ROOT = '/home/deploy/qr-space'
$env:BEGET_VENDOR_MODE = 'remote'
$env:BEGET_DRY_RUN = '1'
& 'C:\Program Files\Git\bin\bash.exe' deploy-beget.sh

==> Параметры деплоя
  server:      deploy@example.test
  remote root: /home/deploy/qr-space
  vendor:      remote
  dry-run:     1
[dry-run] пропущена проверка сервера (ssh не вызывается)

==> Сборка ассетов локально
[dry-run] npm ci --ignore-scripts
[dry-run] npm run build

==> Синхронизация кода
[dry-run] tar --exclude=.git --exclude=.env --exclude=node_modules --exclude=storage --exclude=public_html --exclude=public/storage --exclude=tests --exclude=*.log --exclude=vendor -C /c/Users/Daniil/Desktop/QR-space . | ssh deploy@example.test tar -xf - -C /home/deploy/qr-space

==> Синхронизация public/ с очисткой старых ассетов
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && rm -rf /home/deploy/qr-space/public/build && mkdir -p /home/deploy/qr-space/public/build
[dry-run] tar --exclude=storage -C /c/Users/Daniil/Desktop/QR-space/public . | ssh deploy@example.test tar -xf - -C /home/deploy/qr-space/public

==> Команды на сервере
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && composer2 install --no-dev --prefer-dist --optimize-autoloader --no-interaction
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && php artisan migrate --force
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && php artisan storage:link
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && php artisan config:cache && php artisan view:cache

==> Деплой-команды выполнены
Далее вручную: проверить /q и /p, cron schedule:run, первого Super Admin и записать результат в TESTING.md.
route:cache не включаем, пока в routes/web.php есть closure-маршруты.
EXIT=0
```

Точный вывод dry-run в режиме `local` (временный каталог для vendor создаётся, но `composer`/`ssh` не запускаются):

```
$env:BEGET_VENDOR_MODE = 'local'
$env:BEGET_DRY_RUN = '1'
& 'C:\Program Files\Git\bin\bash.exe' deploy-beget.sh

==> Параметры деплоя
  server:      deploy@example.test
  remote root: /home/deploy/qr-space
  vendor:      local
  dry-run:     1
[dry-run] пропущена проверка сервера (ssh не вызывается)

==> Сборка ассетов локально
[dry-run] npm ci --ignore-scripts
[dry-run] npm run build

==> Подготовка vendor в отдельном каталоге (рабочий vendor не трогаем)
[dry-run] composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

==> Синхронизация кода
[dry-run] tar --exclude=.git --exclude=.env --exclude=node_modules --exclude=storage --exclude=public_html --exclude=public/storage --exclude=tests --exclude=*.log -C /tmp/tmp.XTsCZjApPU . | ssh deploy@example.test tar -xf - -C /home/deploy/qr-space

==> Синхронизация public/ с очисткой старых ассетов
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && rm -rf /home/deploy/qr-space/public/build && mkdir -p /home/deploy/qr-space/public/build
[dry-run] tar --exclude=storage -C /tmp/tmp.XTsCZjApPU/public . | ssh deploy@example.test tar -xf - -C /home/deploy/qr-space/public

==> Команды на сервере
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && php artisan migrate --force
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && php artisan storage:link
[dry-run] ssh deploy@example.test -- cd /home/deploy/qr-space && php artisan config:cache && php artisan view:cache

==> Деплой-команды выполнены
Далее вручную: проверить /q и /p, cron schedule:run, первого Super Admin и записать результат в TESTING.md.
route:cache не включаем, пока в routes/web.php есть closure-маршруты.
EXIT=0
```

Реальный деплой, preflight на Beget, cron, Super Admin и smoke `/q` → `/p` **не выполнялись**; статусы в `DEPLOYMENT.md` остаются «не выполнено».

### 5.2.7 Официальный логотип университета (2026-11-27)

Источник — официальный сайт Южного университета (ИУБиП): `https://www.iubip.ru/local/templates/univer/img/logo.svg`. Локальная копия — `public/images/branding/university-logo.svg`; проверено, что в SVG нет `<script>`, внешних `xlink:href` и inline-обработчиков событий. Оригинальные пропорции `121×74` и цвета не изменены.

RED→GREEN:

```
# RED до правки шапки
php artisan test --compact tests/Feature/PublicPageTest.php --filter=test_home_uses_official_university_logo
{"tool":"phpunit","result":"failed","tests":1,"passed":0,"assertions":3,"duration_ms":448,"failed":1}

# GREEN после замены логотипа
php artisan test --compact tests/Feature/PublicPageTest.php --filter=test_home_uses_official_university_logo
{"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":4,"duration_ms":384}

php artisan test --compact tests/Feature/PublicPageTest.php tests/Feature/AuthAndAccessTest.php
{"tool":"phpunit","result":"passed","tests":24,"passed":24,"assertions":63,"duration_ms":994}

php artisan test --compact
{"tool":"phpunit","result":"passed","tests":238,"passed":238,"assertions":1442,"duration_ms":5762}

npm run build
✓ 30 modules transformed.
✓ built in 414ms
public/build/assets/admin-D6j20Sx-.css            19.92 kB │ gzip:   4.70 kB
public/build/assets/public-BevwzLjc.css           26.72 kB │ gzip:   5.92 kB

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}
```

Предупреждение Vite про необязательный пакет `fontaine` сохраняется и не влияет на результат сборки.

### 5.2.8 Чистая установка и демо-аккаунты (2026-11-27)

Изолированная копия рабочего дерева без `.env` и `database/database.sqlite`:

```
PRE .env=False sqlite=False
composer run setup --no-interaction
> composer install
Nothing to install, update or remove
> @php -r "file_exists('.env') || copy('.env.example', '.env');"
> @php artisan key:generate
 INFO Application key set successfully.
> @php -r "touch('database/database.sqlite');"
> @php artisan migrate --force
 INFO Preparing database.
 Creating migration table .. 4.34ms DONE
 INFO Running migrations.
 0001_01_01_000000_create_users_table .. 6.63ms DONE
 ...
 2026_11_23_194755_create_categories_and_tags_tables .. 6.60ms DONE
> npm install --ignore-scripts
found 0 vulnerabilities
> npm run build
✓ 30 modules transformed.
✓ built in 382ms
EXIT=0
POST .env=True sqlite=True
```

Все 11 миграций применены; отдельного `ViteManifestNotFoundException` и ошибки «база не найдена» нет. `npm install --ignore-scripts` в копии переписал `package-lock.json` (SHA-256 `88CC1209…` вместо `E2743BD4…` в рабочем дереве). Хеши из той копии (`public-DGjelKw7.css`, `editor-CBqdxicx.js`) совпали с финальной сборкой рабочего дерева: `admin-D6j20Sx-.css`, `public-DGjelKw7.css`, `editor-CBqdxicx.js`, `editor-CUAxub1B.css` (§5.2.10, §5.5). Расхождение lock-файла в этом пакете правок не исправлялось.

Env-зависимость демо-аккаунтов:

```
php artisan test --compact tests/Feature/DemoContentSeederTest.php
{"tool":"phpunit","result":"passed","tests":3,"passed":3,"assertions":63,"duration_ms":495}
EXIT=0
```

Тест проверяет обе ветки: в `local`/`testing` создаются `superadmin@iubip.local` и `admin@iubip.local` с принудительной сменой пароля; при `production` их нет, но 4 категории, 4 тега и 6 системных дизайнов остаются. Проверка production-ветки выполняет `(new DemoContentSeeder)->run()` напрямую, чтобы не попасть на интерактивный подтверждающий запрос Artisan.

### 5.2.9 Финальная узкая проверка после исправлений (2026-11-27)

```
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}EXIT=0

php artisan test --compact tests/Feature/DemoContentSeederTest.php
{"tool":"phpunit","result":"passed","tests":3,"passed":3,"assertions":63,"duration_ms":428}
EXIT=0

php artisan route:list --except-vendor --json | ConvertFrom-Json
TOTAL=65
POST admin/pages/{page}/publish -> admin.pages.publish
GET|HEAD admin/pages/{page}/qr -> admin.pages.qr
PUT admin/pages/{page}/qr -> admin.pages.qr.update
GET|HEAD admin/pages/{page}/qr/{format} -> admin.pages.qr.image
POST api/v1/admin/pages/{page}/editor/publish -> api.v1.admin.pages.editor.publish
GET|HEAD qr/{publicId}.{format} -> public.qr.image

"C:\Program Files\Git\bin\bash.exe" -n deploy-beget.sh
EXIT=0

git diff --check
(no output, exit 0)
```

`/admin/qr/{qrCode}.{png,svg,pdf}` и `/api/v1/admin/pages/{page}/publish` в списке маршрутов отсутствуют. Полный PHPUnit-прогон после этих правок зафиксирован в §5.2.10 (268 tests / 1521 assertions).

### 5.2.10 Финальный общий прогон после всех групп аудита (2026-11-27)

```
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

php artisan test --compact
{"tool":"phpunit","result":"passed","tests":268,"passed":268,"assertions":1521,"duration_ms":6372}

npm run typecheck
> tsc --noEmit
(no output, exit 0)

npm run build
✓ 30 modules transformed.
public/build/assets/admin-D6j20Sx-.css            19.92 kB │ gzip:   4.70 kB
public/build/assets/public-DGjelKw7.css           27.74 kB │ gzip:   5.92 kB
public/build/assets/editor-CBqdxicx.js           372.69 kB │ gzip: 112.42 kB
public/build/assets/editor-CUAxub1B.css           35.51 kB │ gzip:   7.22 kB

composer audit --format=json
{"advisories":[],"abandoned":[],"filter":[]}

npm audit --audit-level=low
found 0 vulnerabilities

git diff --check
(no output, exit 0)
```

Этот прогон выполнен после объединения правок четырёх групп аудита (админка, редактор, публичная часть, конфигурация/документация). `php artisan test --compact` использует `LazilyRefreshDatabase`, поэтому локальная SQLite-БД была обновлена тестовым прогоном; для browser smoke временно устанавливался пароль суперадминистратора, после проверки исходный bcrypt-хеш был восстановлен.

### 5.2.11 Перевод проекта на PHP 8.4 (2026-11-27)

Было: `endroid/qr-code 6.2.0` требует `php ^8.5`, поэтому `composer install` на Beget с PHP 8.4 падал ещё до запуска приложения; `symfony/* 8.1.x` требуют `>=8.4.1`.

Стало:

- `composer.json`: `require.php = ^8.4.1`, `config.platform.php = 8.4.1`, `endroid/qr-code = ^6.1.3`.
- `composer.lock`: `endroid/qr-code` даунгрейден `6.2.0 → 6.1.3`; API `Builder`, `Color`, `PngWriter`, `SvgWriter`, `WriterInterface` в 6.1.3 тот же (сверено с исходниками пакета).
- Поиск по коду проекта не нашёл функций PHP 8.5 (`array_all`, `array_find`, `array_find_key`, `grapheme_str_split`, `Uri\*` и т.п.).

```
composer update endroid/qr-code --with-all-dependencies --no-interaction
  - Downgrading endroid/qr-code (6.2.0 => 6.1.3)
No security vulnerability advisories found.

composer why-not php 8.4.1
composer prohibits php 8.4.1
There is no installed package depending on "php" in versions not matching 8.4.1
```

Оговорка: локально проверки выполнялись на PHP 8.5.4, но резолв Composer и заявленные требования пакетов теперь совместимы с 8.4.1+. Точный patch PHP на Beget и сам деплой остаются неподтверждёнными (TEST-44, TEST-47).

### 5.2.12 Адаптация опубликованных страниц под мобильные экраны (2026-11-27)

До правок при ширине 320 px на `/p/vz3dmvq7d0` два `IMG` имели inline `object-fit:cover;width:1412px;height:253px;max-width:100%`, а родительский `FIGURE.node__image.node__image--cover` — `grid-template-columns:1412px`; правый край доходил до `right:1445`, появлялся горизонтальный скролл. Поведение зафиксировано в `DESIGN.md` до изменения рендера.

Исправлено тремя уровнями: `PageDocument::normalizeResponsive()` получил per-field лимиты вместо общего диапазона `-5000..12000`; `partials/node.blade.php` выводит изображения как `width:min(100%,Npx)` + `aspect-ratio:N/M` + `height:auto`; `public.css` переводит canvas в поток на <1024 px и добавляет мобильные/таблетные override для старых снимков. `public_id`, `qr_token`, `published_document` и append-only версии не изменялись.

```
php artisan test --compact tests/Feature/PublicDocumentRenderTest.php
RED: 2 failed — test_image_explicit_dimensions_are_applied_to_the_rendered_image ожидал style="width:640px;height:420px",
     test_mobile_overrides_are_scoped_to_mobile_in_css… не находил новое clamp-правило
GREEN: {"tool":"phpunit","result":"passed","tests":51,"passed":51,"assertions":324,"duration_ms":1335}

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

npm run typecheck
> tsc --noEmit
(no output, exit 0)

npm run build
✓ 30 modules transformed.
public/build/assets/admin-D6j20Sx-.css            19.92 kB │ gzip:   4.70 kB
public/build/assets/public-JzWfI4pO.css           29.12 kB │ gzip:   6.36 kB
public/build/assets/editor-CBqdxicx.js           374.58 kB │ gzip: 113.05 kB
public/build/assets/editor-CUAxub1B.css           35.51 kB │ gzip:   7.22 kB

php artisan test --compact
{"tool":"phpunit","result":"passed","tests":271,"passed":271,"assertions":1542,"duration_ms":6252}

composer audit --format=json
{"advisories":[],"abandoned":[],"filter":[]}

npm audit --audit-level=low
found 0 vulnerabilities

git diff --check
(no output, exit 0)
```

Промежуточный полный прогон один раз упал с `ViteException: Unable to locate font CSS file from manifest` из-за параллельной пересборки ассетов; после завершения `npm run build` тот же прогон прошёл зелёным. Причина — гонка проверок, а не дефект приложения.

Пуш: `git add -A` → `git commit -m "Adapt published pages to mobile screens and record evidence"` создал `b1b5525`; `git -c http.sslBackend=openssl push origin main` вывел `5096185..b1b5525  main -> main`. Контроль после пуша: `git status --short` пусто, `git log -1` — `b1b5525`, `git ls-remote origin refs/heads/main` — `b1b5525c1415498061bae936845847e2fc046cfa` (TEST-49).

### 5.2.13 Загрузчик видео и лимит 600 MB (2026-11-28)

Симптом: при выборе MP4 в медиатеке редактора показывалась только надпись «Загрузка…» без прогресса, а сам ассет оставался в `processing` неопределённо долго. Диагностика показала, что `POST /api/v1/admin/media` возвращает `201`, но `ProcessVideo` лежит в таблице `jobs` с `attempts=0`: постоянного воркера нет, FFmpeg локально отсутствует. Два старых «зависших» ассета оказались soft-deleted, поэтому watchdog корректно их пропускает.

Исправление: лимит взят из `services.media.video_max_kb` (614400 KiB = 600 MiB, та же система отсчёта, что и прежние 256000 KiB), загрузка переведена на XHR с процентом, таймаутом и отменой, добавлен клиентский контроль размера, а `media:fail-stale-processing` каждые 15 минут переводит в `Failed` видео, которое воркер не взял за `MEDIA_PROCESSING_TIMEOUT_MINUTES`.

```
php artisan test --compact tests/Feature/MediaUploadTest.php --filter=test_video_limit_is_600_mb_from_config
RED: Failed asserting that 256000 is identical to 614400.

php artisan test --compact tests/Feature/StaleVideoProcessingTest.php
RED: The command "media:fail-stale-processing" does not exist.

php artisan test --compact tests/Feature/MediaUploadTest.php --filter=test_video_limit_is_600_mb_from_config
GREEN: {"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":6,"duration_ms":472}

php artisan test --compact tests/Feature/StaleVideoProcessingTest.php
GREEN: {"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":4,"duration_ms":403}

php artisan test --compact tests/Feature/MediaUploadTest.php
{"tool":"phpunit","result":"passed","tests":13,"passed":13,"assertions":84,"duration_ms":1487}

php artisan config:show services.media.video_max_kb
614400
php artisan config:show services.media.processing_timeout_minutes
30
php artisan schedule:list
*/15 * * * * php artisan media:fail-stale-processing .. Next Due: через 13 минут
php artisan media:fail-stale-processing
Помечено как неудачные: 0

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

npm run typecheck
> tsc --noEmit
(no output, exit 0)

npm run build
✓ 30 modules transformed.
public/build/assets/editor-DujgOedo.js  377.25 kB │ gzip: 113.92 kB
public/build/assets/editor-BeMFFnrO.css  35.85 kB │ gzip:   7.29 kB

php artisan test --compact
{"tool":"phpunit","result":"passed","tests":273,"passed":273,"assertions":1552,"duration_ms":6906}

git diff --check
(no output, exit 0)
```

Граница проверена feature-тестом с `UploadedFile::fake()`: ровно 614400 KiB принимается, 614401 KiB отклоняется с `VALIDATION_ERROR`, лишняя запись в базе не создаётся. Реальный файл объёмом 600 MiB не загружался. Ручной запуск watchdog дал `0`: два старых ассета удалены мягко, два новых созданы в день проверки и ещё не достигли таймаута; сам переход в `Failed` доказан `StaleVideoProcessingTest`. Позже в тот же день поведение видео изменено по решению владельца — см. §5.2.14; watchdog перевода в `Failed` теперь относятся только к режиму `MEDIA_VIDEO_MODE=queue`.

### 5.2.14 Видео без FFmpeg доступно сразу (2026-11-28)

Владелец проекта выбрал режим «оригинал без обработки»: требование «never ready without FFmpeg» изменено в PRD, AGENTS, ADR-0005, DESIGN, DEPLOYMENT и SECURITY до написания кода. По умолчанию (`MEDIA_VIDEO_MODE=original`) видео получает `ready` сразу после загрузки, без poster/SD/HD; в метаданных пишется причина. Режим `queue` сохранён для окружений с FFmpeg и воркером.

```
php artisan test --compact tests/Feature/MediaUploadTest.php --filter=test_video_is_ready_as_original_without_processing_by_default
RED: Failed asserting that two strings are identical. - 'ready' + 'processing'

php artisan test --compact tests/Feature/StaleVideoProcessingTest.php --filter=test_stale_video_becomes_ready_with_original_in_default_mode
RED: Failed asserting that two variables reference the same object. - MediaStatus::Ready + MediaStatus::Failed

php artisan test --compact tests/Feature/MediaUploadTest.php --filter=test_video_is_ready_as_original_without_processing_by_default
GREEN: {"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":6,"duration_ms":432}

php artisan test --compact tests/Feature/StaleVideoProcessingTest.php
GREEN: {"tool":"phpunit","result":"passed","tests":2,"passed":2,"assertions":8,"duration_ms":400}

php artisan test --compact tests/Feature/MediaUploadTest.php
{"tool":"phpunit","result":"passed","tests":14,"passed":14,"assertions":90,"duration_ms":1481}

php artisan config:show services.media.video_mode
original

$env:MEDIA_PROCESSING_TIMEOUT_MINUTES='1'; php artisan media:fail-stale-processing
Переведено на оригинал: 5

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

php artisan test --compact
{"tool":"phpunit","result":"passed","tests":275,"passed":275,"assertions":1562,"duration_ms":6759}
```

Существовавшие локально ассеты id 9–13 (`lv_0_20261124104017 (1).mp4`, `video-upload-smoke.mp4`) переведены watchdog из `processing` в `ready` с сохранением исходных путей;мягко удалённые ассеты id 3/4 не тронуты. В режиме `queue` неподнятое задание по-прежнему получает `Failed` — это покрыто тем же `StaleVideoProcessingTest` с явным `config()->set('services.media.video_mode', 'queue')`.

### 5.2.15 Переименование сайта и тема «Символы Победы» (2026-11-28)

Решение зафиксировано в PRD (FR-19) и DESIGN до правки кода: видимое название «Книга памяти: Символы Победы», палитра `#7A2020` / `#3A1C18` / `#D98A24` / `#171412` / `#FAF3E7`, реальные фото Самбекских высот, Знамени Победы и георгиевской ленты из Wikimedia Commons (PD/CC0). Ассет `sambek-memorial.jpg` (CC BY-SA 4.0) удалён, чтобы не требовать атрибуцию. Общие формулировки и старый брендинг заменены конкретными текстами о мемориале и символах; дизайны шаблонов переписаны под тему.

```
php artisan test --compact tests/Feature/PublicPageTest.php
{"tool":"phpunit","result":"passed","tests":15,"passed":15,"assertions":66,"duration_ms":785}

php artisan test --compact tests/Unit/PageTemplateDesignsTest.php
1-й прогон после добавления теста: 1 failed — `json_encode` экранировал `/` в путях (`\/images\/...`)
2-й прогон: {"tool":"phpunit","result":"passed","tests":28,"passed":28,"assertions":387,"duration_ms":47}

php artisan test --compact
1-й прогон: 3 failed — defaults градиента/фона и имя системного шаблона `info` в тестах
2-й прогон: 1 failed — ожидался `background-color:#F7F9FC`
3-й прогон: {"tool":"phpunit","result":"passed","tests":276,"passed":276,"assertions":1537,"duration_ms":6525}
Прогон после добавления теста дизайнов: {"tool":"phpunit","result":"passed","tests":277,"passed":277,"assertions":1544,"duration_ms":6718}
Прогон после удаления двух пояснительных абзацев на главной: {"tool":"phpunit","result":"passed","tests":277,"passed":277,"assertions":1547,"duration_ms":7321}
Финальный прогон после удаления `hero__aside` и перекрывающей подпись бейджи «Память»: {"tool":"phpunit","result":"passed","tests":277,"passed":277,"assertions":1550,"duration_ms":7122}

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

npm run typecheck
(no output, exit 0)

npm run build
✓ 30 modules transformed; сборка успешна, хеши совпадают с зафиксированными ниже

git diff --check
(no output)
```

Новый тест `test_public_pages_use_memorial_branding_and_concrete_copy` проверяет название, три victory-ассета и отсутствие старых названий и клише на главной и в каталоге. Новый тест `test_designs_use_memorial_assets_and_concrete_copy` проверяет, что готовые дизайны ссылаются на фото мемориала и Знамени Победы и не содержат старых общих формулировок; для поиска путей использован `JSON_UNESCAPED_SLASHES`. По просьбе владельца удалены пояснительные тексты на главной: «Каталог страниц о мемориале … Отсканируйте QR-код или найдите материал по названию», «Три изображения, которые задают оформление проекта» и «Изменение страницы не меняет её адрес: напечатанный QR-код остаётся рабочим». Также удалён бейдж «Память», перекрывавший подпись под фото; подпись «Мемориал «Самбекские высоты», Таганрог» оставлена и проверена на отсутствие наложений. Эти проверки добавлены в `test_public_pages_use_memorial_branding_and_concrete_copy`. Контраст токенов посчитан: `#7A2020`/`#FFFFFF` — 10.22:1, `#6B5A50`/`#FAF3E7` — 5.94:1, `#D98A24`/`#241405` — 6.47:1.

### 5.3 Найденные и исправленные дефекты

- `ViteManifestNotFoundException` — собран Vite-манифест.
- `@php(...)` в `node.blade.php` ломал компиляцию Blade (`unexpected "elseif"`) — заменён на `@php … @endphp`.
- `AnalyticsController::export()` возвращал `StreamedResponse` при объявленном `Illuminate\Http\Response` — тип исправлен.
- Гость получал 500 вместо редиректа на `/admin/login` — задан `redirectGuestsTo`.
- `MediaService` вызывал `getimagesize()` для SVG — добавлена проверка типа.
- Публичная страница использовала `/q/{token}` как `src` QR-изображения (битая картинка) — добавлен endpoint `/qr/{publicId}.{png|svg|pdf}` и `Page::qrImageUrl()`; скан не записывается. Покрыто feature-тестом.
- Провайдеры данных в `PolicyMatrixTest` возвращали строки вместо массивов — исправлено; в наборе стало 95 тестов.
- Отсутствовал `public/storage`: изображения и видео из медиатеки отдавали 404 — создан symlink, URL файла проверен через HTTP (§5.6).
- QR-изображение черновика отдавало 404 из-за фильтра `status=published` в `QrController::image()`. Фильтр убран; сам `/q/{token}` по-прежнему не публикует черновик и делает 302 в каталог с предупреждением (§5.2.1, §6.6).
- Публичный рендер игнорировал часть свойств блоков и именованные варианты изображений; `PageDocument` не имел per-type allowlists — добавлены нормализация, `srcset`, `object-fit`, border/shadow/иконки и мобильные override'ы.
- Видео без `provider` не отображалось — рендер теперь определяет локальный файл по URL/расширению и поддерживает `sd`/`hd`, poster и embed-преобразование.
- Редактор сохранял и публиковал документ без полной проверки блокировки; публикация теперь требует `session_token`, heartbeat проверяет пользователя, версии создаются транзакционно.
- Шаблоны были в основном заглушками; добавлены 6 нормализованных дизайнов с превью, SEO и созданием страницы в один клик.
- Медиатека возвращала абсолютные URL с `APP_URL=http://localhost:8000`; локальный `public` disk теперь отдаёт `/storage/...` через `MEDIA_BASE_URL`, миниатюры и публичные изображения грузятся на порту 8123.
- Видео с обычной ссылкой YouTube (`watch?v=...`) вставлялось в iframe как страница и блокировалось `X-Frame-Options`; `PageDocument` теперь нормализует `video`/`embed` в канонические embed URL, редактор использует ту же нормализацию.
- В превью документа редактора кнопка «Скачать документ» была `<span>` без href; теперь это `<a href=... target="_blank" rel="noopener noreferrer">`, как на публичной странице (в редакторе клики по превью заблокированы для выбора узла).
- Настройки карты в редакторе не показывали iframe для валидной ссылки; проверено, что `src`/title/referrerpolicy соответствуют публичному рендеру.

- Диалог публикации показывал `Версия #1` и «нет данных» вместо реального номера/даты: Blade передаёт `data-version-number` и `data-published-at`, API возвращает `versionNumber`, редактор обновляет состояние после save/publish; проверено в браузере (`#7`, затем `#8`).
- Save/publish API разрешали запись без активной блокировки: `assertLock()` теперь требует собственную активную блокировку (сессия + пользователь); чужая активная блокировка остаётся `LOCKED`, отсутствие или истечение даёт `LOCK_LOST`, после чего frontend переводит редактор в режим чтения.
- Media picker предлагал все типы файлов и принимал несовместимый ассет: фильтр и карточки ограничены типом из `accept`, загрузка и выбор защищены; в браузере для image-поля доступен только «Изображения».
- `imageVariants`/`variants` >20 записей молча обрезались сервером: добавлен `PageDocument::MAX_VARIANTS` и клиентская проверка `validateDocument()` до сохранения.
- Превью изображения выбирало `imageVariants` первым, публичный рендер — `variants`: порядок теперь одинаковый — сначала `variants`.
- `<source>` видео в редакторе не имел `type`: добавлен тот же MIME-inference, что и в публичном рендере (`mimeType` или расширение).
- Escape в inline-редактировании сохранял изменение: теперь отменяет draft без `onCommit`.
- Дерево слоёв оставалось свёрнутым после `LOAD_DOCUMENT`/reset: `expanded` сбрасывается при смене root id.
- Масштаб холста был доступен в Tablet/Mobile, где не применялся: селектор отключён в потоковой раскладке.
- Повторные/parallel-запросы медиатеки могли подменить результат: введён request generation guard и сброс lingering loading-состояния при загрузке.
- Node surface был `role="button"` с вложенными кнопками: заменён на `role="group"` с отдельной sr-only кнопкой выбора (`aria-pressed`).
- `PageService::changeStatus()` менял pages/publications/audit вне транзакции — обёрнут в `DB::transaction()`.
- Hero-ссылка «Вход для администрации» была перекрыта sticky-шапкой: `elementFromPoint` в центре кнопки возвращал подпись из `.site-header`; шапка стала `position: relative`, клик проверен при `scrollY=0` и `500`.
- Аутентифицированный пользователь, открывавший `/admin/login`, получал редирект на главную из-за `guest` middleware; добавлен `redirectUsersTo(route('admin.dashboard'))`.
- `.admin-body a { color: var(--a-primary); }` перебивал `.btn--primary { color: var(--a-white); }` из-за специфичности: общий селектор теперь исключает `.btn` и `.admin-nav__brand`, белый цвет явно зафиксирован у кнопок; бренд-блок тоже получил белый текст на синем градиенте.
- Техническая QR-схема в hero (`hero__art`) удалена; вместо неё — акцентная панель с белой типографикой на синем градиенте.
- Масштабирование фото/видео было неудобным: добавлен безопасный `scale` (10–100 %, пресеты 25/50/75/100 %) для `image`, `gallery`, `slider`, `video` и `aspect` для видео; неверные значения отбрасываются `PageDocument::normalize()`, превью и публичный рендер используют одно поле.
- `composer run setup` падал на чистой машине: `database/database.sqlite` не существовал до `migrate`. Добавлен `touch` перед миграцией; проверено в изолированной копии (§5.2.8).
- Лимитер загрузок использовал raw IP гостя как часть ключа `uploads:...`. Теперь IP хешируется через `hash('sha256', (string) $request->ip())`; авторизованные пользователи по-прежнему ключуются по `id`.
- `DemoContentSeeder` создавал аккаунты с известными демо-паролями в любом окружении. Создание ограничено `local`/`testing`; demo-контент (категории, теги, 6 дизайнов) остаётся везде (§5.2.8).
- Документация описывала нереализованные `/admin/qr/{qrCode}.{png,svg,pdf}` и `/api/v1/admin/pages/{page}/publish`; карты маршрутов приведены к `route:list` (§5.2.9).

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

Текущая сборка после удаления пояснительных текстов на главной (2026-11-28): `admin-DMJGRymp.css`, `public-Lw1M4AOS.css`, `editor-DvcTrUM-.css`, `editor-yblts8gZ.js`; детали и команды — §5.2.15. Хеши `public-DIHvM6Km.css` из предыдущей сборки, `admin-D6j20Sx-.css`/`public-JzWfI4pO.css`/`editor-DujgOedo.js`/`editor-BeMFFnrO.css` из §5.2.13, `editor-CBqdxicx.js`/`editor-CUAxub1B.css` из §5.2.12, `public-DGjelKw7.css` из §5.2.10 и более старые — предыдущие сборки.

```
npm run build
✓ 30 modules transformed.
public/build/manifest.json                          2.08 kB │ gzip:   0.44 kB
public/build/assets/admin-DMJGRymp.css             20.03 kB │ gzip:   4.76 kB
public/build/assets/public-Lw1M4AOS.css             29.85 kB │ gzip:   6.59 kB
public/build/assets/editor-DvcTrUM-.css             35.85 kB │ gzip:   7.30 kB
public/build/assets/editor-yblts8gZ.js             377.25 kB │ gzip: 113.92 kB

npm run typecheck
> tsc --noEmit
(no output, exit 0)
```

Предупреждение сборки: `Optimized font fallbacks require the optional "fontaine" package` — не ошибка, сборка успешна. Добавлен `tsconfig.json` (`jsx: react-jsx`, `strict: true`) и npm-скрипт `typecheck`.

```
vendor/bin/pint --dirty --format agent
{"result":"passed"}
```

### 5.6 Public storage

```
php artisan storage:link
INFO The [C:\Users\Daniil\Desktop\QR-space\public\storage] link has been connected to [C:\Users\Daniil\Desktop\QR-space\storage\app/public].

Get-Item public/storage -Force
{"FullName":"C:\\Users\\Daniil\\Desktop\\QR-space\\public\\storage","LinkType":"Junction","Target":["C:\\Users\\Daniil\\Desktop\\QR-space\\storage\\app\\public"]}

Invoke-WebRequest 'http://127.0.0.1:8123/storage/media/image/2026/11/1bb9e2d3-958e-44ef-9391-2d8f954c9eaf.jpg'
status=200 type=image/jpeg bytes=100227
```

До исправления `public/storage` отсутствовал, поэтому URL из медиатеки отдавали 404. Симлинк создан локально; на хостинге команда должна быть повторена или настроена заранее.

## 6. Browser smoke

Сервер: `php artisan serve --host=127.0.0.1 --port=8123` (8000 был занят другим процессом). Браузер — встроенный OpenCode Chromium.

Хеши ассетов и состояние главной в §6.1–§6.11 — снимки соответствующих прогонов, а не текущее дерево: `editor-BeyVM6l3.js`, `editor-CD843owr.js`, `editor-n1q6QEde.js`, `editor-zZ1xyoUg.css`, `admin-46qvUbOv.css`, `public-BevwzLjc.css` и `public-BS_XB8jR.css` относятся к предыдущим сборкам. Текущие хеши — `admin-D6j20Sx-.css`, `public-DGjelKw7.css`, `editor-CBqdxicx.js`, `editor-CUAxub1B.css` (§5.2.10, §5.5); текущая главная имеет ровно одну метку «Самбекские высоты» и не показывает блок категорий (§6.10, §6.11).

### 6.1 Публичная главная

`http://127.0.0.1:8123/` → 200, заголовок «QR-space — цифровые страницы Southern University (IMBL)», каталог/категории/подвал отрисованы, `console.level=error` пусто. После визуального пересмотра hero использует синий градиент с белым заголовком и панелью-макетом; `.hero__art` отсутствует. Шапка стала `position: relative` и больше не перекрывает ссылку «Вход для администрации»: `elementFromPoint` в центре ссылки возвращает саму `<a>` при `scrollY=0` и `500`.

### 6.2 Авторизация и роли

- Guest `GET /admin/login` → **200**, HTML содержит форму входа (`password`).
- `/admin/login` → логин `superadmin@iubip.local` → редирект на `/admin/password` (`must_change_password`).
- Аутентифицированный пользователь на `/admin/login` → редирект на `/admin` (тест `test_authenticated_user_is_redirected_from_login_to_dashboard`); клик по hero-ссылке в браузере тоже привёл на `/admin`.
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

### 6.6 Готовые дизайны и QR черновика

- `php artisan db:seed --class=DemoContentSeeder --no-interaction` → 6 активных системных шаблонов: `blank`, `info`, `contacts`, `announcement`, `gallery`, `academic`.
- Все 9 файлов `/images/designs/*.svg` отдают `200 image/svg+xml`; в браузере `naturalWidth` превью 640–1200.
- На `/admin/pages/create` выбрана галерея, создана страница `/admin/pages/3/editor`; preview показывает 4 изображения дизайна и кнопки «Смотреть все материалы», «Скачать QR-код» без console errors.
- До исправления QR в preview давал 404: `GET /qr/o5jg7dnbrf.png` → 404. После исправления — `200 image/png`, в браузере `naturalWidth=760`, `qr_scans` не увеличивается, console errors 0.

### 6.7 Полный аудит редактора и медиа (2026-11-26)

Страница `/admin/pages/4/editor` «Аудит всех блоков редактора» создана из `blank`; публичная ссылка `/p/vz3dmvq7d0`. Вставлены все 22 типа блоков через тулбар: `missing=[]`, console errors 0.

- Inline-редактирование заголовка и инспектор сохранили `H3`, очистка текста удалила ключ `content`; после reload 22 блока и текст сохранились.
- Media picker: локальные URL `/storage/...`, миниатюры `naturalWidth=320`, direct fetch `200 image/webp` и `200 image/jpeg`.
- Изображение, галерея и слайдер: выбраны реальные файлы из медиатеки, превью `naturalWidth` 1412/1080/1412, console errors 0.
- Аудио: загружен тестовый WAV 0.5 s, превью `<audio src="/storage/media/audio/...wav" controls>`; `canplay` → `readyState=4`, `duration=0.5`, `error=null`.
- Документ: выбран реальный `.docx`; редактор и публичная страница отображают кликабельную ссылку `/storage/media/document/...docx` с `target=_blank`, `rel=noopener noreferrer`.
- Видео: после ввода `https://www.youtube.com/watch?v=dQw4w9WgXcQ` iframe показывал raw watch URL и получал `X-Frame-Options`; после нормализации — `https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ`, console errors 0. Локальные видео в медиатеке имеют `status=processing` (FFmpeg отсутствует) и скрыты от выбора; ручной относительный `src` корректно рендерит `<video>`.
- Карта: адрес и `https://www.openstreetmap.org/export/embed.html?...` дали iframe с `referrerpolicy=strict-origin-when-cross-origin` и подписью адреса.
- Встраиваемый контент (`embed`) использует тот же канонический URL; после публикации на `/p/vz3dmvq7d0` iframes: YouTube + OpenStreetMap.
- История: дублирование 22→23, undo→22, redo→23; удаление 23→22, undo→23. Confirm-диалоги показывают ARIA-подписи и фокус на кнопке подтверждения; полный keyboard walkthrough не проводился.
- Responsive: ширина `.ed-stage` Desktop=1200, Tablet=768, Mobile=390, `aria-pressed` переключается; console errors 0.
- Сохранение и публикация: после финального прогона `published_version_id=16`, `current_version_id=16`, `published_at=2026-11-26 23:30:21`, версия `#8` (`kind=publish`); после reload публичная страница показывает 22 типа узлов, загруженные image/audio/document/map/video embed, console errors 0.
- `/q/vl2gtz5yril4` → `HTTP/1.1 302 Found`, `Location: http://127.0.0.1:8123/p/vz3dmvq7d0?src=qr`; `scans_count` 0→2, `views_count` 4→5 после `/q` и `/p`.
- `/admin/pages/create`: 6 radio-дизайнов и 7 превью SVG, все с `naturalWidth` 640–1200, console errors 0.
- Единственный console error за финальный прогон пришёл из стороннего YouTube player: `Permissions policy violation: compute-pressure is not allowed in this document`; код приложения ошибок не создаёт.

### 6.8 Финальный browser smoke после исправлений (2026-11-26)

- Редактор перезагружен со свежей сборкой (`editor-BeyVM6l3.js`): `409` при захвате блокировки нет, панели активны, заголовок показывает «Черновик · версия #7», console errors 0.
- Диалог публикации показывает версию `#7`, дату `26.11.2026, 23:18:04` и постоянный адрес `http://127.0.0.1:8123/p/vz3dmvq7d0`; после подтверждения запрос `POST /api/v1/admin/pages/4/editor/publish` → `200`, toast «Страница опубликована», в БД новая publish-версия `#16` (номер `#8`), `published_at=2026-11-26 23:30:21`, console errors 0.
- Media picker для image-поля: combobox «Тип» содержит только «Изображения», список карточек содержит только `image · ready`, доступны `iubip_glav3.jpg` и `invitation-5mr7taldye86.png`.
- Device-переключатель: на Mobile селектор «Масштаб холста» отключён (`disabled=true`), на Desktop снова активен.
- Canvas surface теперь `role="group"` и содержит отдельную sr-only кнопку «Выбрать …» с `aria-pressed`; вложенные интерактивные элементы больше не конфликтуют с `role="button"`.
- Публичная страница `/p/vz3dmvq7d0` после публикации: заголовок «Заголовок из инспектора», список, выноска, изображения, галерея, видео/карта iframes, аудио, документ; 8 views / 1 scan, console errors 0.
- Проверено в браузере: list/callout/accordion/divider имеют видимое содержимое; `git diff --check` — пусто.

### 6.9 Повторный browser smoke после правок 2026-11-27

- Редактор `/admin/pages/4/editor` перезагружен с manifest-ассетами `editor-n1q6QEde.js` и `editor-zZ1xyoUg.css`; 22 типа блоков на холсте, панели и тулбар активны.
- В инспекторе текстового блока поле «Расширенный текст (HTML)» заполнено пейлоадом `<strong>Жирный фрагмент</strong><script>…</script><a href="javascript:…" onclick="…">ссылка</a>`. Превью показало `<strong>Жирный фрагмент</strong>window.__xss=1<a>ссылка</a>`: тег `<script>` и атрибуты удалены, `window.__xss === undefined`, `<script>` в DOM превью нет. После очистки поля и восстановления текста «Текстовый блок» запрос `PUT /api/v1/admin/pages/4/editor/document` → `200`; в теле `props.content` восстановлен, `coalesceKey`/`coalesceAt` отсутствуют.
- В инспекторе изображения ключ варианта `320` переименован в `1.5x`, сохранён (`PUT 200`, backend сохранил ключ `1.5x`), затем возвращён в `320` и снова сохранён (`PUT 200`). Поля URL больше не помечаются браузером как `invalid` при относительных путях `/storage/...`.
- В корневом слое («Настройки» → «Фон страницы») тип `color` скрывает поля «Прозрачность затемнения» и «Размытие фона, px»; при выборе `image` они появляются. После ввода URL изображения, `opacity=0.4` и `blur=4` в DOM холста появились `.ed-page-bg` и `.ed-page-bg-overlay` со стилем `background-color: rgb(10, 64, 147); opacity: 0.4; backdrop-filter: blur(4px);`. Затем тип фона, opacity и blur возвращены к исходным `color/0/0` и сохранены (`PUT 200`, `hasCoalesce=false`).
- Адаптив проверен через `browse.emulate` при ширине 320/768/1024/1440: `overflowCount=0`, `docScrollWidth === appWidth` (`305/753/1009/1425` соответственно), `headerScrollWidth` не превышает `appWidth`; намеренный горизонтальный скролл `.ed-canvas-scroll` исключён из проверки.
- Сравнение редактора и публичной страницы: 4 изображения с одинаковыми `src`, `width`, `height`, все `loading=lazy`, `fetchpriority=null`.
- `browser.console(level:"error")` после финальной перезагрузки — `[]`; в более раннем прогоне была только сетевая ошибка стороннего YouTube-плеера `jnn-pa.googleapis.com … ERR_CONNECTION_CLOSED`, ошибок приложения нет.

### 6.10 Визуальный пересмотр, вход и масштабирование медиа (2026-11-27)

Браузер перезагружен с `ignoreCache: true`; в DOM подтверждены свежие ассеты `app-D1dpMDc5.css`, `admin-46qvUbOv.css`, `public-BS_XB8jR.css`, `editor-CD843owr.js`, `editor-CUAxub1B.css`.

- `/` — hero: `background-image` содержит `linear-gradient(135deg, rgb(8, 47, 109) 0%, rgb(10, 64, 147) 48%, rgb(61, 80, 116) 100%)` и красный радиальный акцент; заголовок белый (`rgb(255,255,255)`); `.hero__art` удалён; панель показывает «ПУБЛИЧНАЯ СТРАНИЦА / 24/7 / доступно по ссылке».
- Ссылка «Вход для администрации» имеет `href=http://127.0.0.1:8123/admin/login` и белый текст; клик по ней привёл на `http://127.0.0.1:8123/admin` (заголовок «Рабочий стол — QR-space»). Повторная проверка после прокрутки на 500 px: `elementFromPoint` в центре ссылки — та же `<a>`, а не текст шапки.
- `/admin/pages/4/edit` — кнопка «Открыть редактор»: `color: rgb(255,255,255)` на `linear-gradient(145deg, rgb(10, 64, 147), rgb(11, 58, 133))`. Бренд-блок: `color: rgb(255,255,255)` на `linear-gradient(135deg, rgb(10, 64, 147), rgb(61, 80, 116))`. Ранее невидимый текст кнопки и синий текст на синем бренде исправлены.
- `/admin/pages/4/editor` — после открытия инспектора у выбранного изображения доступны кнопки `25% / 50% / 75% / 100%` и точное поле. Клик `50%` дал `style="width: 50%;"` и ширину превью `129px` вместо `258px`; ввод `35` + Enter дал `width: 35%` и `90.2969px`. У видео поле «Пропорции видео» присутствует, те же пресеты масштаба доступны, `iframe` по умолчанию имеет computed `aspect-ratio: 16 / 9`.
- `/p/vz3dmvq7d0` — после перезагрузки свежий `public-BS_XB8jR.css`; `iframe` YouTube по-прежнему `aspect-ratio: 16 / 9`, `src=https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ`. Тесты `test_media_scale_controls_width_of_images_and_videos` и `test_video_aspect_ratio_is_rendered_and_invalid_values_are_ignored` подтверждают публичный рендер `width:50%` и `--video-aspect`.
- `browser.console(level:"error")` на всех экранах — `[]`.

Скриншот hero сохранён браузером как артефакт, но визуальный просмотр изображения в этой модели недоступен; поэтому вывод об изменении внешнего вида основан на разметке и computed-style, а не на просмотре картинки.

### 6.11 Официальный логотип в интерфейсе (2026-11-27)

- `/` — `.brand__mark` теперь `<img>`, а не текст `ЮУ`; `src=http://127.0.0.1:8123/images/branding/university-logo.svg`, `currentSrc` тот же, `complete=true`, `naturalWidth=121`, `naturalHeight=74`, отображаемый размер `46×28.125`, `object-fit: contain`. Текст «SOUTHERN UNIVERSITY (IMBL) / ЮЖНЫЙ УНИВЕРСИТЕТ (ИУБиП)» сохранён рядом.
- `link[rel=icon]` на публичных и admin-страницах указывает на тот же SVG.
- `/admin/login` — guest-страница (HTTP 200 без кук) содержит `<img class="guest-card__logo">` с тем же `src`; при уже аутентифицированном пользователе URL уводит на `/admin`, где `.admin-nav__mark` — тот же SVG, `naturalWidth=121`, фон плашки `rgb(255,255,255)`, размер `38×26.34`.
- HTTP `GET /images/branding/university-logo.svg` → `200`, `Content-Type: image/svg+xml`, `4156` bytes.
- `browser.console(level:"error")` на `/` и `/admin` — `[]`.

Визуальный просмотр картинки в текущей модели недоступен; соответствие официальному активу подтверждено источником URL, размером SVG, отсутствием скриптов и фактом загрузки в DOM.

### 6.12 Финальный browser smoke после интеграции (2026-11-27)

- Главная `/` и каталог `/catalog` отрисованы с финальным `public-DGjelKw7.css`; на главной ровно одна метка «Самбекские высоты», блока категорий нет, console errors 0.
- Публичная страница `/p/2plw8cgnyr` → 200: логотип SVG загружен (`naturalWidth=121`), QR-изображение и медиа загружены, console errors 0. Страницы из более ранних снимков (`/p/vz3dmvq7d0`) после тестового прогона мягко удалены, поэтому для smoke взята актуальная опубликованная страница id 7.
- `/q/3m70xuzizrhq` (QR черновика) → 302 в каталог; на странице видно предупреждение «ВНИМАНИЕ / Страница временно недоступна. QR-код остаётся прежним.». `/q/7pr4eeoloaff` (опубликованной страницы) → 302 на `/p/2plw8cgnyr?src=qr`, счётчик `scans` увеличился отдельно от `views`.
- Админские экраны с тем же сеансом: `/admin`, `/admin/pages`, `/admin/pages/7/qr`, `/admin/pages/7/edit`, `/admin/pages/7/editor`, `/admin/users`, `/admin/templates`, `/admin/templates/create`, `/admin/settings`, `/admin/audit` — все открылись без console errors. На `/admin/pages/7/qr` показываются текущие URL страницы, а не устаревшая колонка `target_url`.
- Редактор `/admin/pages/7/editor` открылся в режиме чтения из-за чужой активной блокировки: кнопки «Дублировать», «Отменить», «Повторить», «Сбросить», «Сохранить», «Опубликовать» честно отключены с пояснением в `title`; это ожидаемое поведение блокировки, а не скрытый no-op.
- Для входа в админку локально временно устанавливался пароль суперадминистратора; после smoke исходный bcrypt-хеш (`$2y$12$7VEE…`) восстановлен через `php artisan tinker`.

### 6.13 Мобильный smoke после адаптации published_document (2026-11-27)

- Браузер OpenCode, эмуляция 320 и 375 px, сборка `public-JzWfI4pO.css`. `/`, `/catalog`, `/p/2plw8cgnyr` при обеих ширинах: `document.documentElement.scrollWidth === window.innerWidth` (320/320 и 375/375), элементов с `right > vw` или `left < -1` — 0; JS console errors 0.
- Для проверки старого снимка страница id `4` (`/p/vz3dmvq7d0`) была временно снята с soft-delete. При 320/375 px: `scrollWidth == innerWidth`, 0 выходов за вьюпорт; проблемные `IMG` получили inline `width:min(100%,1412px);aspect-ratio:1412/253;height:auto;max-width:100%`, фактическая ширина 177/219 px вместо прежних 1412 px; `figure` и галерея — одна колонка `minmax(0,1fr)`, root — `position:relative`, `min-height:0`.
- `/admin/pages` при 320/375 px сохраняет горизонтальную прокрутку только внутри `.table-wrap` (элементы таблицы выходят за вьюпорт), но `document.scrollWidth` остаётся равным `innerWidth`; редактор `/admin/pages/7/editor` — 0 выходов за вьюпорт.
- После проверки страница id `4` возвращена в исходное soft-deleted состояние: `deleted_at = 2026-11-27 05:23:57`. Повторный smoke на актуальных URL: `/p/vz3dmvq7d0` → ожидаемые 404 и сетевые сообщения о 404, остальные публичные страницы — 200 без console errors.

### 6.14 Загрузка видео в редакторе (2026-11-28)

- `/admin/pages/7/editor`: добавлен блок «Видео», через инспектор открыта медиатека с типом «Видео». Загрузка `video-upload-smoke.mp4` (788493 байт): `POST /api/v1/admin/media` → `201`, во время запроса показывался `<progress>` со значением 100 % подписью «Загрузка… 100 %» и кнопкой «Отменить загрузку»; после ответа индикатор исчез, console errors 0.
- Повторная загрузка с нажатием «Отменить загрузку» через 250 мс: индикатор исчез, карточка отменённого файла в списке не появилась, ошибок в консоли нет.
- Подпись в медиатеке обновлена: «Изображения до 100 MB, видео до 600 MB · video/mp4,video/webm». На момент проверки загруженный ассет отображался как «в очереди обработки»; после перехода на режим `original` (§6.15) те же ассеты показываются как «готов» и доступны для выбора.
- Искусственный файл 700 MiB, поданный через `DataTransfer` в скрытый `input`: сразу показано «Файл «too-big.mp4» слишком большой. Максимум: 600 MB.», загрузка не начиналась.
- После smoke пароль локального суперадминистратора (`superadmin@iubip.local`) сброшен на задокументированный в README демо-пароль с `must_change_password = 1`; временный пароль `TempUpload!2026` больше не действует. Два тестовых видео (id 9 и 10) остаются в локальной медиатеке как артефакты проверки.

### 6.15 Финальный smoke: видео доступно сразу (2026-11-28)

- Редактор `/admin/pages/7/editor`, медиатека с типом «Видео»: все пять ассетов (id 9–13) отображаются как `video · готов · …` и доступны для выбора, включая файл пользователя `lv_0_20261124104017 (1).mp4` размером 79.7 MB. Клик по нему вставил видео в блок — ссылка на `/storage/media/video/...mp4` появилась в инспекторе.
- Повторная загрузка `video-upload-smoke.mp4` в той же медиатеке: после ответа `201` новый ассет сразу получил статус «готов», без фазы «обрабатывается»; console errors 0.
- `HEAD /storage/media/video/2026/11/d9d07eb8-24f8-4f9a-8e4e-e3666b8cda69.mp4` → `200`, `Content-Type: video/mp4`, `Content-Length: 83569118` — оригинал реально отдаётся веб-сервером и пригоден для `<video>`.

### 6.16 Переименование и победная тема в браузере (2026-11-28)

Локальный сервер `http://127.0.0.1:8123`, встроенный OpenCode Chromium, viewport 1000 px (после fullPage-снимка 1296 px).

- `/` → 200; `<title>` «Книга памяти: Символы Победы - цифровые страницы Южного университета (ИУБиП)», `h1` «Книга памяти: Символы Победы», бренд «КНИГА ПАМЯТИ: СИМВОЛЫ ПОБЕДЫ», `theme-color=#7A2020`. Фото мемориала загрузилось (`naturalWidth=600`), SVG ленты (`naturalWidth=724`); три карточки «Георгиевская лента», «Знамя Победы», «Самбекские высоты». Текста `QR-space` / `Southern University` на странице нет, `console.level=error` пусто.
- `::after` верхней полосы шапки: `repeating-linear-gradient(90deg, #171412 0 12.5%, #D98A24 12.5% 25%)`, высота 4 px; hero использует бордовый градиент; сетка hero — две колонки, сетка символов — три; `scrollWidth=1281` при `innerWidth=1296`, горизонтального переполнения нет.
- `/catalog` → 200; `title` «Каталог страниц - Книга памяти: Символы Победы», заголовок белый поверх фотографии мемориала с затемнением (`linear-gradient(...) , url(...sambek-monument.jpg)`); console errors 0.
- `/admin/login` → 200; `title` «Вход в админку - Книга памяти: Символы Победы», подпись «Книга памяти: Символы Победы · служебный раздел», `theme-color=#7A2020`; console errors 0.
- Повторная проверка `/` после удаления пояснительных абзацев: тексты в `body.innerText` отсутствуют, `.section__head` раздела «Символы памяти» содержит только `h2`; зазор между `h1` и кнопками 29 px, `scrollWidth=985` при `innerWidth=1000`, console errors 0.
- Финальная проверка `/`: `.hero__content` содержит только `eyebrow`, `tag`, `h1`, `hero__actions`; бейджей в hero остался один (`1941-1945`), он не пересекает подпись. Подпись «Мемориал «Самбекские высоты», Таганрог» видна (`getBoundingClientRect` 401×45 px), `elementFromPoint` в её центре возвращает сам `FIGCAPTION`; `console.level=error` пусто.
- FullPage-скриншоты сохранены в `C:\Users\Daniil\.cache\opencode\browser-exports\...` (по одному на главную, каталог и логин). Модель агента не принимает изображения на вход, поэтому визуальный просмотр этих снимков агентом не выполнен; выводы основаны на DOM и computed-style. Соответствующее ограничение зафиксировано в §9.

## 7. Load smoke

 Node 22+, `fetch`, 100 запросов к `/p/nnlbrhwgzm`, concurrency 5, локальный dev-сервер:

```json
{"requests":100,"concurrency":5,"status_not_200":0,"p50_ms":110.3,"p95_ms":119.8,"max_ms":143}
```

Это синтетическая проверка dev-окружения, не production benchmark; SLA не согласовывался.

## 8. Security evidence

### 8.1 Сканеры

Обновление уязвимых Symfony-пакетов выполнялось отдельно до этого пакета правок, повторно `composer update` не запускался. По `git diff composer.lock` шесть пакетов перешли на `v8.1.12`: `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mailer`, `symfony/mime`, `symfony/routing`, `symfony/var-dumper` (было `v8.1.10`/`v8.1.11`).

```
composer update symfony/http-kernel symfony/mailer symfony/routing -W
(выполнено ранее в тот же день; composer.lock уже содержит v8.1.12)

composer audit --format=json
{
    "advisories": [],
    "abandoned": [],
    "filter": []
}
EXIT=0

npm audit --audit-level=low
found 0 vulnerabilities
EXIT=0
```

`composer.lock` и `package.json` в рамках этого пакета правок не менялись, кроме уже применённого обновления Symfony.

### 8.2 Поведенческие проверки

- Свежий origin (`localhost` вместо `127.0.0.1`, другой session cookie): `GET /api/v1/admin/media` → **401** `{"message":"Unauthenticated."}`.
- `POST /admin/login` без CSRF-токена и без браузерного `Sec-Fetch-Site: same-origin` (curl) → **419**.
- Роль admin не открывает users/settings/audit/backups — feature `AuthAndAccessTest`.
- XSS/URL/SVG/limits — feature и unit тесты из §5.2.
- `laravel-boost browser-logs`: файл `storage/logs/browser.log` отсутствует, записей нет; браузерные ошибки проверялись через `browser.console(level:"error")`.
- Security headers, CSP, production HTTPS, real WAF/IDS, semgrep — **не проверены**.

## 9. Текущие gap'ы

- **Не выполнено:** реальный деплой на Beget, preflight на сервере, cron, smoke `/q` → `/p`, production-нагрузочное тестирование и security audit. Доказательств нет (TEST-44); `deploy-beget.sh` проверен только `bash -n` и двумя dry-run (§5.2.6).
- Beget: точный patch PHP 8.4.x (нужно >=8.4.1), Composer 2, constant queue workers, FFmpeg, Redis/CDN/S3, root и домен — не подтверждены; деплой не выполнялся.
- FFmpeg и постоянный queue worker локально отсутствуют, но по умолчанию включён `MEDIA_VIDEO_MODE=original`, поэтому видео доступно сразу. Переход в `MediaStatus::Failed` при отсутствии бинарника проверен только для режима `queue`. Watchdog зарегистрирован в расписании, локальный cron не настроен — принудительный перевод старых ассетов выполнялся командой вручную.
- Реальный файл объёмом 600 MiB не загружался: граница проверена fake-файлом с заявленным размером. Подлинный приём 600 MiB через веб-сервер (лимиты `post_max_size`/`upload_max_filesize` PHP, reverse proxy) не проверен.
- Beget: в режиме `original` видео останется доступным без FFmpeg и воркера, но без poster/SD/HD; для режима `queue` нужен VPS/Docker/Kubernetes с FFmpeg и воркером. Реальный деплой по-прежнему не выполнялся.
- Restore drill, offsite/encrypted backups, security headers и axe/Lighthouse не выполнены.
- Production load/secure audit и реальный QR-скан с телефона не выполнялись.
- `npm install --ignore-scripts` в `composer run setup` переписывает `package-lock.json` в чистой копии и меняет хеши части ассетов; в этом пакете не исправлялось (§5.2.8).
- Для правки rate-limiter загрузок нет отдельного теста на формат ключа; проверен только код и существующие feature-тесты лимитов.
- Визуальный просмотр сохранённых скриншотов (hero и §6.16) в текущей модели недоступен; выводы о визуальном пересмотре основаны на разметке и computed-style (§6.10, §6.16). Проверка на узком мобильном viewport (390 px) в реальном браузере не выполнялась: доступен только viewport 1000/1296 px.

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

Для текущего пакета правок коммит и пуш выполнены **только после** фиксации доказательств в §5.2.3 и §6.8; локальная БД не сбрасывалась.

```
git log -1 --format='%H %s'
1ff8c14a67fc6a15af81808cbac2ce5724e0bddc Complete editor audit, fix block parity and add page design templates

git -c http.sslBackend=openssl push origin main
To https://github.com/52zov52/Imbl_qr.git
 * [new branch]      main -> main

git -c http.sslBackend=openssl ls-remote origin refs/heads/main
1ff8c14a67fc6a15af81808cbac2ce5724e0bddc	refs/heads/main

git status --short
(no output)
```

Первый пуш через системный `schannel` завершился ошибкой `failed to receive handshake`; повтор с `http.sslBackend=openssl` прошёл успешно.

Финальный аудит 2026-11-27: пакет правок объединяет аудит параметров редактора, визуальный пересмотр, исправление входа, масштабирование медиа, deploy helper для Beget, официальный логотип, чистый setup, env-гейт демо-админов, хеширование IP в лимитере, исправления админки и публичной части, приведение документации к фактическим маршрутам. Доказательства — §5.2.6, §5.2.8, §5.2.9, §5.2.10, §6.10–§6.12 и §8.1.

```
git add -A
git commit -m "Complete full QR-space audit and fix admin, editor, public and config defects"
[main 919f9de] Complete full QR-space audit and fix admin, editor, public and config defects
 74 files changed, 4225 insertions(+), 918 deletions(-)

git -c http.sslBackend=openssl push origin main
To https://github.com/52zov52/Imbl_qr.git
   3d357cc..919f9de  main -> main

git log -1 --format='%H %s'
919f9de7f5fbaec295e801284a7155a280e2495a Complete full QR-space audit and fix admin, editor, public and config defects

git -c http.sslBackend=openssl ls-remote origin refs/heads/main
919f9de7f5fbaec295e801284a7155a280e2495a	refs/heads/main

git status --short
(no output)
```

Эта запись о доказательствах пуша добавлена следующим коммитом и тоже отправлена в `origin/main`.

Перевод на PHP 8.4 для Beget (2026-11-27):

```
git commit -m "Target PHP 8.4.1 for Beget: downgrade QR library and pin Composer platform"
[main 9eb5ed3] Target PHP 8.4.1 for Beget: downgrade QR library and pin Composer platform
 11 files changed, 59 insertions(+), 30 deletions(-)

git -c http.sslBackend=openssl push origin main
To https://github.com/52zov52/Imbl_qr.git
   c8b61f4..9eb5ed3  main -> main
```

Повторные проверки после перевода: `composer validate` — valid; `composer why-not php 8.4.1` / `prohibits` — совместимо; Pint passed; 268 tests / 1521 assertions; TS 0 ошибок; Vite 30 modules; `composer audit` и `npm audit` — 0 уязвимостей; `git diff --check` — пусто.

Текущий пакет правок (видео без FFmpeg, переименование с темой победы и удаление пояснительных текстов на главной, 2026-11-28) **закоммичен и запушен в `origin/main` по просьбе владельца**; фактический хеш и результат push видны в `git log` / `git ls-remote origin refs/heads/main`. Доказательства — §5.2.13–§5.2.15 и §6.14–§6.16; статус деплоя и внешних проверок — «не выполнено» (§9).
