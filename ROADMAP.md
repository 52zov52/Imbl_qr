# ROADMAP — Книга памяти: Символы Победы

Версия документа: 2026-11-23. Статусыdescription отражают репозиторий на эту дату; доказательства — в [TESTING.md](TESTING.md).

## 1. Принципы планирования

- Каждая фаза имеет выходной критерий и проверку; без доказательства фаза не считается завершённой.
- Сначала безопасный контракт (schema, роли, маршруты), потом UI.
- Не добавлять функциональность из `Out of scope` PRD внутри фазы — только в V2 backlog.

## 2. Фазы

| Фаза | Название | Статус | Depends on | Выходной критерий |
|---|---|---|---|---|
| 0 | Foundation | 🚧 Частично | — | Миграции, модели, enums, сервисы и команды существуют; `migrate:fresh` проходит на SQLite и MySQL-совместимом драйвере |
| 1 | Identity & admin shell | ⛔ Не начато | 0 | Вход/выход, forced password change, блокировки, user management только для Super Admin; middleware зарегистрированы; default deny на админских маршрутах |
| 2 | Page lifecycle API | ⛔ Не начато | 1 | CRUD, draft/publish/status, версии, restore, lock; `published_document` неизменяем; API Resources и FormRequests |
| 3 | Document & safe render | ⛔ Не начато | 2 | `PageDocument::normalize()` на всех входах; `/p` рендерит только `published_document`; XSS-тесты зелёные |
| 4 | Editor MVP | ⛔ Не начато | 2, 3 | React/TS shell: палитра, canvas, инспектор, responsive, autosave, publish diff; keyboard walkthrough без блокирующих ошибок |
| 5 | QR pipeline | ⛔ Не начато | 3 | PNG/SVG/PDF export, логотип, high correction; `/q` → recordScan → 302 → `/p`; QR декодируется в ожидаемый URL |
| 6 | Media pipeline | 🚧 Частично | 1 | Upload/variants/SVG-сервис есть; UI, очередь, FFmpeg-failed статус и disk config требуют проверки |
| 7 | Analytics | 🚧 Частично | 3, 5 | Сервис записи есть; дашборд, фильтры, CSV, bot-фильтр и проверка приватности — в работе |
| 8 | Backup/audit/settings | 🚧 Частично | 1 | Команда `backup:run` есть; offsite-копия, restore drill, audit UI и settings — в работе |
| 9 | Beget/VPS deploy | ⛔ Не начато | 1–8 | Чеклист [DEPLOYMENT.md](DEPLOYMENT.md) пройден; smoke-тесты зафиксированы; известные ограничения приняты |
| 10 | Release 0.1.0 | ⛔ Не начато | 9 | CHANGELOG обновлён, SECURITY open items SEC-01..SEC-03 закрыты или явно приняты риском |

## 3. Детальные milestone'ы

### M1 — Identity (фаза 1)

- [ ] Зарегистрировать `web`, `EnsureAdminRole`, `EnsurePasswordChanged`, `EnsureSuperAdmin` в `bootstrap/app.php` и на группах маршрутов.
- [ ] Реализовать `/admin/login`, logout, forced change, users CRUD/reset/block.
- [ ] Добавить rate limiting логина и POST upload/publish.
- **Verify:** feature-тесты на role matrix; ручной smoke блокировки и смены пароля.

### M2 — Page lifecycle (фаза 2)

- [ ] Подключить контроллеры и `/api/v1/admin/pages/*`, API Resources, FormRequests.
- [ ] Проверить транзакционность `PageService::publish()` и immutable identifiers.
- [x] Ужесточить `PagePolicy`: проверка роли, блокировки и `must_change_password` на каждый объект (вместо `true`).
- **Verify:** `php artisan test --compact tests/Feature/PageLifecycleTest.php`.

### M3 — Safe public render + QR (фазы 3, 5)

- [ ] Blade-рендерер по allowlist block types; `/q` и `/p` с раздельной аналитикой.
- [ ] Экспорт QR в PNG/SVG/PDF через `QrService`, логотип, correction level.
- [ ] Декодирование сгенерированного QR через jsqr+sharp как отдельная проверка.
- **Verify:** feature-тест `/q` → `302` → `/p`; XSS-пейлоады; decode smoke.

### M4 — Editor MVP (фаза 4)

- [ ] React/TS shell под `PageDocument` v1; палитра 22 типов; инспектор; responsive-оверрайды.
- [ ] Автосохранение, history, editing lock, publish diff.
- [ ] Доступность: клавиатура, aria-live, focus trap, 44×44 px.
- **Verify:** `npm run build`, browser walkthrough, scroll/contrast checklist.

### M5 — Media/Analytics/Backups (фазы 6–8)

- [ ] Медиа UI, очередь `ProcessVideo`, честный `failed` при отсутствии FFmpeg.
- [ ] Аналитика: daily dynamics, date filters, CSV, bot filtering, no raw IP.
- [ ] Offsite encrypted backup copy и restore drill.
- **Verify:** upload limits, SVG payloads, FFmpeg-missing test, backup restore drill.

### M6 — Hosting & release (фазы 9–10)

- [ ] Beget preflight (PHP/Composer/extension/cron/domain/S3/CDN/FFmpeg).
- [ ] VPS fallback если FFmpeg/воркеры недоступны.
- [ ] Заполнить таблицу доказательств TESTING.md и обновить SECURITY.md/CHANGELOG.md.
- **Verify:** deployment smoke, `php artisan about`, `route:list`, `migrate:status`, QR scan на реальном устройстве.

## 4. V2 backlog

| Идея | Почему не в 0.1.0 |
|---|---|
| Миграция редактора на Puck с adapter-слоем | Сейчас schema-first shell точнее соответствует v1; компромисс зафиксирован в ADR-0001 |
| Иерархии страниц | Противоречит базовой модели |
| Redis, S3, CDN как обязательные сервисы | Не подтверждены для аккаунта; добавляют стоимость и зависимость |
| Многоязычный контент и публичные комментарии | Требуют отдельной модели данных и модерации |
| Blue-green/Kubernetes | Нужна VPS/Docker-инфраструктура вместо Beget shared |

## 5. Definition of Done для релиза

- Все маршруты из [ARCHITECTURE.md](ARCHITECTURE.md#7-api-surface-целевой) реализованы или явно исключены в CHANGELOG.
- Нет ни одного `admin`-маршрута без role/policy проверки.
- `published_document` и токены защищены feature-тестами.
- SECURITY: SEC-01/02/03 закрыты или риск явно принят владельцем.
- TESTING: колонка Status заполнена реальными результатами, а не «не выполнено».
- DEPLOYMENT: выбран Beget shared или VPS; ограничения зафиксированы.
