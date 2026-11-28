# SECURITY — честный аудит-чеклист

> **Не является чистым отчётом внешнего аудита.** Локальные проверки выполнены 2026-11-23, результаты зафиксированы в [TESTING.md](TESTING.md). Production-деплой, security headers, semgrep, axe/Lighthouse и реальный load test не выполнялись. До закрытия открытых пунктов релиз 0.1.0 не считается готовым к production.

## 1. Scope

Проверено локально: маршруты и контроллеры, admin UI, React editor, публичный рендер, QR, media, analytics, backups, feature/unit тесты, `composer audit`, `npm audit`, browser smoke (auth/editor/public), CSRF-negative, role matrix.

Не проверено: Beget-окружение, production HTTPS headers, WAF/IDS, S3/CDN/Redis, persistent workers, реальный деплой, external penetration test.

## 2. Threat model

| Актив | Злоумышленник | Возможный путь | Митигация | Статус |
|---|---|---|---|---|
| Аккаунты Super Admin | Аноним из интернета | Перебор пароля на `/admin/login` | `throttle:login` (5/min), hashed passwords, forced change | ✅ Локально проверено; production не проверен |
| `draft_document` / `published_document` | Admin с правами редактора | XSS через rich text/URL/style | `PageDocument::normalize`, `RichTextSanitizer`, `SafeUrl`, `StyleCompiler` | ✅ Unit/feature + browser smoke |
| `published_document` snapshot | Admin | Правка снимка без публикации | `PageService` меняет только draft; publication append-only | ✅ Feature + browser publish |
| QR токены | Аноним | Подбор/перехват, переориентация цели | 32-char token, immutable target `/q/{token}` | ✅ Feature test; энтропия проверена чтением кода |
| Медиа | Admin/внешний загрузчик | SVG XSS, oversized file, malicious MIME | SVG sanitize, MIME allowlist, 100/600 MB limits, client-side size guard | ⚠️ Тесты есть; SVG parser-based whitelist не внедрён |
| Аналитика | Бот/сканер | Искажение счётчиков, сбор raw IP | Bot filter, salted hashes, visitor dedupe | ✅ Feature + DB schema без raw IP/UA/cookie |
| Бэкапы | Compromised shared host | Кража архива с тем же сервером | Private disk, manifest | ⚠️ Offsite/шифрование/restore drill не сделаны |
| Очередь/FFmpeg | Admin, загрузивший видео | Процесс с неограниченными ресурсами | `Process` argv array + timeout; по умолчанию original без FFmpeg, в режиме `queue` — Failed без FFmpeg и watchdog для зависших заданий | ⚠️ Env/resource limits не проверены |

## 3. OWASP Top 10 (2021)

| Категория | Что есть | Осталось |
|---|---|---|
| A01 Broken Access Control | `web` + `auth` + `admin` + `password.changed` + `superadmin`, `PagePolicy`/`UserPolicy`, role matrix tests | Production verification; object-level coverage расширять при новых действиях |
| A02 Cryptographic Failures | Passwords hashed, CSPRNG tokens, `APP_KEY` в хешах аналитики | Backup encryption/offsite; ротация `APP_KEY` не описана (**SEC-03**) |
| A03 Injection | Parameterized Eloquent, allowlist sanitizers, безопасный рендер | SVG regex-based (**SEC-04**); manifest теперь MySQL-safe |
| A04 Insecure Design | Нет self-registration/recovery; forced change; независимые страницы | Abuse limits для backup/publish уточнять по окружению (**SEC-02**) |
| A05 Security Misconfiguration | CSRF web middleware; `APP_DEBUG=false` для production config | CSP и security headers, `route:cache` caveat, directory listing — не проверены (**SEC-06**) |
| A06 Vulnerable Components | Lockfiles есть; `composer audit` и `npm audit --omit=dev` — 0 уязвимостей | Повторять в CI |
| A07 Identification & Auth Failures | Session auth, blocked/logout, forced change, 401 JSON для API | Session rotation на privilege change не проверен (**SEC-08**) |
| A08 Software & Data Integrity | `Process` argv array, версия документа, append-only публикации | Checksum/signature архива (**SEC-09**) |
| A09 Logging & Monitoring Failures | `AuditService`, `audit_logs`, `ip_hash` | Alerting, log retention, проверка секретов в логах (**SEC-10**) |
| A10 SSRF | `SafeUrl` блокирует IP/local/неразрешённые схемы; embed host allowlist | Поведение embed/VK и redirect re-check не проверялись (**SEC-05**) |

## 4. Known open items

| ID | Severity | Проблема | Статус на 2026-11-23 |
|---|---|---|---|
| SEC-01 | High | Несанкционированный доступ к users/settings/audit/backups | ✅ Закрыт: middleware + policies + feature tests; browser 401 для API |
| SEC-02 | High | Rate limiting login/upload/editor | ✅ Закрыт локально: `login` 5/min, `uploads` 30/min, `editor-writes` 120/min; production не проверен |
| SEC-03 | High | Offsite/шифрование бэкапов, restore drill | ⚠️ Открыт: `backup:run` создаёт архив, manifest MySQL-safe; offsite/restore нет |
| SEC-04 | Medium | Regex-based SVG sanitizer | ⚠️ Открыт: payload-тесты есть, parser-based whitelist нет |
| SEC-05 | Medium | XSS/URL allowlist тесты | ✅ Закрыт локально: unit data providers + feature XSS + browser render |
| SEC-06 | Medium | Security headers/CSP | ⚠️ Открыт |
| SEC-07 | Medium | Dependency audit | ✅ Закрыт: 0 advisories/vulnerabilities |
| SEC-08 | Medium | CSRF/API auth | ✅ Закрыт локально: curl POST без токена → 419; свежий origin API → 401 |
| SEC-09 | Low | Checksum архива | ⚠️ Открыт |
| SEC-10 | Low | Alerting по failed jobs/backups | ⚠️ Открыт |
| SEC-11 | Low | Geometria license | ✅ шрифт не встроен; используется Instrument Sans/system fallback |
| SEC-12 | Info | Beget shared/инцидент 11/2026 | ⚠️ Открыт: тарифы и доступность не проверены |

## 5. Verification checklist

Команды и результаты — в [TESTING.md](TESTING.md), разделы 5 и 8.

## 6. Verified clean

- `composer audit --format=json`: `{"advisories":[]}`.
- `npm audit --omit=dev --json`: `total: 0`.
- Role matrix: admin denied users/settings/audit/backups, super admin allowed; API анониму отдаёт 401.
- CSRF: POST без токена и без `Sec-Fetch-Site: same-origin` → 419.
- Пароли хешируются; токены генерируются CSPRNG; аналитика хранит только хеши.
- `RichTextSanitizer`/`SafeUrl` отклоняют script/on*/javascript:/IP/local; рендер не исполняет JS.
- `MediaService` лимитирует MIME и размеры; SVG санитизируется до записи.
- `ProcessVideo` при отсутствии FFmpeg ставит `MediaStatus::Failed`.

## 7. Assessment

**Production release: пока нет.** Локальная разработка и верификация завершены, но перед релизом нужны SEC-03, SEC-06 и SEC-10 либо явное принятие риска владельцем с записью в CHANGELOG. Результаты проверок заносятся в [TESTING.md](TESTING.md).
