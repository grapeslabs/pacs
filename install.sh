#!/bin/bash
set -euo pipefail

RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'; BLUE='\033[0;34m'; NC='\033[0m'
log()  { printf '%b[INSTALL]%b %s\n' "$GREEN" "$NC" "$1"; }
warn() { printf '%b[INSTALL] ВНИМАНИЕ:%b %s\n' "$YELLOW" "$NC" "$1"; }
err()  { printf '%b[INSTALL] ОШИБКА:%b %s\n' "$RED" "$NC" "$1" >&2; exit 1; }

VERSION="v1.3.0"
INSTALL_DIR="/opt/pacs"
DOMAIN=""
DB_USER="pacs"
DB_NAME="pacs"
DB_PASS=""
ADB_NAME="pacs-frg"
ADB_PASS=""
LPR_DB_NAME="pacs-lpr"
LPR_DB_PASS=""
SUPERVISOR_PASS=""
MEDIA_ENABLED=""
WEBRTC_PUBLIC_IP=""
WEBRTC_UDP_PORT="8189"
ANALYTIC_ENABLED=""
LPR_ENABLED=""
ADMIN_EMAIL=""
ADMIN_PASSWORD=""
DB_DATA_DIR=""
MEDIA_DATA_DIR=""
DB_VOLUMES="app_database analytic_database lpr_database redis_data"
MEDIA_VOLUMES="media_streams analytic_captured_images analytic_thumbnails analytic_crossings analytic_person_photos lpr_events public_storage"
VOLUMES_COMPOSE_FILE="docker-compose.volumes.yml"
NONINTERACTIVE="false"
MODE=""
TARBALL_URL_TEMPLATE="https://github.com/grapeslabs/pacs/releases/download/%s/pacs.tar.gz"
gen_pass() {
    od -An -tx1 -N16 /dev/urandom | tr -d ' \n'
}

gen_app_key() {
    printf 'base64:%s' "$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
}

detect_ip() {
    ip route get 1.1.1.1 2>/dev/null \
        | awk '{for(i=1;i<=NF;i++) if($i=="src"){print $(i+1); exit}}'
}
to_bool() {
    case "$(echo "${1:-}" | tr '[:upper:]' '[:lower:]')" in
        y|yes|да|true|1) echo "true" ;;
        *)               echo "false" ;;
    esac
}

TTY="/dev/tty"
have_tty() { [ "$NONINTERACTIVE" = "false" ] && [ -e "$TTY" ] && [ -r "$TTY" ]; }

ask() {
    local prompt="$1" default="$2" answer=""
    if have_tty; then
        printf "%b" "${BLUE}? ${prompt}${NC}" > "$TTY"
        [ -n "$default" ] && printf " [%s]" "$default" > "$TTY"
        printf ": " > "$TTY"
        IFS= read -r answer < "$TTY" || answer=""
    fi
    echo "${answer:-$default}"
}

ask_yesno() {
    local prompt="$1" default="$2" answer
    answer="$(ask "$prompt (да/нет)" "$default")"
    to_bool "$answer"
}

ask_bool_or() {
    local var="$1" prompt="$2" default="$3" fallback="$4" answer
    eval "[ -n \"\$$var\" ]" && return 0
    if have_tty; then
        answer="$(ask "$prompt (да/нет)" "$default")"
        eval "$var=\"\$(to_bool \"\$answer\")\""
    else
        eval "$var=\"\$fallback\""
    fi
}

parse_args() {
    while [ $# -gt 0 ]; do
        local key="$1" val=""
        case "$key" in
            -y|--non-interactive|--non_interactive)
                NONINTERACTIVE="true"; shift; continue ;;
            --fresh|--reinstall)
                MODE="fresh"; shift; continue ;;
            --*=*)
                val="${key#*=}"; key="${key%%=*}" ;;
            --*)
                val="${2:-}"; shift ;;
            *)
                warn "Неизвестный аргумент: $key"; shift; continue ;;
        esac
        key="$(echo "$key" | tr '_' '-')"
        case "$key" in
            --version)         VERSION="$val" ;;
            --dir)             INSTALL_DIR="$val" ;;
            --domain)          DOMAIN="$val" ;;
            --db-password)     DB_PASS="$val" ;;
            --adb-password)    ADB_PASS="$val" ;;
            --lpr-db-password) LPR_DB_PASS="$val" ;;
            --media-server)    MEDIA_ENABLED="$(to_bool "$val")" ;;
            --webrtc-ip)       WEBRTC_PUBLIC_IP="$val" ;;
            --analytic)        ANALYTIC_ENABLED="$(to_bool "$val")" ;;
            --lpr)             LPR_ENABLED="$(to_bool "$val")" ;;
            --admin-email)     ADMIN_EMAIL="$val" ;;
            --admin-password)  ADMIN_PASSWORD="$val" ;;
            --db-dir)          DB_DATA_DIR="$val" ;;
            --media-dir)       MEDIA_DATA_DIR="$val" ;;
            *)                 warn "Неизвестный флаг: $key" ;;
        esac
        shift
    done
}

OS_ID=""; PKG=""
detect_os() {
    [ -r /etc/os-release ] || err "Не удалось определить ОС (нет /etc/os-release)."
    OS_ID="$(. /etc/os-release; echo "${ID:-unknown}")"
    local pretty; pretty="$(. /etc/os-release; echo "${PRETTY_NAME:-$OS_ID}")"
    if command -v apt-get >/dev/null 2>&1;  then PKG="apt"
    elif command -v dnf   >/dev/null 2>&1;  then PKG="dnf"
    elif command -v yum   >/dev/null 2>&1;  then PKG="yum"
    elif command -v apk   >/dev/null 2>&1;  then PKG="apk"
    else err "Поддерживаются только системы с apt/dnf/yum/apk. Обнаружено: ${OS_ID}"
    fi
    log "ОС: ${pretty}, пакетный менеджер: $PKG"
}

pkg_update_upgrade() {
    log "Обновление системы и установка зависимостей..."
    case "$PKG" in
        apt)
            export DEBIAN_FRONTEND=noninteractive
            apt-get update -y
            apt-get upgrade -y
            apt-get install -y tar cron curl ca-certificates sysstat smartmontools iproute2
            ;;
        dnf|yum)
            $PKG -y update
            $PKG -y install tar cronie curl ca-certificates sysstat smartmontools iproute
            ;;
        apk)
            apk update
            apk upgrade
            apk add --no-cache bash tar curl ca-certificates sysstat smartmontools iproute2 util-linux
            ;;
    esac
}

ensure_root() {
    if [ "$(id -u)" -ne 0 ]; then
        err "Скрипт нужно запускать от root (или через sudo)."
    fi
}

ensure_docker() {
    if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
        log "Docker и docker compose уже установлены."
        return
    fi
    log "Установка Docker (get.docker.com)..."
    curl -fsSL --http1.1 https://get.docker.com | bash
    if [ "$PKG" = "apk" ]; then
        rc-update add docker boot 2>/dev/null || true
        rc-service docker start 2>/dev/null || service docker start 2>/dev/null || true
    else
        systemctl enable --now docker 2>/dev/null || true
    fi
    command -v docker >/dev/null 2>&1 || err "Не удалось установить Docker."
}

ensure_cron_running() {
    case "$PKG" in
        apt)     systemctl enable --now cron   2>/dev/null || service cron start  2>/dev/null || true ;;
        dnf|yum) systemctl enable --now crond  2>/dev/null || service crond start 2>/dev/null || true ;;
        apk)     rc-update add crond default 2>/dev/null || true
                 rc-service crond start 2>/dev/null || service crond start 2>/dev/null || true ;;
    esac
}

download_project() {
    local url
    url="$(printf "$TARBALL_URL_TEMPLATE" "$VERSION")"
    log "Скачивание проекта $VERSION из $url"
    mkdir -p "$INSTALL_DIR"
    curl -fL --http1.1 "$url" | tar -xz --strip-components=1 -C "$INSTALL_DIR"
    [ -f "$INSTALL_DIR/start.sh" ] || err "В архиве не найден start.sh - неверная структура релиза."
    log "Проект распакован в $INSTALL_DIR"
}

collect_params() {
    [ -n "$DB_PASS" ]     || DB_PASS="$(gen_pass)"
    [ -n "$ADB_PASS" ]    || ADB_PASS="$(gen_pass)"
    [ -n "$LPR_DB_PASS" ] || LPR_DB_PASS="$(gen_pass)"
    [ -n "$SUPERVISOR_PASS" ] || SUPERVISOR_PASS="$(gen_pass)"

    if have_tty; then
        while :; do
            [ -n "$DOMAIN" ] || DOMAIN="$(ask "Домен проекта (Enter - пропустить, тогда http://<IP>:8888)" "")"
            { [ -z "$DOMAIN" ] || validate_domain "$DOMAIN"; } && break
            warn "Некорректный домен: $DOMAIN (пример: pacs.example.com)"
            DOMAIN=""
        done
    elif [ -n "$DOMAIN" ] && ! validate_domain "$DOMAIN"; then
        err "Некорректный домен: $DOMAIN (пример: pacs.example.com)"
    fi

    ask_bool_or MEDIA_ENABLED    "Включить модуль работы с камерами (медиа-сервер)?" "no" "false"
    ask_bool_or ANALYTIC_ENABLED "Включить модуль видеоаналитики лиц?"              "no" "false"
    ask_bool_or LPR_ENABLED      "Включить модуль видеоаналитики ГРЗ?"              "no" "false"

    warn_media_requirement
    collect_webrtc_ip
    collect_data_dirs
}

check_data_dir() {
    local dir="$1" vols="$2" v
    case "$dir" in
        /*) ;;
        *) echo "путь должен быть абсолютным"; return 1 ;;
    esac
    case "${dir%/}/" in
        "${INSTALL_DIR%/}/"*) echo "каталог не может находиться внутри $INSTALL_DIR"; return 1 ;;
    esac
    for v in $vols; do
        if [ -d "$dir/$v" ] && [ -n "$(ls -A "$dir/$v" 2>/dev/null)" ]; then
            echo "каталог $dir/$v не пуст (данные прошлой установки?) - очистите его или укажите другой путь"
            return 1
        fi
    done
}

ask_data_dir() {
    local var="$1" prompt="$2" vols="$3" dir reason
    eval "dir=\"\$$var\""
    if [ -n "$dir" ] || ! have_tty; then
        [ -z "$dir" ] && return 0
        reason="$(check_data_dir "$dir" "$vols")" || err "$dir: $reason"
        eval "$var=\"\${dir%/}\""
        return 0
    fi
    while :; do
        dir="$(ask "$prompt (Enter - хранить в /var/lib/docker/volumes)" "")"
        [ -z "$dir" ] && return 0
        reason="$(check_data_dir "$dir" "$vols")" && break
        warn "$dir: $reason"
    done
    eval "$var=\"\${dir%/}\""
}

collect_data_dirs() {
    if have_tty && [ -z "$DB_DATA_DIR" ] && [ -z "$MEDIA_DATA_DIR" ]; then
        echo
        log "Данные можно разместить на отдельных дисках: базы данных - на быстром (SSD),"
        log "медиа (архив видео, кадры, фото) - на ёмком. Укажите каталог на смонтированном диске."
    fi
    ask_data_dir DB_DATA_DIR    "Каталог для баз данных"                 "$DB_VOLUMES"
    ask_data_dir MEDIA_DATA_DIR "Каталог для медиа (видео, кадры, фото)" "$MEDIA_VOLUMES"
}

write_volume_entries() {
    local dir="$1" vols="$2" v
    [ -n "$dir" ] || return 0
    for v in $vols; do
        mkdir -p "$dir/$v"
        printf '  %s:\n    driver: local\n    driver_opts:\n      type: none\n      o: bind\n      device: "%s"\n' "$v" "$dir/$v"
    done
}

log_data_dir() {
    [ -n "$2" ] || return 0
    log "$1: $2 (свободно $(df -hP "$2" 2>/dev/null | awk 'NR==2{print $4}'))"
}

configure_volumes() {
    local f="$INSTALL_DIR/$VOLUMES_COMPOSE_FILE"
    rm -f "$f"
    if [ -z "$DB_DATA_DIR" ] && [ -z "$MEDIA_DATA_DIR" ]; then
        set_env COMPOSE_FILE "docker-compose.production.yml"
        return 0
    fi
    { echo "volumes:"
      write_volume_entries "$DB_DATA_DIR"    "$DB_VOLUMES"
      write_volume_entries "$MEDIA_DATA_DIR" "$MEDIA_VOLUMES"
    } > "$f"
    set_env COMPOSE_FILE "docker-compose.production.yml:$VOLUMES_COMPOSE_FILE"
    log_data_dir "Базы данных" "$DB_DATA_DIR"
    log_data_dir "Медиа"       "$MEDIA_DATA_DIR"
}

validate_ipv4() {
    printf '%s' "$1" | grep -qE '^([0-9]{1,3}\.){3}[0-9]{1,3}$' || return 1
    local IFS='.' octet
    for octet in $1; do
        [ "$octet" -le 255 ] || return 1
    done
}

collect_webrtc_ip() {
    [ "$MEDIA_ENABLED" = "true" ] || return 0

    if [ -n "$WEBRTC_PUBLIC_IP" ]; then
        validate_ipv4 "$WEBRTC_PUBLIC_IP" || err "Некорректный IP для WebRTC: $WEBRTC_PUBLIC_IP (пример: 192.168.1.10)"
        return 0
    fi

    local detected
    detected="$(detect_ip || true)"

    if ! have_tty; then
        WEBRTC_PUBLIC_IP="$detected"
        if [ -n "$WEBRTC_PUBLIC_IP" ]; then
            log "IP для WebRTC определён автоматически: $WEBRTC_PUBLIC_IP"
        else
            warn "Не удалось определить IP для WebRTC - видео пойдёт через резервный HLS."
        fi
        return 0
    fi

    echo
    log "Просмотр видео в реальном времени (видеостены, режим LIVE) идёт по WebRTC напрямую"
    log "на порт ${WEBRTC_UDP_PORT}/udp, минуя веб-сервер. Нужен адрес, по которому этот сервер"
    log "доступен операторам: за NAT это внешний адрес, а не локальный."

    while :; do
        WEBRTC_PUBLIC_IP="$(ask "IP-адрес сервера для WebRTC (Enter - пропустить, видео пойдёт через HLS с задержкой)" "$detected")"
        if [ -z "$WEBRTC_PUBLIC_IP" ]; then
            warn "WebRTC не настроен: видеостены и LIVE будут работать через резервный HLS (задержка ~30 секунд)."
            warn "Позже это правится в .env (MEDIA_SERVER_WEBRTC_PUBLIC_IP) и перезапуском ./start.sh."
            break
        fi
        validate_ipv4 "$WEBRTC_PUBLIC_IP" && break
        warn "Некорректный IP: $WEBRTC_PUBLIC_IP (пример: 192.168.1.10)"
    done
}

warn_media_requirement() {
    if [ "$MEDIA_ENABLED" != "true" ] && { [ "$ANALYTIC_ENABLED" = "true" ] || [ "$LPR_ENABLED" = "true" ]; }; then
        warn "Для работы модулей видеоаналитики требуется медиа-сервер, но он выключен."
        if have_tty && [ "$(ask_yesno "Включить медиа-сервер автоматически?" "yes")" = "true" ]; then
            MEDIA_ENABLED="true"
            log "Медиа-сервер включён."
        fi
    fi
}

env_quote() {
    case "$1" in
        ''|*[!A-Za-z0-9._/:@%+-]*)
            printf '"%s"' "$(printf '%s' "$1" | sed -e 's/[\\"$`]/\\&/g')" ;;
        *)
            printf '%s' "$1" ;;
    esac
}

set_env() {
    local k="$1" v="$2" f="$INSTALL_DIR/.env" q
    q="$(env_quote "$v")"
    grep -qE "^${k}=" "$f" && sed -i "/^${k}=/d" "$f"
    printf '%s=%s\n' "$k" "$q" >> "$f"
}

validate_domain() {
    printf '%s' "$1" | grep -qE '^([a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,}$'
}

apply_domain_env() {
    if [ -n "$DOMAIN" ]; then
        set_env DOCKER_DOMAIN "$DOMAIN"
        local cert="${ADMIN_EMAIL:-$1}"
        [ -n "$cert" ] && set_env CERT_ADMIN_EMAIL "$cert"
        URL="https://$DOMAIN"
    else
        set_env DOCKER_DOMAIN ""
        URL="http://$(detect_ip || echo '<IP-сервера>'):8888"
    fi
    set_env APP_URL "$URL"
}

configure_env() {
    log "Настройка .env..."
    [ -f "$INSTALL_DIR/.env.production.example" ] || err "Не найден .env.production.example в релизе."
    cp "$INSTALL_DIR/.env.production.example" "$INSTALL_DIR/.env"

    set_env APP_KEY           "$(gen_app_key)"

    set_env DB_DATABASE       "$DB_NAME"
    set_env DB_USERNAME       "$DB_USER"
    set_env DB_PASSWORD       "$DB_PASS"

    set_env MEDIA_SERVER_ENABLED           "$MEDIA_ENABLED"
    set_env MEDIA_SERVER_WEBRTC_PUBLIC_IP  "$WEBRTC_PUBLIC_IP"
    set_env MEDIA_SERVER_WEBRTC_UDP_PORT   "$WEBRTC_UDP_PORT"
    set_env ANALYTIC_ENABLED     "$ANALYTIC_ENABLED"
    set_env LPR_ENABLED          "$LPR_ENABLED"

    set_env ADB_USERNAME      "postgres"
    set_env ADB_DATABASE      "$ADB_NAME"
    set_env ADB_PASSWORD      "$ADB_PASS"

    set_env LPR_DB_USERNAME   "postgres"
    set_env LPR_DB_DATABASE   "$LPR_DB_NAME"
    set_env LPR_DB_PASSWORD   "$LPR_DB_PASS"

    set_env SUPERVISOR_HTTP_USER "supervisor"
    set_env SUPERVISOR_HTTP_PASS "$SUPERVISOR_PASS"

    set_env APP_VERSION       "${VERSION#v}"
    configure_volumes

    apply_domain_env "admin@$DOMAIN"
}

purge_install() {
    [ -d "$INSTALL_DIR" ] || return 0
    log "Очистка предыдущей установки в $INSTALL_DIR..."
    cd /
    if [ -f "$INSTALL_DIR/docker-compose.production.yml" ] || [ -f "$INSTALL_DIR/.env" ]; then
        local dc="docker compose"
        docker compose version >/dev/null 2>&1 || dc="docker-compose"
        ( cd "$INSTALL_DIR" && $dc down -v --remove-orphans 2>/dev/null ) || true
    fi
    rm -rf "$INSTALL_DIR"
}

start_stack() {
    log "Запуск контейнеров (start.sh)..."
    cd "$INSTALL_DIR"
    chmod +x start.sh
    if ! ./start.sh; then
        warn "start.sh завершился с ошибкой - выполняю очистку установки."
        purge_install
        err "Установка прервана: контейнеры не поднялись. Каталог $INSTALL_DIR удалён."
    fi
}

create_admin() {
    if [ -z "$ADMIN_EMAIL" ]; then
        local default_email="admin@${DOMAIN:-pacs.local}"
        ADMIN_EMAIL="$(have_tty && ask "E-mail администратора" "$default_email" || echo "$default_email")"
    fi
    [ -n "$ADMIN_PASSWORD" ] || ADMIN_PASSWORD="$(gen_pass)"

    log "Ожидание готовности приложения и применения миграций..."
    cd "$INSTALL_DIR"
    local ok="false" i
    for i in $(seq 1 60); do
        if docker compose exec -T php php artisan migrate:status >/dev/null 2>&1; then
            ok="true"; break
        fi
        sleep 5
    done
    [ "$ok" = "true" ] || warn "Приложение не подтвердило готовность за отведённое время - пробую создать пользователя всё равно."

    log "Создание администратора $ADMIN_EMAIL..."
    docker compose exec -T php php artisan moonshine:user \
        --username="$ADMIN_EMAIL" \
        --name="Администратор" \
        --password="$ADMIN_PASSWORD" \
        || warn "Не удалось автоматически создать пользователя. Создайте вручную: docker compose exec php php artisan moonshine:user"
}

setup_cron() {
    log "Настройка мониторинга (crontab)..."
    ensure_cron_running
    chmod +x "$INSTALL_DIR/monitor.sh" 2>/dev/null || true
    if [ ! -f "$INSTALL_DIR/monitor.sh" ]; then
        warn "monitor.sh не найден в релизе - мониторинг не настроен."
        return
    fi
    local marker="# grapespacs-monitor"
    ( crontab -l 2>/dev/null | grep -v "$marker" || true
      echo "@reboot sleep 60 && ${INSTALL_DIR}/monitor.sh logs ${marker}"
      echo "*/5 * * * * ${INSTALL_DIR}/monitor.sh metrics ${marker}"
      echo "@daily ${INSTALL_DIR}/monitor.sh rotate ${marker}"
    ) | crontab -
    "$INSTALL_DIR/monitor.sh" logs >/dev/null 2>&1 || true
    log "Мониторинг: логи → logs.log, метрики → metrics.log (каждые 5 мин), ротация раз в сутки, хранение 7 дней."
}

print_summary() {
    echo
    echo "========================================================"
    echo " Установка успешно завершена!"
    echo " Адрес проекта:        ${URL}"
    echo "--------------------------------------------------------"
    echo " Учётные данные администратора:"
    echo " E-mail:               ${ADMIN_EMAIL}"
    echo " Пароль:               ${ADMIN_PASSWORD}"
    echo "========================================================"
    warn "Сохраните пароли в надёжном месте - повторно они не показываются."
}

fresh_install() {
    purge_install
    pkg_update_upgrade
    ensure_docker
    download_project
    collect_params
    configure_env
    start_stack
    create_admin
    setup_cron
    print_summary
}

main() {
    parse_args "$@"
    ensure_root
    detect_os

    if [ "$MODE" != "fresh" ] && [ -f "$INSTALL_DIR/.env" ]; then
        warn "В $INSTALL_DIR уже есть установка."
        warn "Переустановка УДАЛИТ контейнеры с данными (docker compose down -v) и каталог $INSTALL_DIR."
        if [ -f "$INSTALL_DIR/$VOLUMES_COMPOSE_FILE" ]; then
            warn "Данные в отдельных каталогах НЕ удаляются - для новой установки их нужно очистить вручную:"
            sed -n 's/^ *device: "\(.*\)"$/    \1/p' "$INSTALL_DIR/$VOLUMES_COMPOSE_FILE" >&2
        fi
        if [ "$(ask_yesno "Выполнить полную переустановку?" "no")" != "true" ]; then
            err "Отменено пользователем."
        fi
    fi

    fresh_install
}

main "$@"
