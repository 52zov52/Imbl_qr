# ADR-0005 — Хранилище медиа и CDN

- **Status:** Accepted
- **Date:** 2026-11-23
- **Related:** [ADR-0006](0006-beget-deployment.md), [ARCHITECTURE.md](../../ARCHITECTURE.md)

## Context

Нужны изображения, видео, аудио и документы; изображения — с вариантами; видео — с poster/SD/HD через FFmpeg. Beget shared не даёт гарантий root/FFmpeg/S3/CDN, поэтому видео должно оставаться пригодным к использованию и без обработчика. Node на production не нужен.

## Decision

- Flysystem disks: `public` (локальный по умолчанию), опциональный S3-совместимый disk, приватный `backups` disk. Выбор через env (`MEDIA_DISK`, `BACKUP_DISK`, S3_*).
- Пути: `media/{kind}/Y/m/{uuid}.{ext}`; MIME-allowlist; image ≤100 MB, video ≤600 MB.
- SVG санитизируется **до записи**; растровые изображения получают WebP-варианты `thumb/sm/md/lg` через GD.
- По умолчанию (`MEDIA_VIDEO_MODE=original`) видео сохраняется как оригинал и сразу получает `MediaStatus::Ready` без poster/SD/HD; причина отсутствия обработки записывается в метаданные.
- При `MEDIA_VIDEO_MODE=queue` видео обрабатывается очередью `ProcessVideo` (poster, SD 480p, HD 720p). Если FFmpeg недоступен — `MediaStatus::Failed` с причиной, never `ready`. Если воркер не взял задание за таймаут, `media:fail-stale-processing` ставит `Failed`; в режиме `original` зависшие ассеты переводятся в `ready` с оригиналом.
- URLs генерируются через `Storage::url()`, чтобы CDN можно было добавить позже без изменения модели данных. Для локального `public` disk база задаётся `MEDIA_BASE_URL=/storage`, поэтому в БД и редакторе хранятся относительные пути; внешние disk/CDN продолжают использовать абсолютные адреса из своей конфигурации.
- Бэкап копируется на отдельный disk + шифрованная offsite-копия вручную/по расписанию.

## Consequences

**Positive**

- Один интерфейс для local/S3; нет жёсткой привязки к провайдеру.
- Медиа-зависимости включаются только при реальной необходимости.
- Видео можно вставить в страницу сразу, даже на хостинге без FFmpeg и воркера; статус не висит в `processing`.
- Честный `failed`-статус в режиме `queue` показывает проблему пользователю, а не молча отдаёт битое видео.

**Negative**

- На локальном disk медиа нужно включать в бэкап и следить за symlink `public/storage`.
- Инвалидация CDN-кэша не проектируется в V1.
- В режиме `original` нет poster и адаптивных вариантов; трафик и совместимость зависят от исходного файла.
- На Beget shared режим `queue` без VPS/FFmpeg почти всегда даст `failed`.

## Alternatives considered

- Обязательный S3/CDN с первого дня — отвергнут: не подтверждено наличие у аккаунта.
- Обязательная FFmpeg-обработка всех видео — сохранена как опция `queue` для окружений с бинарником и воркером; по умолчанию не включена, чтобы видео не застревало в `processing`.

## Verification

Feature tests upload limits/SVG/variants/FFmpeg-missing; smoke `Storage::url()`. См. [TESTING.md](../../TESTING.md) TEST-12/13/14 и [BACKUP.md](../../BACKUP.md).
