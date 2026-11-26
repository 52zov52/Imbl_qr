# ADR-0005 — Хранилище медиа и CDN

- **Status:** Accepted
- **Date:** 2026-11-23
- **Related:** [ADR-0006](0006-beget-deployment.md), [ARCHITECTURE.md](../../ARCHITECTURE.md)

## Context

Нужны изображения, видео, аудио и документы; изображения — с вариантами; видео — с poster/SD/HD через FFmpeg. Beget shared не даёт гарантий root/FFmpeg/S3/CDN. Node на production не нужен.

## Decision

- Flysystem disks: `public` (локальный по умолчанию), опциональный S3-совместимый disk, приватный `backups` disk. Выбор через env (`MEDIA_DISK`, `BACKUP_DISK`, S3_*).
- Пути: `media/{kind}/Y/m/{uuid}.{ext}`; MIME-allowlist; image ≤100 MB, video ≤250 MB.
- SVG санитизируется **до записи**; растровые изображения получают WebP-варианты `thumb/sm/md/lg` через GD.
- Видео обрабатывается очередью `ProcessVideo` (poster, SD 480p, HD 720p). Если FFmpeg недоступен — `MediaStatus::Failed` с причиной, never `ready`.
- URLs генерируются через `Storage::url()`, чтобы CDN можно было добавить позже без изменения модели данных. Для локального `public` disk база задаётся `MEDIA_BASE_URL=/storage`, поэтому в БД и редакторе хранятся относительные пути; внешние disk/CDN продолжают использовать абсолютные адреса из своей конфигурации.
- Бэкап копируется на отдельный disk + шифрованная offsite-копия вручную/по расписанию.

## Consequences

**Positive**

- Один интерфейс для local/S3; нет жёсткой привязки к провайдеру.
- Медиа-зависимости включаются только при реальной необходимости.
- Честный `failed`-статус позволяет показать проблему пользователю, а не молча отдать битое видео.

**Negative**

- На локальном disk медиа нужно включать в бэкап и следить за symlink `public/storage`.
- Инвалидация CDN-кэша не проектируется в V1.
- На Beget shared видео, скорее всего, останется в `failed` без VPS/FFmpeg.

## Alternatives considered

- Обязательный S3/CDN с первого дня — отвергнут: не подтверждено наличие у аккаунта.
- Хранить видео только на локальном диске без обработки — отвергнут: нет poster/адаптивных вариантов.

## Verification

Feature tests upload limits/SVG/variants/FFmpeg-missing; smoke `Storage::url()`. См. [TESTING.md](../../TESTING.md) TEST-12/13/14 и [BACKUP.md](../../BACKUP.md).
