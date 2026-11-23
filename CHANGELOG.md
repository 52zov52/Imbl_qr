# Changelog

Формат: [Keep a Changelog](https://keepachangelog.com/ru/1.1.0/). Даты — по локальному времени проекта. Статус проверок описан в [TESTING.md](TESTING.md).

## [0.1.0] — 2026-11-23

### Added

- Документация проекта: [README.md](README.md), [PRD.md](PRD.md), [ARCHITECTURE.md](ARCHITECTURE.md), [DESIGN.md](DESIGN.md), [ROADMAP.md](ROADMAP.md), [DEPLOYMENT.md](DEPLOYMENT.md), [BACKUP.md](BACKUP.md), [SECURITY.md](SECURITY.md), [TESTING.md](TESTING.md) и ADR в [docs/adr/](docs/adr/).
- В [AGENTS.md](AGENTS.md) добавлены проектные правила QR-space: независимые страницы, immutable токены, `/q` → 302 → `/p`, snapshot-публикации, роли, default-deny, `/api/v1/admin/...`, приватность аналитики, Beget-оговорки.
- Миграции и модели для pages/versions/publications, QR, media, analytics, roles/users, templates/categories/tags, audit/settings/backups.
- Enums `PageStatus`, `UserRole`, `VersionKind`, `MediaKind`, `MediaStatus`.
- `PageDocument` schema v1, `RichTextSanitizer`, `SafeUrl`, `StyleCompiler`.
- Services: `PageService`, `QrService`, `MediaService`, `AnalyticsService`, `BackupService`, `AuditService`.
- Middleware `EnsureAdminRole`, `EnsureSuperAdmin`, `EnsurePasswordChanged`, `TrackVisitor`; policies `PagePolicy`, `UserPolicy`.
- Console commands `qr:admin` и `backup:run`.
- Зависимости в composer: `endroid/qr-code` 6.2, `dompdf/dompdf`, `league/flysystem-aws-s3-v3`; в package.json: React 19, Vite 8, TypeScript 7, jsqr, sharp, Tailwind 4.
- Публичные страницы `/`, `/catalog`, `/p/{publicId}`, `/q/{token}`, `/qr/{publicId}.{png|svg|pdf}`, sitemap и robots.
- Admin panel `/admin/...` и версионированный JSON API `/api/v1/admin/...` с role/password middleware и rate limiting.
- React/TypeScript визуальный редактор с autosave, lock/heartbeat, history, Inspector, Layers, device preview и publish.
- `tsconfig.json` и npm-скрипт `typecheck`.

### Changed

- README заменён с Laravel skeleton на проектную документацию и статус локальной готовности.
- Архитектурные решения зафиксированы в ADR-0001..0006.
- `QrService` использует уже установленный Dompdf для PDF вместо несовместимого `PdfWriter`.
- Публичный QR покадрово отдаётся с `/qr/{publicId}.{format}`; печатная цель остаётся `/q/{token}`.
- `TrackVisitor` передаёт `cookie()` целое число минут для совместимости с Laravel 13.
- Добавлен `redirectGuestsTo(...)` для корректного редиректа гостей на `/admin/login`.

### Fixed

- Компиляция Blade: `@php(...)` заменён на `@php … @endphp` в публичном рендере.
- `AnalyticsController::export()` возвращает `StreamedResponse`; CSV-тест читает `streamedContent()`.
- `MediaService` больше не вызывает `getimagesize()` для SVG.
- `PolicyMatrixTest` провайдеры данных возвращают корректные arrays.
- Публичная страница больше не использует `/q/{token}` как `src` изображения QR.

### Verification (2026-11-23)

- `php artisan test --compact`: **95 passed, 259 assertions**.
- `npm run build`: 27 modules, Vite manifest создан; `npm run typecheck`: 0 ошибок.
- `vendor/bin/pint --dirty --format agent`: passed.
- `composer audit` и `npm audit --omit=dev`: 0 уязвимостей.
- Browser smoke: логин, forced change, создание страницы, editor save/publish, публичный рендер, 302 `/q` → `/p`; console errors 0.
- QR PNG декодирован `jsqr+sharp` в `http://127.0.0.1:8123/q/{token}`.
- Load smoke: 100 запросов concurrency 5, p95 119.8 ms, 0 не-200 (local dev server).

### Planned / open

- Offsite и шифрование бэкапов, restore drill.
- Security headers/CSP, axe/Lighthouse, semgrep, production load test.
- Beget preflight и выбор shared vs VPS; подтверждение PHP 8.5, Composer 2, workers, FFmpeg, Redis/CDN/S3.
- Реальный production-деплой и постдеплойный smoke.

### Known issues

- Локально FFmpeg отсутствует: видео честно переходит в `MediaStatus::Failed`.
- SVG-санитизация остаётся regex-based; нужна parser-based whitelist.
- Backup-архив хранится на том же хосте; нет шифрования и проверки подписи.
- `APP_DEBUG=true` в локальном окружении; в production требуется `false`.
- Beget: PHP 8.5 и entitlements не подтверждены; тарифы/доступность после инцидента 11/2026 не проверены.
