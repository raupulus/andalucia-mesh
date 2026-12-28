#!/usr/bin/env bash
# ==============================================================================
# install-fail2ban.sh
# 
# Instala las reglas de Fail2ban para Andalucía Mesh en el host.
# ==============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "[INFO] Instalando reglas de Fail2ban para Andalucía Mesh..."

if [[ "${EUID}" -ne 0 ]]; then
    echo "[ERROR] Este script debe ejecutarse como root o mediante sudo." >&2
    exit 1
fi

# Instalar helper de sincronización L7 Nginx + asegurar fichero de lista geo
mkdir -p /etc/nginx/snippets
touch /etc/nginx/snippets/f2b-banned-ips.conf
chmod 0644 /etc/nginx/snippets/f2b-banned-ips.conf
install -m 0755 "${SCRIPT_DIR}/f2b-nginx-sync.sh" /usr/local/sbin/snm-f2b-nginx-sync

# Copiar acciones, filtros y cárceles
install -m 0644 "${SCRIPT_DIR}/action.d/ufw-non-es-web.conf" /etc/fail2ban/action.d/ufw-non-es-web.conf
install -m 0644 "${SCRIPT_DIR}/filter.d/snm-api-abuse.conf" /etc/fail2ban/filter.d/snm-api-abuse.conf
install -m 0644 "${SCRIPT_DIR}/jail.d/snm-api-abuse.conf" /etc/fail2ban/jail.d/snm-api-abuse.conf
install -m 0644 "${SCRIPT_DIR}/filter.d/nginx-scanners.conf" /etc/fail2ban/filter.d/nginx-scanners.conf
install -m 0644 "${SCRIPT_DIR}/jail.d/nginx-scanners.conf" /etc/fail2ban/jail.d/nginx-scanners.conf

echo "[INFO] Recargando configuración de Fail2ban..."
fail2ban-client reload

# Sincronizar en caliente cualquier IP ya baneada en nginx-scanners hacia el mapa L7 de Nginx
if fail2ban-client status nginx-scanners >/dev/null 2>&1; then
    for ip in $(fail2ban-client get nginx-scanners banip 2>/dev/null || true); do
        if ! /usr/bin/geoiplookup "${ip}" 2>/dev/null | grep -q "ES, Spain"; then
            /usr/local/sbin/snm-f2b-nginx-sync ban "${ip}"
        fi
    done
fi

echo "[OK] Cárceles snm-api-abuse y nginx-scanners activas y sincronizadas con Nginx L7."
