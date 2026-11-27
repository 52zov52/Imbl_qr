# ADR-0002 — Backend: Laravel 13

- **Status:** Accepted
- **Date:** 2026-11-23
- **Related:** [ADR-0006](0006-beget-deployment.md), [ARCHITECTURE.md](../../ARCHITECTURE.md)

## Context

Нужен backend для админки с ролями, версиями документов, очередями медиа, аналитикой и бэкапами. Окружение: PHP 8.4.1+ как целевая версия (Composer platform 8.4.1), SQLite локально, MySQL/MariaDB на Beget. Шаблоны админки и публичной части — Blade; редактор — React через Vite.

## Decision

Использовать **Laravel 13.43 + PHP 8.4.1+** с:

- Eloquent и миграциями, совместимыми с MySQL/MariaDB.
- Сервисным слоем (`App\Services`) для бизнес-правил; тонкие контроллеры и FormRequests.
- Enums вместо строковых статусов.
- Session auth + middleware `web`, `EnsureAdminRole`, `EnsurePasswordChanged`, `EnsureSuperAdmin`.
- Версионированным внутренним JSON API **`/api/v1/admin/...`**; HTML-страницы админки остаются под `/admin/...`.
- API Resources для JSON-ответов, где это уместно.
- Queue/Jobs для видео и бэкапов; disk abstraction через Flysystem.
- PHPUnit 12 для feature/unit тестов.

## Consequences

**Positive**

- Быстрая разработка, предсказуемые соглашения, широкая экосистема.
- Единая транзакционная модель для страниц/версий/публикаций.
- Простая замена SQLite → MySQL без переписывания доменного кода.

**Negative / open risks**

- Точный patch PHP 8.4.x на Beget **не подтверждён**; требуется не ниже 8.4.1 из-за Symfony 8.1. Preflight до деплоя обязателен.
- Постоянные queue workers на shared hosting не гарантированы; нужен cron-компромисс или VPS.
- Closure-маршрут в `routes/web.php` блокирует `route:cache` до рефакторинга.

## Alternatives considered

- Собственный PHP-фреймворк — отвергнут: потеряем встроенные auth/queue/ORM/validation.
- Headless API + SPA целиком — отвергнут: требуется Blade-оболочка и простой публичный рендер без тяжёлого JS.

## Verification

`php artisan about`, `php artisan route:list --except-vendor`, `php artisan migrate:fresh --force`, feature tests — см. [TESTING.md](../../TESTING.md).
