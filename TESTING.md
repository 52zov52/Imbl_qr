# TESTING — QR-space

Журнал проверок обновлён **2026-11-26** по локальному окружению Windows / PHP 8.5.4 / Laravel 13.43.0 / SQLite. Статусы ниже отражают реально выполненные команды; проверки деплоя на Beget и production-нагрузки не выполнялись и остаются «не выполнено».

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
| TEST-24 | Публичный доступ к media | `php artisan storage:link` + `Invoke-WebRequest /storage/media/...jpg` | symlink создан, файл отдаётся с `200 image/jpeg` | выполнено ✅ | 2026-11-26 | §5.6 |
| TEST-25 | QR черновика в предпросмотре | feature `test_qr_image_is_available_for_draft_preview_without_recording_a_scan` + browser `/admin/pages/3/preview` | PNG 200, `760x760`, `qr_scans=0`, console errors 0 | выполнено ✅ | 2026-11-26 | §5.2.1, §6.6 |
| TEST-26 | Полный набор после аудита редактора | `php artisan test --compact` | 200 тестов, 1310 assertions, без ошибок (архивный прогон) | выполнено ✅ | 2026-11-26 | §5.2.1 |
| TEST-27 | Готовые дизайны в админке | browser `/admin/pages/create` + seeder | 6 активных системных дизайнов, превью загружаются, страница создаётся из выбранного дизайна | выполнено ✅ | 2026-11-26 | §6.6 |
| TEST-28 | Относительные URL медиа | `MediaUploadTest` red→green + browser media picker | RED: absolute `http://localhost:8000/storage/...`; GREEN: 12 tests/78 assertions; thumbnails `naturalWidth=320` | выполнено ✅ | 2026-11-26 | §5.2.2, §6.7 |
| TEST-29 | Канонические embed-ссылки | `PageDocumentTest` red→green + browser video | RED: watch URL в iframe; GREEN: 28 tests/74 assertions; iframe `youtube-nocookie.com/embed/...` | выполнено ✅ | 2026-11-26 | §5.2.2, §6.7 |
| TEST-30 | Живой аудит всех блоков | browser `/admin/pages/4/editor` + `/p/vz3dmvq7d0` | 22 типа блоков, image/gallery/slider/audio/document/video/map/embed, history, responsive, save/publish; console errors 0 (кроме стороннего YouTube) | выполнено ✅ | 2026-11-26 | §6.7 |
| TEST-31 | Итоговый полный набор | `php artisan test --compact`, `npm run typecheck`, `npm run build`, `vendor/bin/pint --dirty --format agent` | 224 tests/1387 assertions; TS 0 ошибок; Vite 29 modules; Pint passed | выполнено ✅ | 2026-11-26 | §5.2.3, §5.5 |
| TEST-32 | Финальный аудит-editor follow-up | RED→GREEN feature/unit + browser smoke + `git diff --check` | Нет сохранения/публикации без активной блокировки; версия в диалоге и API; media picker только совместимые типы; `git diff --check` пусто | выполнено ✅ | 2026-11-26 | §5.2.3, §6.8 |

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
✓ 29 modules transformed.
✓ built in 384ms
public/build/manifest.json  2.08 kB
assets/editor-BeyVM6l3.js   340.25 kB │ gzip: 103.31 kB
assets/editor-CHPDJEQb.css   31.93 kB │ gzip: 6.52 kB
assets/public-CE7Bbz2v.css  21.80 kB │ gzip: 4.80 kB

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
