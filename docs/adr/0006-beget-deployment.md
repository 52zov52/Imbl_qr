# ADR-0006 — Развёртывание на Beget

- **Status:** Accepted with caveats
- **Date:** 2026-11-23
- **Related:** [ADR-0002](0002-backend-laravel.md), [DEPLOYMENT.md](../../DEPLOYMENT.md)

## Context

Исследование Beget (ноябрь 2026):

- Laravel документирован с симлинком `public_html → public/`.
- Composer 2 должен быть установлен явно; по умолчанию может быть Composer 1.
- Примеры хостинга показывают PHP до 8.4; проект приведён к **PHP 8.4.1+** (Composer platform 8.4.1, `endroid/qr-code` 6.1.3). 8.5 не требуется.
- Cron документирован, но постоянные queue workers, FFmpeg и root **не подтверждены**.
- В ноябре 2026 был киберинцидент с частичным восстановлением; тарифы и доступность считаем непроверенными.
- Не предполагается, что у аккаунта есть S3/CDN/Redis/root/свой домен.

## Decision

Целевой простой режим V1 — **Beget shared как web-слой**: MySQL/MariaDB, собранные Vite-ассеты, session auth, database queue + cron. Всё, что требует долгоживущих процессов или root (queue worker, FFmpeg, системные пакеты), считается **негарантированным** и переносится на VPS/Docker/Kubernetes.

Правила:

1. Preflight PHP/Composer/extensions/cron/FFmpeg/S3/CDN/domain перед деплоем.
2. Production `.env` с `APP_DEBUG=false`, отдельный `APP_KEY`, MySQL, `QUEUE_CONNECTION=database`.
3. Node/npm — только build-time; production отдаёт `public/build`.
4. Видео без FFmpeg честно переходит в `failed`; при приоритете видео выбирается VPS.
5. Резервная копия + шифрованная offsite-копия обязательны из-за риска хостинга.
6. Ни один деплой не считается выполненным без зафиксированного smoke в [TESTING.md](../../TESTING.md).

## Consequences

**Positive**

- Низкий порог входа и простая эксплуатация web-части.
- Явно зафиксированы ограничения, чтобы не обещать FFmpeg/S3/CDN «из коробки».

**Negative / risks**

- Задержки queue и отказы FFmpeg на shared hosting.
- Нет zero-downtime и root-установки пакетов.
- Риск доступности/cenы после инцидента; требуется VPS fallback.

## Alternatives considered

- Сразу VPS/Docker — отвергнут как обязательный вариант для V1: дороже и сложнее, но остаётся рекомендуемым при приоритете видео.
- Laravel Cloud — не используется: пользователь ориентирован на Beget; навыки Cloud-деплоя здесь не применяются.

## Verification

DEPLOYMENT checklist и TEST-23. Реально выполнены только локальные `bash -n` и два dry-run `deploy-beget.sh` (TEST-39, TEST-43). Реальный деплой, preflight на Beget, cron, `/q` → `/p`, production-нагрузка и security audit — «не выполнено».
