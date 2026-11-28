# ARCHITECTURE — Книга памяти: Символы Победы

Документ описывает архитектуру проекта «Книга памяти: Символы Победы». Локальная реализация 0.1.0 включает маршруты, контроллеры, admin UI, редактор и публичный рендер; production-деплой и внешний аудит не выполнялись. Статусы проверок — в [TESTING.md](TESTING.md).

## 1. Принципы

1. Независимые страницы, никакого `parent_id` или иерархий.
2. `public_id` и `qr_token` неизменяемы; QR указывает на `/q/{token}`, а не напрямую на `/p/{public_id}`.
3. `published_document` — неизменяемый снимок до явной публикации.
4. Всё, что приходит в документ страницы, нормализуется на сервере; unsafe HTML/JS не допускается.
5. Сканы и просмотры — разные события и разные счётчики.
6. Хостинг-зависимости (S3, CDN, Redis, FFmpeg, root) опциональны и проверяются явно.

## 2. Mermaid-схема потоков

```mermaid
flowchart LR
  subgraph PUBLIC["Публичный слой"]
    SCAN["Сканирующий QR"] -->|"GET /q/{token}"| QRCTRL["Public QrController"]
    QRCTRL -->|"recordScan"| AS["AnalyticsService"]
    AS --> DB[("SQLite / MySQL")]
    QRCTRL -->|"302 /p/{public_id}"| PVCTRL["Public PageController"]
    PVCTRL --> RENDER["Safe Blade renderer"]
    RENDER --> DB
    RENDER --> MEDIA[("Media disk / CDN")]
  end

  subgraph ADMIN["Админский слой"]
    ADMIN["Администратор"] --> SHELL["Blade admin shell"]
    SHELL --> EDITOR["React + TS editor"]
    EDITOR -->|"JSON document v1"| API["/api/v1/admin/..."]
    API --> PS["PageService"]
    API --> MS["MediaService"]
    API --> QS["QrService"]
    PS --> PD["PageDocument normalize"]
    PD --> SAN["RichTextSanitizer / SafeUrl / StyleCompiler"]
    PS --> DB
    PS --> AUDIT["AuditService"]
    AUDIT --> DB
    MS --> MQ[("Queue jobs")]
    MQ --> FF["ProcessVideo + FFmpeg"]
    FF --> MEDIA
    QS --> MEDIA
  end

  BK["backup:run / cron"] --> BS["BackupService"]
  BS --> DB
  BS --> MEDIA
  BS --> OFF[("Offsite encrypted copy")]
```

## 3. Слои

| Слой | Компоненты | Правила |
|---|---|---|
| Presentation | Blade `admin`/`public`, React/TS editor, Tailwind 4 | Blade — оболочка и безопасный рендер; React — только редактор; никакого `dangerouslySetInnerHTML` без серверной санитизации |
| HTTP / Application | Controllers, FormRequests, API Resources, middleware | Тонкие контроллеры; `web` + CSRF + `EnsureAdminRole` + `EnsurePasswordChanged`; Super-only через `EnsureSuperAdmin` |
| Domain / Services | `PageService`, `QrService`, `MediaService`, `AnalyticsService`, `BackupService`, `AuditService` | Транзакции для мультитабличных изменений; бизнес-правила не в контроллерах |
| Support | `PageDocument`, `RichTextSanitizer`, `SafeUrl`, `StyleCompiler` | Единая точка нормализации и allowlist-логики |
| Infrastructure | Eloquent, Flysystem disks, queue, FFmpeg process, backup disk | Disk/queue/driver задаются env; отсутствие зависимости — не ошибка старта |

## 4. Ключевые потоки данных

### 4.1 Публикация

1. React отправляет документ в `PUT /api/v1/admin/pages/{page}/editor/document` → FormRequest → `PageDocument::normalize()`.
2. `PageService::saveDraft()` обновляет `draft_document`, `editor_mode`, `title`, `last_editor_id`; версия `auto` создаётся по таймеру, `manual` — по кнопке.
3. `POST /api/v1/admin/pages/{page}/editor/publish` в транзакции создаёт версию `publish`, копирует нормализованный документ в `published_document`, ставит `status=published`, `published_at`, пишет `PagePublication` и `audit_logs`. Веб-форма публикации (`POST /admin/pages/{page}/publish`) использует тот же сервис и отклоняется при активной блокировке редактирования. Отдельного `/api/v1/admin/pages/{page}/publish` нет.
4. `published_document` больше не меняется до следующей явной публикации. Эндпоинт смены статуса принимает только `unpublished/deactivated/archived`; `published` отклоняется на уровне контроллера и сервиса.

### 4.2 QR-скан и просмотр

1. Печатный QR содержит `URL::to('/q/'.$qr_token)`.
2. `GET /q/{token}` находит `QrCode` по неизменяемому `qr_token`, вызывает `AnalyticsService::recordScan()` → `qr_scans`, инкремент `pages.scans_count`.
3. Ответ — `302 Location: /p/{public_id}` (не `301`, чтобы статус страницы оставался управляемым).
4. `GET /p/{public_id}` проверяет `status=published`, вызывает `recordView(viaQr: true)` → `page_views` с `is_qr=true`, инкремент `pages.views_count`.
5. Рендер идёт только из `published_document` через allowlist block renderers.
6. Изображение QR отдаёт отдельный публичный endpoint `GET /qr/{publicId}.{png|svg|pdf}`; он не записывает сканы и не подменяет цель `/q/{token}`.

### 4.3 Главная страница

Главная показывает ровно одну метку «Самбекские высоты», не выводит блок категорий и теги в карточках и не содержит тире `—`. Категории и теги продолжают работать в каталоге; настоящие QR-изображения остаются на карточках и публичных страницах.

## 5. Модель данных (основные таблицы)

| Таблица | Назначение | Важное |
|---|---|---|
| `users`, `roles`, `permissions`, `permission_role` | Две роли, флаги `must_change_password`, `blocked_at`, `last_login_at` | Super Admin управляет аккаунтами; пользовательские роли не приходят из request body |
| `pages` | `public_id` (24), `qr_token` (32), статус, `draft_document`, `published_document`, счётчики | `public_id`/`qr_token` генерируются один раз, уникальны даже среди soft-deleted |
| `page_versions`, `page_publications` | История и снимки публикаций | `kind = auto/manual/publish/restore`; `document_snapshot` append-only |
| `editing_locks`, `comments` | Блокировка правки и внутренние комментарии | Lock живёт 5 минут, продлевается heartbeat |
| `qr_codes`, `qr_scans` | Внешний вид QR и события сканов | `target_url` = `/q/{token}`; `is_bot`, `visitor_hash` |
| `media_assets`, `page_media_relations` | Медиа и связи со страницами | `variants`, `metadata`, `status = ready/processing/failed` |
| `page_views`, `analytics_events` | Просмотры и кастомные события | Только хеши; `is_qr` отделяет пришедших через QR |
| `page_templates`, `categories`, `tags` | Шаблоны и таксономия | Не создают иерархию страниц |
| `audit_logs`, `system_settings`, `backups` | Аудит, настройки, журнал бэкапов | `ip_hash`, без raw IP |
| `jobs`, `cache` | Очередь и кеш (Laravel skeleton) | На Beget — database queue + cron or VPS worker |

## 6. Structured page model (schema v1)

Корень документа:

```jsonc
{
  "version": 1,
  "mode": "sections | canvas",
  "title": "...",
  "background": { "type": "color|gradient|image|pattern", "...": "..." },
  "canvas": { "width": 1200, "minHeight": 1600, "gridSize": 16, "snapToGrid": false },
  "seo": { "title": "", "description": "", "ogImage": null, "noindex": false },
  "nodes": [ { "id": "root", "type": "root", "children": [] } ]
}
```

Разрешённые типы узлов: `root`, `section`, `column`, `heading`, `text`, `quote`, `list`, `callout`, `image`, `gallery`, `slider`, `video`, `audio`, `document`, `button`, `card`, `accordion`, `divider`, `icon`, `spacer`, `map`, `embed`, `group`.

| Ограничение | Значение |
|---|---|
| Максимум узлов / глубина | 500 / 12 |
| Responsive override | `desktop`, `tablet`, `mobile`; ключи `x,y,w,h,hidden,fontSize,textAlign,padding,width,height` |
| Rich text | Allowlist тегов `p,br,strong,b,em,i,u,s,del,mark,ul,ol,li,blockquote,h2,h3,h4,a,span,code`; атрибуты снимаются, `a` получает safe href + `rel=noopener` |
| URL | `http`, `https`, `mailto`, `tel`; relative `/...`; запрет `//`, IP, `.local`, `.internal` |
| Embed hosts | YouTube/YouTube-nocookie, Vimeo, Rutube, VK (список хостов; реальный embed URL собирается только для поддерживаемых провайдеров) |
| Стили | Только числовые/enum/color-свойства из `StyleCompiler`; произвольный CSS не принимается |

Схема эволюционирует через новый `version` + миграцию документа; старые документы нормализуются в v1 до публикации.

## 7. API surface (фактический)

Все `/api/v1/admin/*` — сессионная аутентификация, CSRF, role/policy checks, ответы через API Resources.

| Method | Path | Назначение | Роль |
|---|---|---|---|
| `POST` | `/admin/login`, `/admin/logout` | Вход/выход | аноним / авторизованный |
| `GET`, `PUT` | `/admin/password/edit`, `/admin/password` | Принудительная смена пароля | `must_change_password` |
| `GET` | `/admin`, `/admin/pages`, `/admin/pages/{page}/edit` | Blade-оболочки | `admin`, `super_admin` |
| `GET`, `POST`, `PUT`, `DELETE` | `/admin/pages`, `/admin/pages/{page}`, `/admin/pages/{page}/publish`, `/admin/pages/{page}/status`, `/admin/pages/{page}/duplicate` | CRUD, публикация и статусы через HTML | `admin`, `super_admin` |
| `GET`, `PUT` | `/api/v1/admin/pages/{page}/editor/document` | Черновик документа редактора | `admin`, `super_admin` |
| `POST`, `DELETE` | `/api/v1/admin/pages/{page}/editor/lock`, `/api/v1/admin/pages/{page}/editor/lock/release`, `/api/v1/admin/pages/{page}/editor/heartbeat` | Блокировка редактора и heartbeat | `admin`, `super_admin` |
| `POST` | `/api/v1/admin/pages/{page}/editor/publish` | Публикация снимка | `admin`, `super_admin` |
| `GET`, `POST` | `/api/v1/admin/media` | Список и загрузка медиа | `admin`, `super_admin` |
| `GET`, `PUT`, `DELETE` | `/admin/media`, `/admin/media/{asset}` | Управление медиа через HTML | `admin`, `super_admin` |
| `GET`, `PUT` | `/admin/pages/{page}/qr` | Просмотр и сохранение оформления QR | `admin`, `super_admin` |
| `GET` | `/admin/pages/{page}/qr/{format}` | Экспорт QR (png/svg/pdf); `/admin/qr/{qrCode}.{png,svg,pdf}` не существует | `admin`, `super_admin` |
| `GET` | `/admin/analytics`, `/admin/analytics/export` | Дашборд и CSV | `admin`, `super_admin` |
| `GET`, `POST`, `PUT`, `DELETE` | `/admin/users`, `/admin/users/{user}`, `/admin/users/{user}/reset-password`, `/admin/users/{user}/block`, `/admin/users/{user}/unblock` | Управление аккаунтами | `super_admin` |
| `GET`, `POST` | `/admin/backups` | Журнал/создание бэкапа | `super_admin` |
| `GET` | `/admin/audit` | Журнал аудита | `super_admin` |
| `GET`, `PUT` | `/admin/settings` | Системные настройки | `super_admin` |
| `GET` | `/q/{token}`, `/qr/{publicId}.{format}`, `/p/{publicId}`, `/catalog`, `/sitemap.xml` | Публичные точки | аноним |

> Таблица фиксирует фактически реализованные маршруты; полный список — `php artisan route:list --except-vendor`. Super-only операции доступны через HTML `/admin/...`, а внутренний JSON API ограничен редактором и медиа.

## 8. Матрица ролей

| Действие | Аноним | `admin` | `super_admin` |
|---|---|---|---|
| Смотреть `/p`, `/q`, каталог | ✅ | ✅ | ✅ |
| Создавать/редактировать/публиковать страницы | ❌ | ✅ | ✅ |
| Загружать медиа, скачивать QR | ❌ | ✅ | ✅ |
| Смотреть аналитику и CSV | ❌ | ✅ | ✅ |
| Менять настройки, бэкапы, аудит | ❌ | ❌ | ✅ |
| Создавать аккаунты, сбрасывать пароли, блокировать | ❌ | ❌ | ✅ |
| Менять собственный пароль по флагу | — | ✅ | ✅ |

Object-level authorization закрыт: `PagePolicy` и `PageTemplatePolicy` проверяют роль, активную блокировку редактирования и `must_change_password`; новые админские маршруты по умолчанию закрыты middleware `web` + `EnsureAdminRole` + `EnsurePasswordChanged` и явной проверкой ability. Super-only операции дополнительно требуют `EnsureSuperAdmin`. Оставшиеся gap'ы инфраструктуры — в [SECURITY.md](SECURITY.md#4-known-open-items).

## 9. Развёртывание

- **Beget shared:** web + MySQL + built assets + database queue через cron; PHP/Composer/FFmpeg/Root проверяются вручную. Подробности — [DEPLOYMENT.md](DEPLOYMENT.md).
- **VPS/Docker/Kubernetes:** отдельный queue worker, FFmpeg, при необходимости Redis/S3/CDN; рекомендуется для полного медиа-пайплайна.
- Node/npm участвуют только в сборке ассетов; production serving не требует Node.

## 10. Решения

[ADR-0001](docs/adr/0001-editor-choice.md) · [ADR-0002](docs/adr/0002-backend-laravel.md) · [ADR-0003](docs/adr/0003-structured-page-model.md) · [ADR-0004](docs/adr/0004-qr-immutability.md) · [ADR-0005](docs/adr/0005-storage-cdn.md) · [ADR-0006](docs/adr/0006-beget-deployment.md)
