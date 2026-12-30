/**
 * Personalizaciones ligeras de cliente para PotatoMesh en Andalucía Mesh (CUST-05).
 *
 * Se sirve como script estático externo desde `'self'` para cumplir la cabecera
 * estricta Content-Security-Policy (`script-src 'self' ...`) introducida en
 * PotatoMesh 1.0.0 sin recurrir a scripts en línea bloqueados por el navegador.
 *
 * @file snm-custom.js
 */

'use strict';

/**
 * Desactiva las líneas de traceroute por defecto en la carga inicial del mapa
 * y del dashboard, dejando el botón de la leyenda listo para activarlas bajo
 * demanda si el usuario desea inspeccionar las rutas.
 *
 * @returns {void}
 */
function disableTraceLinesOnLoad() {
  const body = document.body;
  if (!body) return;
  if (!body.classList.contains('view-dashboard') && !body.classList.contains('view-map')) {
    return;
  }

  /**
   * Comprueba si existe el botón de trazas en la leyenda y lo desactiva una sola vez.
   *
   * @returns {boolean} True si se encontró y procesó el botón.
   */
  const tryToggleOff = () => {
    const traceBtn = document.querySelector('.legend-toggle-traces');
    if (!traceBtn) return false;
    if (traceBtn.getAttribute('aria-pressed') === 'true') {
      window.setTimeout(() => {
        if (traceBtn.getAttribute('aria-pressed') === 'true') {
          traceBtn.click();
        }
      }, 0);
    }
    return true;
  };

  if (tryToggleOff() || typeof MutationObserver === 'undefined') {
    return;
  }

  const observer = new MutationObserver(() => {
    if (tryToggleOff()) {
      observer.disconnect();
    }
  });
  observer.observe(document.documentElement, { childList: true, subtree: true });

  // Desconectar por seguridad tras 15 s si la vista no monta leyenda Leaflet
  window.setTimeout(() => observer.disconnect(), 15_000);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', disableTraceLinesOnLoad, { once: true });
} else {
  disableTraceLinesOnLoad();
}
