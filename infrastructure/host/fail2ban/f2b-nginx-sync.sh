#!/usr/bin/env bash
# ==============================================================================
# f2b-nginx-sync.sh (/usr/local/sbin/snm-f2b-nginx-sync)
#
# Sincroniza las IPs baneadas por Fail2ban (nginx-scanners) con un bloque geo
# de Nginx (/etc/nginx/snippets/f2b-banned-ips.conf) para cortar con HTTP 444
# en capa 7 incluso a atacantes que entren a través del proxy de Cloudflare.
# ==============================================================================

set -euo pipefail

ACTION="${1:-}"
IP="${2:-}"
BAN_FILE="/etc/nginx/snippets/f2b-banned-ips.conf"
LOCK_FILE="/run/f2b-nginx-banlist.lock"
RELOAD_LOCK="/run/f2b-nginx-reload.lock"
DIRTY_FLAG="/run/f2b-nginx-dirty"

mkdir -p /etc/nginx/snippets
touch "${BAN_FILE}"
chmod 0644 "${BAN_FILE}"

trigger_debounced_reload() {
    touch "${DIRTY_FLAG}"
    (
        flock -n 9 || exit 0
        while [[ -f "${DIRTY_FLAG}" ]]; do
            rm -f "${DIRTY_FLAG}"
            sleep 2
            flock "${LOCK_FILE}" bash -c 'nginx -t >/dev/null 2>&1 && systemctl reload nginx >/dev/null 2>&1 || true'
        done
    ) 9>"${RELOAD_LOCK}" >/dev/null 2>&1 &
}

validate_ip() {
    local candidate="$1"
    [[ "${candidate}" =~ ^[0-9A-Fa-f:.]+(/[0-9]{1,3})?$ ]]
}

case "${ACTION}" in
    init)
        exit 0
        ;;
    flush)
        (
            flock 8
            : > "${BAN_FILE}"
        ) 8>"${LOCK_FILE}"
        trigger_debounced_reload
        ;;
    ban)
        validate_ip "${IP}" || exit 0
        (
            flock 8
            if ! grep -qxF "${IP} 1;" "${BAN_FILE}" 2>/dev/null; then
                TMP_FILE="$(mktemp "${BAN_FILE}.XXXXXX")"
                cat "${BAN_FILE}" > "${TMP_FILE}"
                printf '%s 1;\n' "${IP}" >> "${TMP_FILE}"
                chmod 0644 "${TMP_FILE}"
                mv -f "${TMP_FILE}" "${BAN_FILE}"
            fi
        ) 8>"${LOCK_FILE}"
        trigger_debounced_reload
        ;;
    unban)
        validate_ip "${IP}" || exit 0
        (
            flock 8
            if grep -qxF "${IP} 1;" "${BAN_FILE}" 2>/dev/null; then
                TMP_FILE="$(mktemp "${BAN_FILE}.XXXXXX")"
                grep -vxF "${IP} 1;" "${BAN_FILE}" > "${TMP_FILE}" || true
                chmod 0644 "${TMP_FILE}"
                mv -f "${TMP_FILE}" "${BAN_FILE}"
            fi
        ) 8>"${LOCK_FILE}"
        trigger_debounced_reload
        ;;
    *)
        echo "Uso: $0 {init|flush|ban <ip>|unban <ip>}" >&2
        exit 1
        ;;
esac
