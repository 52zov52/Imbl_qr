# ADR-0003 — Структурированная модель страницы

- **Status:** Accepted
- **Date:** 2026-11-23
- **Related:** [ADR-0001](0001-editor-choice.md), [ARCHITECTURE.md](../../ARCHITECTURE.md)

## Context

Публичная страница должна рендериться одинаково при любом наборе правок, не исполнять пользовательский JS и сохраняться в версиях. Произвольный HTML/JS-блок даёт максимальную гибкость редактору, но делает безопасный рендер и диффы почти невозможными.

## Decision

Принимается **версионированный JSON-документ `schema version 1`**:

- дерево узлов разрешённых типов (`root`, `section`, `column`, `heading`, `text`, `gallery`, `slider`, `embed`, `group` и др.);
- у узла — `id`, `type`, `visible`, `locked`, `styles`, `props`, `responsive`, `children`;
- `responsive` — только `desktop/tablet/mobile`;
- серверная нормализация через `PageDocument::normalize()` на каждом входе;
- rich text — allowlist `RichTextSanitizer`; URL — `SafeUrl`; стили — `StyleCompiler`;
- лимиты: 500 узлов, глубина 12, длина строк/массивов ограничена;
- произвольные ключи (`__proto__`, `constructor`, `prototype`) и произвольный CSS отбрасываются.

## Consequences

**Positive**

- Детерминированный безопасный рендер и простая проверка XSS.
- Документ diff-ится, версионируется и переносится между окружениями.
- Редактор и рендерер используют один контракт.

**Negative**

- Нельзя «вставить свой HTML» — это осознанное ограничение продукта.
- Новый тип блока требует изменения allowlist, нормализации, редактора и рендерера.
- Эволюция схемы требует миграции документов или поддержки нескольких версий.

## Alternatives considered

- HTML-blob + sanitizer на рендере — отвергнут: непредсказуемые стили и огромная поверхность XSS.
- Полностью фиксированные шаблоны без блоков — отвергнуты: нет гибкости редактора.

## Verification

Unit: normalize/sanitize/URL/style. Feature: публичный рендер из `published_document`, XSS-пейлоады. См. [TESTING.md](../../TESTING.md) TEST-06/10/11.
