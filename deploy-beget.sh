#!/usr/bin/env bash
# Деплой проекта «Книга памяти: Символы Победы» на Beget shared по SSH + tar.
# Запуск из Git Bash / WSL / Linux / macOS: bash deploy-beget.sh
#
# Обязательные переменные окружения:
#   BEGET_SSH_HOST     например "user@server" или SSH-алиас
#   BEGET_REMOTE_ROOT   абсолютный путь к проекту на сервере, например /home/user/qr-space
#
# Полезные опции:
#   BEGET_VENDOR_MODE=remote|local   где ставить vendor (по умолчанию remote)
#   BEGET_COMPOSER_BIN=composer2     бинарник Composer 2 на сервере
#   BEGET_PHP_BIN=php                бинарник PHP на сервере
#   BEGET_DRY_RUN=1                  только напечатать команды, без изменений

set -euo pipefail

usage() {
    cat <<'EOF'
Деплой проекта «Книга памяти: Символы Победы» на Beget shared по SSH + tar.
Запуск из Git Bash / WSL / Linux / macOS: bash deploy-beget.sh

Обязательные переменные окружения:
  BEGET_SSH_HOST     например "user@server" или SSH-алиас
  BEGET_REMOTE_ROOT  абсолютный путь к проекту на сервере, например /home/user/qr-space

Полезные опции:
  BEGET_VENDOR_MODE=remote|local   где ставить vendor (по умолчанию remote)
  BEGET_COMPOSER_BIN=composer2     бинарник Composer 2 на сервере
  BEGET_PHP_BIN=php                бинарник PHP на сервере
  BEGET_DRY_RUN=1                  только напечатать команды, без изменений
EOF
}

log() {
    printf '\n==> %s\n' "$*"
}

warn() {
    printf 'WARN: %s\n' "$*" >&2
}

fail() {
    printf 'ERROR: %s\n' "$*" >&2
    exit 1
}

require_cmd() {
    command -v "$1" >/dev/null 2>&1 || fail "Не найдена команда '$1'. Установите её или запустите скрипт в Git Bash/WSL."
}

run() {
    if [[ "$BEGET_DRY_RUN" == '1' ]]; then
        printf '[dry-run]'
        printf ' %q' "$@"
        printf '\n'
        return
    fi

    "$@"
}

ssh_run() {
    local remote_script="$1"

    if [[ "$BEGET_DRY_RUN" == '1' ]]; then
        printf '[dry-run] ssh %s -- %s\n' "$BEGET_SSH_HOST" "$remote_script"
        return
    fi

    ssh "$BEGET_SSH_HOST" "$remote_script"
}

remote_exec() {
    ssh_run "cd $BEGET_REMOTE_ROOT && $1"
}

upload_dir() {
    local source="$1"
    local destination="$2"
    shift 2
    local -a excludes=()

    for pattern in "$@"; do
        excludes+=(--exclude="$pattern")
    done

    if [[ "$BEGET_DRY_RUN" == '1' ]]; then
        printf '[dry-run] tar %s -C %s . | ssh %s tar -xf - -C %s\n' \
            "${excludes[*]}" "$source" "$BEGET_SSH_HOST" "$destination"
        return
    fi

    tar -cf - "${excludes[@]}" -C "$source" . | ssh "$BEGET_SSH_HOST" "tar -xf - -C $destination"
}

cleanup() {
    if [[ -n "${ARTIFACT_DIR:-}" && -d "$ARTIFACT_DIR" ]]; then
        rm -rf "$ARTIFACT_DIR"
    fi
}
trap cleanup EXIT

case "${1:-}" in
    -h|--help)
        usage
        exit 0
        ;;
    '')
        ;;
    *)
        fail "Неизвестный аргумент '$1'. Используйте --help."
        ;;
esac

BEGET_SSH_HOST="${BEGET_SSH_HOST:-}"
BEGET_REMOTE_ROOT="${BEGET_REMOTE_ROOT:-}"
BEGET_PHP_BIN="${BEGET_PHP_BIN:-php}"
BEGET_COMPOSER_BIN="${BEGET_COMPOSER_BIN:-composer2}"
BEGET_VENDOR_MODE="${BEGET_VENDOR_MODE:-remote}"
BEGET_DRY_RUN="${BEGET_DRY_RUN:-0}"

[[ -n "$BEGET_SSH_HOST" ]] || fail "Задайте BEGET_SSH_HOST (например user@server)."
[[ -n "$BEGET_REMOTE_ROOT" ]] || fail "Задайте BEGET_REMOTE_ROOT (абсолютный путь к проекту)."
[[ "$BEGET_SSH_HOST" =~ ^[A-Za-z0-9._@-]+$ ]] || fail "BEGET_SSH_HOST содержит недопустимые символы."
[[ "$BEGET_REMOTE_ROOT" =~ ^/[A-Za-z0-9._/-]+$ ]] || fail "BEGET_REMOTE_ROOT должен быть абсолютным путём без пробелов и кавычек."
[[ "$BEGET_REMOTE_ROOT" != '/' ]] || fail "BEGET_REMOTE_ROOT не может быть '/'."
[[ "$BEGET_PHP_BIN" =~ ^[A-Za-z0-9._/-]+$ ]] || fail "BEGET_PHP_BIN содержит недопустимые символы."
[[ "$BEGET_COMPOSER_BIN" =~ ^[A-Za-z0-9._/-]+$ ]] || fail "BEGET_COMPOSER_BIN содержит недопустимые символы."
[[ "$BEGET_VENDOR_MODE" == 'remote' || "$BEGET_VENDOR_MODE" == 'local' ]] || fail "BEGET_VENDOR_MODE должен быть remote или local."
[[ "$BEGET_DRY_RUN" == '0' || "$BEGET_DRY_RUN" == '1' ]] || fail "BEGET_DRY_RUN должен быть 0 или 1."

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"
[[ -f artisan && -f composer.json && -d public ]] || fail "Запустите скрипт из корня проекта «Книга памяти: Символы Победы»."

require_cmd npm
require_cmd ssh
require_cmd tar

if [[ "$BEGET_VENDOR_MODE" == 'local' ]]; then
    require_cmd composer
fi

log "Параметры деплоя"
printf '  server:      %s\n  remote root: %s\n  vendor:      %s\n  dry-run:     %s\n' \
    "$BEGET_SSH_HOST" "$BEGET_REMOTE_ROOT" "$BEGET_VENDOR_MODE" "$BEGET_DRY_RUN"

remote_preflight() {
    if [[ "$BEGET_DRY_RUN" == '1' ]]; then
        printf '[dry-run] пропущена проверка сервера (ssh не вызывается)\n'
        return
    fi

    log "Проверка сервера"
    local script
    script="cd $BEGET_REMOTE_ROOT && "
    script+="printf 'PHP: '; $BEGET_PHP_BIN -v | head -n 1 && "
    script+="$BEGET_PHP_BIN -r 'if (version_compare(PHP_VERSION, \"8.3.0\", \"<\")) { fwrite(STDERR, \"Нужен PHP >= 8.3\\n\"); exit(1); } echo \"PHP version OK\\n\";' && "
    script+="$BEGET_PHP_BIN -r '\$need = [\"pdo_mysql\", \"dom\", \"gd\", \"zip\", \"mbstring\", \"fileinfo\", \"bcmath\"]; \$missing = array_values(array_diff(\$need, array_map(\"strtolower\", get_loaded_extensions()))); if (\$missing) { fwrite(STDERR, \"Нет расширений: \" . implode(\", \", \$missing) . \"\\n\"); exit(1); } echo \"Расширения OK\\n\";' && "
    script+="test -f .env && echo '.env найден' || { echo 'Нет .env на сервере' >&2; exit 1; }; "
    script+="grep -q '^APP_DEBUG=false$' .env && echo 'APP_DEBUG=false OK' || echo 'Проверьте APP_DEBUG=false в .env' >&2; "
    script+="grep -Eq '^APP_URL=(http://localhost|http://127\\.)' .env && echo 'APP_URL похож на локальный — проверьте' >&2 || true; "
    script+="grep -q '^DB_CONNECTION=mysql$' .env && echo 'DB_CONNECTION=mysql OK' || echo 'Проверьте DB_CONNECTION в .env' >&2; "
    script+="test -d public && echo 'public/ найден' || { echo 'Нет public/ — проверьте docroot' >&2; exit 1; }; "
    if [[ "$BEGET_VENDOR_MODE" == 'remote' ]]; then
        script+="$BEGET_COMPOSER_BIN --version || { echo 'Composer 2 не найден; укажите BEGET_COMPOSER_BIN' >&2; exit 1; }; "
    fi

    script+="if command -v ffmpeg >/dev/null 2>&1; then ffmpeg -version | head -n 1; else echo 'ffmpeg не найден: видео-задачи будут failed (ожидаемо для shared)' >&2; fi; "
    script+="echo 'Cron: вручную проверьте php artisan schedule:run каждую минуту' >&2"

    ssh "$BEGET_SSH_HOST" "$script"
}

remote_preflight

log "Сборка ассетов локально"
run npm ci --ignore-scripts
run npm run build

if [[ "$BEGET_DRY_RUN" == '0' && ! -f public/build/manifest.json ]]; then
    fail "public/build/manifest.json не создан. Проверьте npm run build."
fi

SOURCE_DIR="$SCRIPT_DIR"
ARTIFACT_DIR=''

if [[ "$BEGET_VENDOR_MODE" == 'local' ]]; then
    log "Подготовка vendor в отдельном каталоге (рабочий vendor не трогаем)"
    ARTIFACT_DIR="$(mktemp -d)"
    (
        cd "$SCRIPT_DIR"
        tar -cf - \
            --exclude='.git' \
            --exclude='.env' \
            --exclude='node_modules' \
            --exclude='storage' \
            --exclude='public/storage' \
            --exclude='tests' \
            --exclude='*.log' \
            --exclude='vendor' \
            . | tar -xf - -C "$ARTIFACT_DIR"
    )
    (
        cd "$ARTIFACT_DIR"
        run composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
    )
    SOURCE_DIR="$ARTIFACT_DIR"
fi

CODE_EXCLUDES=('.git' '.env' 'node_modules' 'storage' 'public_html' 'public/storage' 'tests' '*.log')
if [[ "$BEGET_VENDOR_MODE" == 'remote' ]]; then
    CODE_EXCLUDES+=('vendor')
fi

log "Синхронизация кода"
upload_dir "$SOURCE_DIR" "$BEGET_REMOTE_ROOT" "${CODE_EXCLUDES[@]}"

log "Синхронизация public/ с очисткой старых ассетов"
remote_exec "rm -rf $BEGET_REMOTE_ROOT/public/build && mkdir -p $BEGET_REMOTE_ROOT/public/build"
upload_dir "$SOURCE_DIR/public" "$BEGET_REMOTE_ROOT/public" 'storage'

log "Команды на сервере"
remote_exec "mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs"

if [[ "$BEGET_VENDOR_MODE" == 'remote' ]]; then
    remote_exec "$BEGET_COMPOSER_BIN install --no-dev --prefer-dist --optimize-autoloader --no-interaction"
fi

remote_exec "$BEGET_PHP_BIN artisan migrate --force"
remote_exec "$BEGET_PHP_BIN artisan storage:link"
remote_exec "$BEGET_PHP_BIN artisan config:cache && $BEGET_PHP_BIN artisan view:cache"

log "Деплой-команды выполнены"
printf 'Далее вручную: проверить /q и /p, cron schedule:run, первого Super Admin и записать результат в TESTING.md.\n'
printf 'route:cache не включаем, пока в routes/web.php есть closure-маршруты.\n'
