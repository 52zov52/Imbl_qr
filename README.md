# Книга памяти: Символы Победы — платформа QR-страниц Южного университета (ИУБиП) / IMBL

> **Статус:** 0.1.0, локальная разработка завершена и проверена. Маршруты, контроллеры, редактор со всеми 22 типами блоков, публичный рендер и 6 готовых дизайнов работают; последний зафиксированный полный прогон — 277 тестов (§5.2.15). Реальный деплой на Beget, production-нагрузка и restore drill не выполнялись. Результаты — в [TESTING.md](TESTING.md).

«Книга памяти: Символы Победы» — внутренняя платформа для создания отдельных информационных QR-страниц. Иерархии **Event / Exhibition / Showcase / Collection нет и не планируется**: каждая страница самостоятельна, имеет неизменяемые `public_id` и `qr_token`, собственный QR, статистику, версии и историю.

## Ключевые решения

| Область | Решение |
|---|---|
|Backend| Laravel 13.43, PHP 8.4.1+ (Composer platform 8.4.1), Eloquent, SQLite локально, MySQL/MariaDB-готовые миграции для Beget |
|Интерфейс| Blade-оболочки public/admin + React 19 / TypeScript / Vite 8 / Tailwind 4 для визуального редактора |
|Модель страницы| Версионированный структурированный JSON (`schema version 1`), безопасный детерминированный рендер |
|QR| `endroid/qr-code` 6.1.3 (совместим с PHP 8.4); печатная цель всегда `/q/{token}` → запись скана → `302` на `/p/{public_id}`; админские точки — `/admin/pages/{page}/qr` и `/admin/pages/{page}/qr/{format}` |
|Главная| Название «Книга памяти: Символы Победы», фото Самбекских высот, георгиевская лента и блок «Символы памяти»; ровно одна метка «Самбекские высоты», без блока категорий/тегов и без тире `—`; техническая QR-схема убрана |
|Медиа| Изображения/видео/аудио/документы, GD-варианты, SVG-санитизация, FFmpeg через очередь; локальный disk отдаёт относительные `/storage/...` (`MEDIA_BASE_URL`), S3-совместимый диск опционален |
|Роли| Только `super_admin` и `admin`. Саморегистрации и восстановления по e-mail нет |
|Хостинг| Beget shared как целевой Web-режим; VPS/Docker/Kubernetes — для долгоживущих воркеров и FFmpeg |

## Локальный запуск

```bash
composer install
copy .env.example .env                 # Windows; на POSIX: cp .env.example .env
php artisan key:generate

# SQLite (локальный профиль по умолчанию)
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --force

# Первый Super Admin (пароль минимум 12 символов)
php artisan qr:admin --login=admin@example.test --name="Главный администратор" --password="CHANGE_ME_123456" --temporary

# Ассеты: Node нужен только на этапе сборки, не на продакшене
npm ci --ignore-scripts
npm run build

php artisan serve
```

Для MySQL/MariaDB до `migrate` заполните `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` в `.env`. Команда `composer run setup` уже копирует `.env`, создаёт `database/database.sqlite` на SQLite-профиле, применяет миграции и собирает ассеты; проверено в изолированной копии (TEST-41).

> **Проверка:** `php artisan serve`, затем откройте `/`, `/catalog`, `/admin/login`. Демо-аккаунты из `DemoContentSeeder` — `superadmin@iubip.local` / `SuperAdmin!2026` и `admin@iubip.local` / `AdminDemo!2026` — создаются только в `local`/`testing`; при первом входе требуется смена пароля. В production первого администратора создавайте через `php artisan qr:admin`.

## Целевая карта маршрутов

| Маршрут | Назначение | Доступ |
|---|---|---|
| `GET /q/{token}` | Запись QR-скана и редирект на публичную страницу | публичный |
| `GET /qr/{public_id}.{png\|svg\|pdf}` | Отдача изображения QR без записи скана | публичный |
| `GET /p/{public_id}` | Публичный просмотр страницы, отдельный учёт view | публичный |
| `GET /catalog`, `GET /sitemap.xml` | Каталог и карта сайта | публичный |
| `GET /admin/login`, `POST /admin/login`, `POST /admin/logout` | Вход/выход админки | аноним / авторизованный |
| `GET /admin/password/edit`, `PUT /admin/password` | Принудительная смена пароля | авторизованный с `must_change_password` |
| `GET /admin`, `GET /admin/pages`, `GET /admin/pages/{page}/edit` | Blade-оболочки админки и редактора | `admin`, `super_admin` |
| `/api/v1/admin/...` | Версионированный внутренний JSON API редактора/медиа | `web`-сессия + роли + CSRF |
| `POST /api/v1/admin/pages/{page}/editor/publish` | Публикация снимка из редактора | `admin`, `super_admin` |
| `GET`, `PUT /admin/pages/{page}/qr` | Просмотр и сохранение оформления QR | `admin`, `super_admin` |
| `GET /admin/pages/{page}/qr/{format}` | Экспорт QR (png/svg/pdf); `/admin/qr/{qrCode}.*` не реализован | `admin`, `super_admin` |

## Текущее состояние

| Состояние | Что есть |
|---|---|
| ✅ Реализовано и проверено локально | Миграции, модели, enums, `PageDocument`, `RichTextSanitizer`, `SafeUrl`, `StyleCompiler`, сервисы, middleware, политики, 65 admin/публичных маршрутов, Blade-админка, публичный рендер 22 типов блоков, React/TS-редактор, 6 готовых дизайнов страниц, QR PNG/SVG/PDF, бэкапы; 238 тестов по TEST-40, сборка Vite, TypeScript, browser/load/dependency smoke |
| 🚧 Требует доработки перед релизом | Offsite/шифрование бэкапов и restore drill, security headers/CSP, axe/Lighthouse audit, production-нагрузочное тестирование |
| ⛔ Не подтверждено | Реальный деплой на Beget, точный patch PHP 8.4.x/Composer 2/workers/FFmpeg/Redis/CDN/S3 на хостинге, тарифы и доступность после инцидента 11/2026. Статусы — в [TESTING.md](TESTING.md) |

## Документация

- [PRD.md](PRD.md) — продуктовые требования, capability map, критерии приёмки.
- [ARCHITECTURE.md](ARCHITECTURE.md) — слои, Mermaid-схема, потоки данных, модель данных, роли и API.
- [DESIGN.md](DESIGN.md) — бренд, типографика, редактор, доступность.
- [ROADMAP.md](ROADMAP.md) — фазы releases и выходные критерии.
- [DEPLOYMENT.md](DEPLOYMENT.md) — Beget shared vs VPS, чеклист деплоя.
- [BACKUP.md](BACKUP.md) — резервные копии и восстановление.
- [SECURITY.md](SECURITY.md) — честный аудит-чеклист и открытые пункты.
- [TESTING.md](TESTING.md) — команды проверки и таблица доказательств.
- [CHANGELOG.md](CHANGELOG.md) — история версии 0.1.0.
- [docs/adr/](docs/adr/) — архитектурные решения.

## Оговорки по хостингу и бренду

- Beget: проект приведён к PHP **8.4.1+** (Composer platform 8.4.1, `endroid/qr-code` 6.1.3); точный patch 8.4.x на аккаунте подтвердить перед деплоем. Composer 2 должен быть установлен явно (по умолчанию может быть Composer 1), cron описан, но постоянные queue workers, FFmpeg и root не гарантированы.
- В ноябре 2026 у Beget был киберинцидент с частичным восстановлением; тарифы и доступность считаем **непроверенными**.
- Не предполагается, что у аккаунта есть S3/CDN/Redis/root/свой домен — всё включается только после явной проверки.
- Бренд проекта: **`КНИГА ПАМЯТИ: СИМВОЛЫ ПОБЕДЫ`**, институциональный знак — **`SOUTHERN UNIVERSITY (IMBL)`** / Южный университет (ИУБиП). Палитра `#7A2020`, `#3A1C18`, `#D98A24`, `#171412`, `#FAF3E7`; изображения символов памяти взяты из Wikimedia Commons (PD/CC0), источники зафиксированы в [DESIGN.md](DESIGN.md). Geometria наблюдалась, но лицензия не подтверждена: используем system sans / Instrument Sans до подтверждения лицензии.
