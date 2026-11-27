# ADR-0004 — Неизменяемость QR

- **Status:** Accepted
- **Date:** 2026-11-23
- **Related:** [ADR-0003](0003-structured-page-model.md), [ARCHITECTURE.md](../../ARCHITECTURE.md)

## Context

QR-коды печатаются на физических носителях. Если после редактирования страницы цель изменится, напечатанные коды станут бесполезными. Одновременно нужно раздельно считать факты сканирования кода и просмотры страницы.

## Decision

- Каждая страница при создании получает неизменяемые `public_id` и `qr_token`.
- QR всегда кодирует постоянный URL `URL::to('/q/'.$qr_token)` — никогда `/p/{public_id}`.
- `GET /q/{token}` вызывает `AnalyticsService::recordScan()`, пишет `qr_scans`, инкрементит `pages.scans_count` и отвечает **`302`** на `/p/{public_id}`.
- `GET /p/{public_id}` отдельно вызывает `recordView()` и пишет `page_views` с `is_qr=true`.
- Внешний вид QR (цвет, логотип, размер, caption, correction) редактируем; `token`/`target_url` — нет. Админские точки — только `/admin/pages/{page}/qr` и `/admin/pages/{page}/qr/{format}`; отдельного `/admin/qr/{qrCode}.{png,svg,pdf}` нет.
- Дублирование страницы создаёт новую страницу с новыми идентификаторами.
- Для `unpublished/deactivated/archived` коды остаются валидными, но показывают нейтральную заглушку; `301` не используется.

## Consequences

**Positive**

- Напечатанные QR не ломаются при любом контент-редактировании.
- Сканы и просмотры не смешиваются в аналитике.
- Статус страницы можно менять без перепечатки.

**Negative**

- Нельзя «переориентировать» существующий QR на другую страницу — нужен новый код.
- Лишний HTTP-hop на `/q`; требуется правильно настроить кеширование (не 301).
- Токены нужно хранить резервно: потеря `qr_token` означает потерю соответствия напечатанных кодов.

## Verification

Feature test `qr_scan_redirect`: `302`, `qr_scans+1`, отдельный `page_views`. QR decode smoke через jsqr+sharp. См. [TESTING.md](../../TESTING.md) TEST-08/09.
