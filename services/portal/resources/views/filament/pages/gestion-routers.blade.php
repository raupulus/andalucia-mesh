<x-filament-panels::page>
    <script>
        window.portalRouters = @js($routers);
        window.portalKnownNodes = @js($allKnownNodes);
    </script>
    <script src="{{ asset('js/mesh-admin.bundle.js') }}?v={{ @filemtime(public_path('js/mesh-admin.bundle.js')) ?: time() }}"></script>

    <div x-data="meshAdmin()" class="fi-router-admin-page">
        <style>
            /* ==============================================================================
               SISTEMA VISUAL DESIGN.MD: CONSOLA DE GESTIÓN REMOTA DE ROUTERS
               ============================================================================== */
            .fi-router-admin-page {
                width: 100%;
                display: flex;
                flex-direction: column;
                gap: 1.75rem;
                color: #2C2D3C;
                font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            }
            .dark .fi-router-admin-page {
                color: #F0F0F5;
            }

            /* Banner superior de contexto operativo */
            .fi-ra-hero-banner {
                background: linear-gradient(135deg, rgba(0, 122, 51, 0.08) 0%, rgba(103, 234, 148, 0.03) 100%);
                border: 1px solid rgba(0, 122, 51, 0.25);
                border-radius: 1rem;
                padding: 1.25rem 1.75rem;
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 1.25rem;
            }
            .dark .fi-ra-hero-banner {
                background: linear-gradient(135deg, rgba(28, 58, 40, 0.5) 0%, rgba(44, 45, 60, 0.5) 100%);
                border-color: rgba(103, 234, 148, 0.25);
            }
            .fi-ra-hero-title {
                font-size: 1.25rem;
                font-weight: 800;
                color: #007A33;
                display: flex;
                align-items: center;
                gap: 0.6rem;
                letter-spacing: -0.01em;
            }
            .dark .fi-ra-hero-title {
                color: #67EA94;
            }
            .fi-ra-hero-desc {
                font-size: 0.85rem;
                line-height: 1.5;
                color: #515267;
                max-width: 55rem;
                margin-top: 0.25rem;
            }
            .dark .fi-ra-hero-desc {
                color: #C7C8D4;
            }

            /* Tarjetas de superficie elevadas */
            .fi-ra-card {
                background-color: #FFFFFF;
                border: 1px solid #E0E1EB;
                border-radius: 1rem;
                padding: 1.75rem 2rem;
                box-shadow: 0 4px 14px rgba(44, 45, 60, 0.03);
                display: flex;
                flex-direction: column;
                gap: 1.25rem;
            }
            .dark .fi-ra-card {
                background-color: #2C2D3C;
                border-color: #3D3E4D;
                box-shadow: 0 4px 18px rgba(0, 0, 0, 0.25);
            }

            .fi-ra-card-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 1rem;
                padding-bottom: 1rem;
                border-bottom: 1px solid #E0E1EB;
            }
            .dark .fi-ra-card-header {
                border-bottom-color: #3D3E4D;
            }

            .fi-ra-title-flex {
                display: flex;
                align-items: center;
                gap: 0.75rem;
            }
            .fi-ra-icon-badge {
                width: 2.5rem;
                height: 2.5rem;
                border-radius: 0.625rem;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 1.25rem;
                background: linear-gradient(135deg, rgba(0, 122, 51, 0.12) 0%, rgba(103, 234, 148, 0.2) 100%);
                border: 1px solid rgba(0, 122, 51, 0.2);
                color: #007A33;
                flex-shrink: 0;
            }
            .dark .fi-ra-icon-badge {
                background: linear-gradient(135deg, rgba(103, 234, 148, 0.15) 0%, rgba(0, 122, 51, 0.25) 100%);
                border-color: rgba(103, 234, 148, 0.3);
                color: #67EA94;
            }
            .fi-ra-card-heading {
                font-size: 1.05rem;
                font-weight: 700;
                letter-spacing: -0.01em;
            }
            .fi-ra-card-subheading {
                font-size: 0.8125rem;
                color: #515267;
                margin-top: 0.15rem;
            }
            .dark .fi-ra-card-subheading {
                color: #C7C8D4;
            }

            /* Indicadores de estado de conexión */
            .fi-ra-status-pill {
                display: inline-flex;
                align-items: center;
                gap: 0.5rem;
                padding: 0.45rem 1rem;
                border-radius: 9999px;
                font-size: 0.8125rem;
                font-weight: 700;
                line-height: 1;
            }
            .fi-ra-status-connected {
                background-color: rgba(16, 185, 129, 0.15);
                color: #007A33;
                border: 1.5px solid rgba(0, 122, 51, 0.35);
            }
            .dark .fi-ra-status-connected {
                background-color: rgba(103, 234, 148, 0.18);
                color: #67EA94;
                border-color: rgba(103, 234, 148, 0.4);
            }
            .fi-ra-status-connecting {
                background-color: rgba(245, 158, 11, 0.15);
                color: #B45309;
                border: 1.5px solid rgba(245, 158, 11, 0.35);
            }
            .dark .fi-ra-status-connecting {
                color: #FCD34D;
            }
            .fi-ra-status-disconnected {
                background-color: rgba(148, 163, 184, 0.15);
                color: #515267;
                border: 1.5px solid rgba(148, 163, 184, 0.3);
            }
            .dark .fi-ra-status-disconnected {
                color: #9FA0B4;
                border-color: #3D3E4D;
            }
            .fi-ra-status-error {
                background-color: rgba(244, 63, 94, 0.15);
                color: #9B1E15;
                border: 1.5px solid rgba(244, 63, 94, 0.35);
            }
            .dark .fi-ra-status-error {
                color: #FFB4AE;
            }

            .fi-ra-dot {
                width: 0.55rem;
                height: 0.55rem;
                border-radius: 9999px;
                display: inline-block;
            }
            .fi-ra-dot-connected {
                background-color: #10B981;
                box-shadow: 0 0 10px #10B981;
                animation: fi-ra-pulse 2s infinite ease-in-out;
            }
            .dark .fi-ra-dot-connected {
                background-color: #67EA94;
                box-shadow: 0 0 10px #67EA94;
            }
            .fi-ra-dot-connecting {
                background-color: #F59E0B;
                animation: fi-ra-pulse 1s infinite ease-in-out;
            }
            .fi-ra-dot-disconnected {
                background-color: #94A3B8;
            }
            .fi-ra-dot-error {
                background-color: #F43F5E;
            }

            @keyframes fi-ra-pulse {
                0%, 100% { opacity: 1; transform: scale(1); }
                50% { opacity: 0.45; transform: scale(1.25); }
            }

            /* Rejilla de formulario oxigenada */
            .fi-ra-form-grid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 1.25rem;
                align-items: end;
            }
            @media (min-width: 640px) {
                .fi-ra-form-grid-2 {
                    grid-template-columns: repeat(2, 1fr);
                }
                .fi-ra-form-grid-3 {
                    grid-template-columns: 1.5fr 1fr 1.2fr;
                }
                .fi-ra-form-grid-4 {
                    grid-template-columns: 1.5fr 1fr 1fr 1.2fr;
                }
            }

            .fi-ra-form-group {
                display: flex;
                flex-direction: column;
                gap: 0.45rem;
            }
            .fi-ra-label {
                font-size: 0.8125rem;
                font-weight: 700;
                color: #2C2D3C;
                letter-spacing: -0.01em;
            }
            .dark .fi-ra-label {
                color: #F0F0F5;
            }

            .fi-ra-select,
            .fi-ra-input {
                width: 100%;
                padding: 0.65rem 0.95rem;
                font-size: 0.875rem;
                border-radius: 0.5rem;
                border: 1.5px solid #8D8EA6;
                background-color: #FFFFFF;
                color: #2C2D3C;
                transition: border-color 0.15s ease, box-shadow 0.15s ease;
                outline: none;
                box-sizing: border-box;
            }
            .dark .fi-ra-select,
            .dark .fi-ra-input {
                border-color: #7E819B;
                background-color: #1F2029;
                color: #F0F0F5;
            }
            .fi-ra-select:focus,
            .fi-ra-input:focus {
                border-color: #007A33;
                box-shadow: 0 0 0 3px rgba(0, 122, 51, 0.18);
            }
            .dark .fi-ra-select:focus,
            .dark .fi-ra-input:focus {
                border-color: #67EA94;
                box-shadow: 0 0 0 3px rgba(103, 234, 148, 0.25);
            }

            /* Botones del sistema visual */
            .fi-ra-btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 0.5rem;
                padding: 0.65rem 1.35rem;
                font-size: 0.875rem;
                font-weight: 700;
                border-radius: 0.5rem;
                cursor: pointer;
                transition: all 0.18s ease;
                border: none;
                text-decoration: none;
                box-sizing: border-box;
                line-height: 1.3;
                box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
            }
            .fi-ra-btn:disabled {
                opacity: 0.45;
                cursor: not-allowed;
                box-shadow: none !important;
                transform: none !important;
            }

            .fi-ra-btn-primary {
                background: linear-gradient(135deg, #007A33 0%, #15612F 100%);
                color: #FFFFFF;
            }
            .fi-ra-btn-primary:hover:not(:disabled) {
                background: linear-gradient(135deg, #00662A 0%, #0e4c23 100%);
                box-shadow: 0 4px 14px rgba(0, 122, 51, 0.35);
                transform: translateY(-1px);
            }
            .dark .fi-ra-btn-primary {
                background: linear-gradient(135deg, #007A33 0%, #15612F 100%);
                color: #FFFFFF;
            }
            .dark .fi-ra-btn-primary:hover:not(:disabled) {
                box-shadow: 0 4px 16px rgba(103, 234, 148, 0.25);
                transform: translateY(-1px);
            }

            .fi-ra-btn-danger {
                background: linear-gradient(135deg, #E5484D 0%, #9B1E15 100%);
                color: #FFFFFF;
            }
            .fi-ra-btn-danger:hover:not(:disabled) {
                background: linear-gradient(135deg, #D3363B 0%, #871911 100%);
                box-shadow: 0 4px 14px rgba(229, 72, 77, 0.35);
                transform: translateY(-1px);
            }

            .fi-ra-btn-warning {
                background: linear-gradient(135deg, #D97706 0%, #B45309 100%);
                color: #FFFFFF;
            }
            .fi-ra-btn-warning:hover:not(:disabled) {
                box-shadow: 0 4px 14px rgba(217, 119, 6, 0.35);
                transform: translateY(-1px);
            }

            .fi-ra-btn-lg {
                padding: 0.85rem 1.85rem;
                font-size: 0.95rem;
                border-radius: 0.625rem;
            }

            /* Barra de búsqueda centrada para petición a nodo */
            .fi-ra-unicast-search-wrapper {
                max-width: 460px;
                margin-left: auto;
                margin-right: auto;
                margin-bottom: 2.25rem;
                width: 100%;
                box-sizing: border-box;
                display: flex;
                flex-direction: column;
                align-items: center;
            }
            .fi-ra-unicast-search-wrapper .fi-ra-label {
                text-align: center;
                margin-bottom: 0.5rem;
                width: 100%;
                display: block;
            }
            .fi-ra-unicast-input-group {
                display: flex;
                align-items: center;
                gap: 0.5rem;
                width: 100%;
                box-sizing: border-box;
            }
            .fi-ra-unicast-input-group .fi-ra-suggestions-container {
                flex: 1 1 auto;
                min-width: 0;
                width: auto;
            }
            .fi-ra-btn-current-router {
                display: inline-flex;
                align-items: center;
                gap: 0.4rem;
                padding: 0.65rem 0.95rem;
                font-size: 0.825rem;
                font-weight: 600;
                border-radius: 0.5rem;
                background: linear-gradient(135deg, #007A33 0%, #15612F 100%);
                color: #FFFFFF;
                border: 1px solid #00662A;
                cursor: pointer;
                transition: all 0.15s ease;
                white-space: nowrap;
                flex-shrink: 0;
                box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
            }
            .fi-ra-btn-current-router:hover:not(:disabled) {
                background: linear-gradient(135deg, #008f3c 0%, #1a7438 100%);
                box-shadow: 0 4px 12px rgba(0, 122, 51, 0.35);
                transform: translateY(-1px);
            }
            .fi-ra-btn-current-router:active:not(:disabled) {
                transform: translateY(0);
            }
            .fi-ra-btn-current-router:disabled {
                opacity: 0.45;
                cursor: not-allowed;
                box-shadow: none !important;
                transform: none !important;
                filter: grayscale(0.6);
            }
            .dark .fi-ra-btn-current-router {
                background: linear-gradient(135deg, #007A33 0%, #15612F 100%);
                border-color: #67EA94;
            }
            .dark .fi-ra-btn-current-router:hover:not(:disabled) {
                box-shadow: 0 4px 14px rgba(103, 234, 148, 0.3);
            }
            .dark .fi-ra-btn-current-router:disabled {
                opacity: 0.35;
                filter: grayscale(0.8);
            }
            .fi-ra-unicast-hint {
                margin-top: 0.5rem;
                text-align: center;
                font-size: 0.75rem;
                color: #64748B;
                width: 100%;
            }
            .dark .fi-ra-unicast-hint {
                color: #94A3B8;
            }

            /* Ficha de nodo conectado */
            .fi-ra-node-banner {
                background: linear-gradient(135deg, rgba(0, 122, 51, 0.08) 0%, rgba(103, 234, 148, 0.06) 100%);
                border: 1.5px solid rgba(0, 122, 51, 0.25);
                border-radius: 0.75rem;
                padding: 1.15rem 1.5rem;
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 1rem;
            }
            .dark .fi-ra-node-banner {
                background: linear-gradient(135deg, rgba(28, 58, 40, 0.7) 0%, rgba(44, 45, 60, 0.7) 100%);
                border-color: rgba(103, 234, 148, 0.3);
            }
            .fi-ra-node-banner-title {
                font-weight: 700;
                font-size: 0.95rem;
                color: #007A33;
                display: flex;
                align-items: center;
                gap: 0.5rem;
            }
            .dark .fi-ra-node-banner-title {
                color: #67EA94;
            }
            .fi-ra-node-banner-meta {
                font-size: 0.8125rem;
                color: #515267;
                margin-top: 0.2rem;
            }
            .dark .fi-ra-node-banner-meta {
                color: #C7C8D4;
            }

            /* Tarjeta resumen del router objetivo */
            .fi-ra-router-summary {
                background: linear-gradient(135deg, rgba(0, 122, 51, 0.06) 0%, rgba(255, 255, 255, 0.5) 100%);
                border: 1.5px solid rgba(0, 122, 51, 0.22);
                border-radius: 0.875rem;
                padding: 1.25rem 1.5rem;
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 1.25rem;
            }
            .dark .fi-ra-router-summary {
                background: linear-gradient(135deg, rgba(28, 58, 40, 0.5) 0%, rgba(44, 45, 60, 0.5) 100%);
                border-color: rgba(103, 234, 148, 0.25);
            }
            .fi-ra-router-name {
                font-size: 1.05rem;
                font-weight: 800;
                color: #2C2D3C;
            }
            .dark .fi-ra-router-name {
                color: #F0F0F5;
            }
            .fi-ra-router-meta-row {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 0.75rem;
                margin-top: 0.35rem;
                font-size: 0.8125rem;
            }

            /* Badges semánticos */
            .fi-ra-badge {
                display: inline-flex;
                align-items: center;
                gap: 0.35rem;
                padding: 0.25rem 0.65rem;
                border-radius: 9999px;
                font-size: 0.75rem;
                font-weight: 700;
                line-height: 1;
            }
            .fi-ra-badge-managed {
                background-color: rgba(16, 185, 129, 0.15);
                color: #007A33;
                border: 1px solid rgba(0, 122, 51, 0.3);
            }
            .dark .fi-ra-badge-managed {
                background-color: rgba(103, 234, 148, 0.15);
                color: #67EA94;
                border-color: rgba(103, 234, 148, 0.3);
            }
            .fi-ra-badge-known {
                background-color: rgba(59, 130, 246, 0.15);
                color: #18509B;
                border: 1px solid rgba(59, 130, 246, 0.3);
            }
            .dark .fi-ra-badge-known {
                color: #A9C9FF;
            }
            .fi-ra-badge-new {
                background-color: rgba(245, 158, 11, 0.15);
                color: #B45309;
                border: 1px solid rgba(245, 158, 11, 0.3);
            }
            .dark .fi-ra-badge-new {
                color: #FCD34D;
            }
            .fi-ra-badge-blocked {
                background-color: rgba(239, 68, 68, 0.15);
                color: #B91C1C;
                border: 1px solid rgba(239, 68, 68, 0.35);
            }
            .dark .fi-ra-badge-blocked {
                background-color: rgba(248, 113, 113, 0.18);
                color: #FCA5A5;
                border-color: rgba(248, 113, 113, 0.4);
            }
            .fi-ra-badge-favorite {
                background-color: rgba(245, 158, 11, 0.15);
                color: #B45309;
                border: 1px solid rgba(245, 158, 11, 0.35);
            }
            .dark .fi-ra-badge-favorite {
                background-color: rgba(251, 191, 36, 0.18);
                color: #FCD34D;
                border-color: rgba(251, 191, 36, 0.4);
            }

            /* Contenedores de ítems activos y tablas interactivas */
            .fi-ra-active-items-grid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 0.85rem;
            }
            @media (min-width: 640px) {
                .fi-ra-active-items-grid {
                    grid-template-columns: repeat(2, 1fr);
                }
            }
            @media (min-width: 1024px) {
                .fi-ra-active-items-grid {
                    grid-template-columns: repeat(3, 1fr);
                }
            }
            .fi-ra-active-item-card {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.75rem;
                padding: 0.85rem 1rem;
                background-color: #FFFFFF;
                border: 1.5px solid #E0E1EB;
                border-radius: 0.75rem;
                transition: all 0.15s ease;
            }
            .dark .fi-ra-active-item-card {
                background-color: #1F2029;
                border-color: #3D3E4D;
            }
            .fi-ra-active-item-card:hover {
                border-color: #007A33;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            }
            .dark .fi-ra-active-item-card:hover {
                border-color: #67EA94;
            }

            .fi-ra-table-container {
                width: 100%;
                overflow-x: auto;
                border: 1.5px solid #E0E1EB;
                border-radius: 0.75rem;
                background-color: #FFFFFF;
            }
            .dark .fi-ra-table-container {
                border-color: #3D3E4D;
                background-color: #1F2029;
            }
            .fi-ra-table {
                width: 100%;
                border-collapse: collapse;
                text-align: left;
                font-size: 0.825rem;
            }
            .fi-ra-table th {
                padding: 0.85rem 1.15rem;
                background-color: #F8FAFC;
                border-bottom: 1.5px solid #E0E1EB;
                font-weight: 700;
                color: #515267;
                text-transform: uppercase;
                font-size: 0.725rem;
                letter-spacing: 0.05em;
            }
            .dark .fi-ra-table th {
                background-color: #181920;
                border-bottom-color: #3D3E4D;
                color: #9FA0B4;
            }
            .fi-ra-table td {
                padding: 0.85rem 1.15rem;
                border-bottom: 1px solid #F1F2F6;
                vertical-align: middle;
            }
            .dark .fi-ra-table td {
                border-bottom-color: #2D2E3C;
            }
            .fi-ra-table tr:last-child td {
                border-bottom: none;
            }
            .fi-ra-table tr:hover td {
                background-color: #F8FAFC;
            }
            .dark .fi-ra-table tr:hover td {
                background-color: rgba(255, 255, 255, 0.02);
            }

            .fi-ra-search-input-wrap {
                position: relative;
                display: flex;
                align-items: center;
                width: 100%;
            }
            .fi-ra-search-icon {
                position: absolute;
                left: 1rem;
                font-size: 1.1rem;
                pointer-events: none;
                color: #8D8EA6;
            }
            .fi-ra-search-input {
                padding-left: 2.75rem !important;
            }
            .fi-ra-btn-sm {
                padding: 0.45rem 0.9rem;
                font-size: 0.8rem;
                border-radius: 0.45rem;
            }

            /* Sugerencias predictivas flotantes para búsqueda manual */
            .fi-ra-suggestions-container {
                position: relative;
                width: 100%;
            }
            .fi-ra-suggestions-dropdown {
                position: absolute;
                top: calc(100% + 4px);
                left: 0;
                right: 0;
                z-index: 50;
                max-height: 280px;
                overflow-y: auto;
                background: #FFFFFF;
                border: 1px solid #CBD5E1;
                border-radius: 0.5rem;
                box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -4px rgba(0, 0, 0, 0.1);
                list-style: none;
                margin: 0;
                padding: 0.25rem 0;
            }
            .dark .fi-ra-suggestions-dropdown {
                background: #1E293B;
                border-color: #334155;
                box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.5);
            }
            .fi-ra-suggestion-item {
                padding: 0.5rem 0.75rem;
                cursor: pointer;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.5rem;
                font-size: 0.825rem;
                transition: background-color 0.15s ease;
            }
            .fi-ra-suggestion-item:hover,
            .fi-ra-suggestion-item.active {
                background-color: #F1F5F9;
            }
            .dark .fi-ra-suggestion-item:hover,
            .dark .fi-ra-suggestion-item.active {
                background-color: #334155;
            }
            .fi-ra-suggestion-main {
                display: flex;
                flex-direction: column;
                min-width: 0;
            }
            .fi-ra-suggestion-title {
                font-weight: 600;
                color: #1E293B;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .dark .fi-ra-suggestion-title {
                color: #F1F5F9;
            }
            .fi-ra-suggestion-hex {
                font-family: monospace;
                font-size: 0.75rem;
                color: #059669;
                font-weight: 700;
                margin-left: 0.35rem;
            }
            .dark .fi-ra-suggestion-hex {
                color: #34D399;
            }
            .fi-ra-suggestion-desc {
                font-size: 0.75rem;
                color: #64748B;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .dark .fi-ra-suggestion-desc {
                color: #94A3B8;
            }
            .fi-ra-suggestion-badges {
                display: flex;
                align-items: center;
                gap: 0.35rem;
                flex-shrink: 0;
            }
            .fi-ra-badge-role {
                font-size: 0.7rem;
                padding: 0.15rem 0.4rem;
                border-radius: 0.25rem;
                background: #E0E7FF;
                color: #3730A3;
                font-weight: 600;
                text-transform: uppercase;
            }
            .dark .fi-ra-badge-role {
                background: rgba(99, 102, 241, 0.2);
                color: #A5B4FC;
            }
            .fi-ra-badge-prov {
                font-size: 0.7rem;
                padding: 0.15rem 0.4rem;
                border-radius: 0.25rem;
                background: #ECFDF5;
                color: #065F46;
                font-weight: 600;
            }
            .dark .fi-ra-badge-prov {
                background: rgba(16, 185, 129, 0.2);
                color: #6EE7B7;
            }
            .fi-ra-badge-custom {
                font-size: 0.7rem;
                padding: 0.15rem 0.4rem;
                border-radius: 0.25rem;
                background: #FEF3C7;
                color: #92400E;
                font-weight: 600;
            }
            .dark .fi-ra-badge-custom {
                background: rgba(245, 158, 11, 0.2);
                color: #FCD34D;
            }
            .fi-ra-suggestion-empty {
                padding: 0.75rem;
                text-align: center;
                color: #64748B;
                font-size: 0.8rem;
            }
            .dark .fi-ra-suggestion-empty {
                color: #94A3B8;
            }
            .fi-ra-spinner-mini {
                width: 1rem;
                height: 1rem;
                border: 2px solid rgba(0, 122, 51, 0.2);
                border-top-color: #007A33;
                border-radius: 50%;
                animation: fi-ra-spin 0.6s linear infinite;
            }
            @keyframes fi-ra-spin { to { transform: rotate(360deg); } }

            /* Barra de Pestañas elegante y oxigenada */
            .fi-ra-tabs-nav {
                display: flex;
                gap: 0.5rem;
                border-bottom: 2px solid #E0E1EB;
                overflow-x: auto;
                padding: 0.5rem 0.75rem 0;
                background-color: #F8FAFC;
                border-top-left-radius: 1rem;
                border-top-right-radius: 1rem;
            }
            .dark .fi-ra-tabs-nav {
                border-bottom-color: #3D3E4D;
                background-color: #1F2029;
            }
            .fi-ra-tab-button {
                display: inline-flex;
                align-items: center;
                gap: 0.55rem;
                padding: 0.85rem 1.4rem;
                font-size: 0.875rem;
                font-weight: 600;
                color: #515267;
                background: transparent;
                border: none;
                border-bottom: 3px solid transparent;
                margin-bottom: -2px;
                cursor: pointer;
                transition: all 0.15s ease;
                white-space: nowrap;
                border-top-left-radius: 0.6rem;
                border-top-right-radius: 0.6rem;
            }
            .dark .fi-ra-tab-button {
                color: #C7C8D4;
            }
            .fi-ra-tab-button:hover {
                color: #2C2D3C;
                background-color: rgba(0, 122, 51, 0.05);
            }
            .dark .fi-ra-tab-button:hover {
                color: #F0F0F5;
                background-color: rgba(255, 255, 255, 0.05);
            }
            .fi-ra-tab-button.active {
                color: #007A33;
                font-weight: 800;
                border-bottom-color: #007A33;
                background-color: #FFFFFF;
                box-shadow: 0 -2px 6px rgba(0, 0, 0, 0.03);
            }
            .dark .fi-ra-tab-button.active {
                color: #67EA94;
                border-bottom-color: #67EA94;
                background-color: #2C2D3C;
            }

            .fi-ra-tab-content {
                padding: 2.25rem 2.5rem;
                display: flex;
                flex-direction: column;
                gap: 2rem;
            }

            /* Tarjetas de Selección de Roles */
            .fi-ra-role-grid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 1.25rem;
            }
            @media (min-width: 640px) {
                .fi-ra-role-grid {
                    grid-template-columns: repeat(2, 1fr);
                }
            }
            @media (min-width: 1024px) {
                .fi-ra-role-grid {
                    grid-template-columns: repeat(4, 1fr);
                }
            }

            .fi-ra-role-card {
                border: 2px solid #E0E1EB;
                border-radius: 0.875rem;
                padding: 1.35rem 1.45rem;
                background-color: #FFFFFF;
                cursor: pointer;
                transition: all 0.2s ease;
                display: flex;
                flex-direction: column;
                gap: 0.65rem;
                position: relative;
            }
            .dark .fi-ra-role-card {
                border-color: #3D3E4D;
                background-color: #1F2029;
            }
            .fi-ra-role-card:hover {
                border-color: #007A33;
                transform: translateY(-2px);
                box-shadow: 0 8px 18px rgba(0, 0, 0, 0.06);
            }
            .dark .fi-ra-role-card:hover {
                border-color: #67EA94;
            }
            .fi-ra-role-card.selected {
                border-color: #007A33;
                background: linear-gradient(135deg, rgba(0, 122, 51, 0.08) 0%, rgba(103, 234, 148, 0.04) 100%);
                box-shadow: 0 0 0 1px #007A33, 0 8px 22px rgba(0, 122, 51, 0.18);
            }
            .dark .fi-ra-role-card.selected {
                border-color: #67EA94;
                background: linear-gradient(135deg, rgba(28, 58, 40, 0.9) 0%, rgba(44, 45, 60, 0.9) 100%);
                box-shadow: 0 0 0 1px #67EA94, 0 8px 22px rgba(103, 234, 148, 0.22);
            }
            .fi-ra-role-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
            }
            .fi-ra-role-title {
                font-weight: 800;
                font-size: 0.95rem;
                letter-spacing: -0.01em;
            }
            .fi-ra-role-desc {
                font-size: 0.8125rem;
                line-height: 1.5;
                color: #515267;
            }
            .dark .fi-ra-role-desc {
                color: #C7C8D4;
            }

            /* Barra de Acción Oxigenada para Roles y Mantenimiento */
            .fi-ra-action-bar {
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 2rem;
                padding: 1.75rem 2.25rem;
                border-radius: 1rem;
                background-color: #F8F9FA;
                border: 1.5px solid #E0E1EB;
                margin-top: 2rem;
            }
            .dark .fi-ra-action-bar {
                background-color: #1A1B23;
                border-color: #353644;
            }
            .fi-ra-action-bar-info {
                display: flex;
                flex-direction: column;
                gap: 0.5rem;
                flex: 1 1 320px;
            }
            .fi-ra-action-bar-title {
                font-size: 1rem;
                font-weight: 700;
                display: flex;
                align-items: center;
                gap: 0.5rem;
                color: #2C2D3C;
            }
            .dark .fi-ra-action-bar-title {
                color: #F0F0F5;
            }
            .fi-ra-action-bar-btn {
                display: flex;
                align-items: center;
                justify-content: flex-end;
                gap: 1rem;
                margin-left: auto;
            }
            @media (max-width: 640px) {
                .fi-ra-action-bar {
                    flex-direction: column;
                    align-items: stretch;
                    padding: 1.25rem;
                    gap: 1.25rem;
                }
                .fi-ra-action-bar-btn {
                    width: 100%;
                    margin-left: 0;
                }
                .fi-ra-action-bar-btn button {
                    width: 100%;
                }
            }

            .fi-ra-reboot-box {
                padding: 2rem 2.25rem;
                border-radius: 1rem;
                background-color: rgba(245, 158, 11, 0.08);
                border: 1.5px solid rgba(245, 158, 11, 0.35);
                display: flex;
                flex-direction: column;
                gap: 1.5rem;
            }
            .fi-ra-reboot-footer-bar {
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 2rem;
                padding-top: 1.5rem;
                border-top: 1px solid rgba(245, 158, 11, 0.25);
                margin-top: 0.75rem;
            }
            @media (max-width: 640px) {
                .fi-ra-reboot-footer-bar {
                    flex-direction: column;
                    align-items: stretch;
                    gap: 1.25rem;
                }
                .fi-ra-reboot-footer-bar button {
                    width: 100%;
                }
            }

            /* Banner de notificación integrado */
            .fi-ra-notification-banner {
                padding: 1rem 1.35rem;
                border-radius: 0.875rem;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 1rem;
                margin-bottom: 1.5rem;
                animation: fi-ra-fadein 0.25s ease-out;
            }
            .fi-ra-notif-success {
                background-color: rgba(16, 185, 129, 0.12);
                border: 1.5px solid rgba(16, 185, 129, 0.4);
                color: #065F46;
            }
            .dark .fi-ra-notif-success {
                color: #A7F3D0;
                border-color: rgba(16, 185, 129, 0.5);
            }
            .fi-ra-notif-error {
                background-color: rgba(239, 68, 68, 0.12);
                border: 1.5px solid rgba(239, 68, 68, 0.4);
                color: #991B1B;
            }
            .dark .fi-ra-notif-error {
                color: #FECACA;
                border-color: rgba(239, 68, 68, 0.5);
            }
            .fi-ra-notif-warning {
                background-color: rgba(245, 158, 11, 0.12);
                border: 1.5px solid rgba(245, 158, 11, 0.4);
                color: #92400E;
            }
            .dark .fi-ra-notif-warning {
                color: #FDE68A;
                border-color: rgba(245, 158, 11, 0.5);
            }
            .fi-ra-notif-info {
                background-color: rgba(59, 130, 246, 0.12);
                border: 1.5px solid rgba(59, 130, 246, 0.4);
                color: #1E40AF;
            }
            .dark .fi-ra-notif-info {
                color: #BFDBFE;
                border-color: rgba(59, 130, 246, 0.5);
            }
            .fi-ra-notif-close {
                background: none;
                border: none;
                cursor: pointer;
                font-size: 1.35rem;
                font-weight: bold;
                line-height: 1;
                opacity: 0.6;
                transition: opacity 0.15s ease;
                padding: 0.2rem 0.5rem;
            }
            .fi-ra-notif-close:hover {
                opacity: 1;
            }
            @keyframes fi-ra-fadein {
                from { opacity: 0; transform: translateY(-4px); }
                to { opacity: 1; transform: translateY(0); }
            }

            /* Tarjetas de Acción de Sondeo y Unicast */
            .fi-ra-action-grid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 1.25rem;
            }
            @media (min-width: 640px) {
                .fi-ra-action-grid-3 {
                    grid-template-columns: repeat(3, 1fr);
                }
                .fi-ra-action-grid-4 {
                    grid-template-columns: repeat(2, 1fr);
                }
                .fi-ra-action-grid-5 {
                    grid-template-columns: repeat(2, 1fr);
                }
            }
            @media (min-width: 1024px) {
                .fi-ra-action-grid-4 {
                    grid-template-columns: repeat(4, 1fr);
                }
                .fi-ra-action-grid-5 {
                    grid-template-columns: repeat(5, 1fr);
                }
            }

            .fi-ra-action-card {
                border: 1.5px solid #E0E1EB;
                border-radius: 0.875rem;
                padding: 1.5rem;
                background-color: #FFFFFF;
                text-align: left;
                cursor: pointer;
                transition: all 0.2s ease;
                display: flex;
                flex-direction: column;
                gap: 0.65rem;
            }
            .dark .fi-ra-action-card {
                border-color: #3D3E4D;
                background-color: #1F2029;
            }
            .fi-ra-action-card:hover:not(:disabled) {
                border-color: #007A33;
                transform: translateY(-2px);
                box-shadow: 0 8px 22px rgba(0, 122, 51, 0.12);
            }
            .dark .fi-ra-action-card:hover:not(:disabled) {
                border-color: #67EA94;
                box-shadow: 0 8px 22px rgba(103, 234, 148, 0.16);
            }
            .fi-ra-action-card:disabled {
                opacity: 0.5;
                cursor: not-allowed;
            }
            .fi-ra-action-icon {
                font-size: 1.75rem;
                line-height: 1;
            }
            .fi-ra-action-title {
                font-weight: 700;
                font-size: 0.875rem;
                color: inherit;
            }
            .fi-ra-action-desc {
                font-size: 0.775rem;
                line-height: 1.45;
                color: #515267;
            }
            .dark .fi-ra-action-desc {
                color: #C7C8D4;
            }

            /* Consola / Terminal de Actividad */
            .fi-ra-terminal-card {
                background-color: #0B0F19;
                border: 1.5px solid #1E293B;
                border-radius: 1rem;
                overflow: hidden;
                box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5);
                display: flex;
                flex-direction: column;
            }
            .fi-ra-terminal-topbar {
                background-color: #111827;
                border-bottom: 1px solid #1E293B;
                padding: 0.85rem 1.25rem;
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 0.75rem;
            }
            .fi-ra-terminal-title {
                font-size: 0.875rem;
                font-weight: 700;
                color: #E2E8F0;
                display: flex;
                align-items: center;
                gap: 0.5rem;
            }
            .fi-ra-terminal-body {
                height: 20rem;
                overflow-y: auto;
                padding: 1.25rem 1.5rem;
                font-family: 'Ubuntu Mono', monospace;
                font-size: 0.8125rem;
                line-height: 1.6;
                color: #E2E8F0;
                display: flex;
                flex-direction: column;
                gap: 0.3rem;
                background-color: #070B14;
            }
            .fi-ra-terminal-line {
                display: flex;
                align-items: flex-start;
                gap: 0.6rem;
                padding: 0.15rem 0.4rem;
                border-radius: 0.25rem;
                transition: background-color 0.1s ease;
            }
            .fi-ra-terminal-line:hover {
                background-color: rgba(255, 255, 255, 0.05);
            }
            .fi-ra-log-badge {
                font-size: 0.7rem;
                font-weight: 800;
                padding: 0.1rem 0.4rem;
                border-radius: 0.25rem;
                line-height: 1.2;
                white-space: nowrap;
            }
            .fi-ra-log-tx { background-color: rgba(59, 130, 246, 0.25); color: #60A5FA; }
            .fi-ra-log-rx { background-color: rgba(168, 85, 247, 0.25); color: #C084FC; }
            .fi-ra-log-ack { background-color: rgba(16, 185, 129, 0.25); color: #34D399; }
            .fi-ra-log-error { background-color: rgba(244, 63, 94, 0.25); color: #FB7185; }
            .fi-ra-log-info { background-color: rgba(148, 163, 184, 0.2); color: #94A3B8; }

            /* Banner de advertencia de compatibilidad de navegador */
            .fi-ra-warning-banner {
                background: linear-gradient(135deg, rgba(245, 158, 11, 0.12) 0%, rgba(251, 191, 36, 0.05) 100%);
                border: 1.5px solid rgba(245, 158, 11, 0.45);
                border-radius: 0.875rem;
                padding: 1.25rem 1.5rem;
                display: flex;
                align-items: flex-start;
                gap: 1rem;
                color: #92400E;
                box-shadow: 0 4px 14px rgba(245, 158, 11, 0.08);
            }
            .dark .fi-ra-warning-banner {
                background: linear-gradient(135deg, rgba(245, 158, 11, 0.15) 0%, rgba(180, 83, 9, 0.1) 100%);
                border-color: rgba(245, 158, 11, 0.4);
                color: #FCD34D;
            }
            .fi-ra-warning-icon {
                font-size: 1.6rem;
                line-height: 1;
                flex-shrink: 0;
            }
            .fi-ra-warning-title {
                font-size: 0.95rem;
                font-weight: 800;
                margin-bottom: 0.35rem;
                letter-spacing: -0.01em;
            }
            .fi-ra-warning-text {
                font-size: 0.825rem;
                line-height: 1.55;
                color: #78350F;
            }
            .dark .fi-ra-warning-text {
                color: #FDE68A;
            }

            /* Guía rápida operativa de 3 pasos */
            .fi-ra-guide-grid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            @media (min-width: 768px) {
                .fi-ra-guide-grid {
                    grid-template-columns: repeat(3, 1fr);
                }
            }
            .fi-ra-guide-step {
                background-color: #FFFFFF;
                border: 1px solid #E0E1EB;
                border-radius: 0.875rem;
                padding: 1.15rem 1.25rem;
                display: flex;
                align-items: flex-start;
                gap: 0.85rem;
                box-shadow: 0 2px 8px rgba(44, 45, 60, 0.02);
            }
            .dark .fi-ra-guide-step {
                background-color: #2C2D3C;
                border-color: #3D3E4D;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
            }
            .fi-ra-step-num {
                width: 2rem;
                height: 2rem;
                border-radius: 9999px;
                background-color: #007A33;
                color: #FFFFFF;
                font-weight: 800;
                font-size: 0.875rem;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            .dark .fi-ra-step-num {
                background-color: #67EA94;
                color: #111827;
            }
            .fi-ra-step-title {
                font-size: 0.875rem;
                font-weight: 700;
                color: #2C2D3C;
                margin-bottom: 0.25rem;
            }
            .dark .fi-ra-step-title {
                color: #F0F0F5;
            }
            .fi-ra-step-desc {
                font-size: 0.775rem;
                line-height: 1.45;
                color: #515267;
            }
            .dark .fi-ra-step-desc {
                color: #C7C8D4;
            }

            /* Pestaña Configuración Remota de Routers */
            .fi-ra-config-pane {
                display: flex;
                flex-direction: column;
                gap: 1.75rem;
            }
            .fi-ra-config-header {
                display: flex;
                align-items: flex-start;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 1.25rem;
            }
            .fi-ra-config-title {
                font-size: 1.05rem;
                font-weight: 800;
                color: #2C2D3C;
                display: flex;
                align-items: center;
                gap: 0.5rem;
                margin: 0;
            }
            .dark .fi-ra-config-title {
                color: #F0F0F5;
            }
            .fi-ra-config-desc {
                font-size: 0.8125rem;
                color: #515267;
                margin-top: 0.35rem;
                line-height: 1.5;
                max-width: 50rem;
                margin-bottom: 0;
            }
            .dark .fi-ra-config-desc {
                color: #C7C8D4;
            }
            .fi-ra-config-actions {
                display: flex;
                align-items: center;
                gap: 0.75rem;
                flex-wrap: wrap;
            }
            .fi-ra-config-last-sync {
                font-size: 0.775rem;
                font-family: 'Ubuntu Mono', monospace;
                color: #515267;
                display: inline-flex;
                align-items: center;
                gap: 0.4rem;
                background-color: #F1F2F6;
                padding: 0.45rem 0.85rem;
                border-radius: 0.5rem;
                border: 1px solid #E0E1EB;
            }
            .dark .fi-ra-config-last-sync {
                color: #C7C8D4;
                background-color: #1A1B23;
                border-color: #353644;
            }

            .fi-ra-prompt-banner {
                display: flex;
                align-items: center;
                gap: 0.75rem;
                padding: 0.85rem 1.15rem;
                border-radius: 0.75rem;
                font-size: 0.8125rem;
                font-weight: 600;
                background-color: rgba(245, 158, 11, 0.1);
                border: 1.5px solid rgba(245, 158, 11, 0.35);
                color: #92400E;
            }
            .dark .fi-ra-prompt-banner {
                background-color: rgba(245, 158, 11, 0.15);
                border-color: rgba(245, 158, 11, 0.4);
                color: #FCD34D;
            }

            /* Rejilla de Tarjetas de Configuración */
            .fi-ra-config-grid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
            @media (min-width: 1024px) {
                .fi-ra-config-grid {
                    grid-template-columns: repeat(2, 1fr);
                    gap: 1.75rem;
                }
            }
            .fi-ra-config-card {
                background-color: #FFFFFF;
                border: 1.5px solid #E0E1EB;
                border-radius: 1rem;
                padding: 1.5rem 1.65rem;
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                gap: 1.25rem;
                box-shadow: 0 2px 8px rgba(44, 45, 60, 0.03);
                transition: border-color 0.2s ease, box-shadow 0.2s ease;
            }
            .dark .fi-ra-config-card {
                background-color: #1F2029;
                border-color: #3D3E4D;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
            }
            .fi-ra-config-card:hover {
                border-color: #007A33;
                box-shadow: 0 6px 16px rgba(0, 122, 51, 0.08);
            }
            .dark .fi-ra-config-card:hover {
                border-color: #67EA94;
                box-shadow: 0 6px 16px rgba(103, 234, 148, 0.12);
            }
            .fi-ra-config-card-full {
                grid-column: 1 / -1;
            }

            .fi-ra-config-card-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.75rem;
                margin-bottom: 0.35rem;
            }
            .fi-ra-config-card-title {
                font-size: 0.95rem;
                font-weight: 700;
                color: #2C2D3C;
                display: flex;
                align-items: center;
                gap: 0.45rem;
                margin: 0;
            }
            .dark .fi-ra-config-card-title {
                color: #F0F0F5;
            }
            .fi-ra-config-card-desc {
                font-size: 0.7875rem;
                color: #515267;
                line-height: 1.45;
                margin: 0;
            }
            .dark .fi-ra-config-card-desc {
                color: #C7C8D4;
            }

            .fi-ra-config-card-body {
                display: flex;
                flex-direction: column;
                gap: 1rem;
                margin-top: 1rem;
                flex: 1;
            }

            .fi-ra-config-subgrid-3 {
                display: grid;
                grid-template-columns: 1fr;
                gap: 0.85rem;
            }
            @media (min-width: 640px) {
                .fi-ra-config-subgrid-3 {
                    grid-template-columns: repeat(3, 1fr);
                }
            }

            .fi-ra-config-subgrid-owner {
                display: grid;
                grid-template-columns: 1fr;
                gap: 0.85rem;
            }
            @media (min-width: 640px) {
                .fi-ra-config-subgrid-owner {
                    grid-template-columns: 2fr 1fr;
                }
            }

            .fi-ra-config-subgrid-env {
                display: grid;
                grid-template-columns: 1fr;
                gap: 1rem;
                align-items: center;
            }
            @media (min-width: 640px) {
                .fi-ra-config-subgrid-env {
                    grid-template-columns: 1fr 1fr;
                }
            }

            .fi-ra-config-card-footer {
                display: flex;
                align-items: center;
                justify-content: flex-end;
                padding-top: 1.15rem;
                border-top: 1px solid #E0E1EB;
                margin-top: auto;
            }
            .dark .fi-ra-config-card-footer {
                border-top-color: #353644;
            }

            .fi-ra-preset-group {
                display: flex;
                align-items: center;
                gap: 0.5rem;
                flex-wrap: wrap;
                margin-top: 0.45rem;
            }
            .fi-ra-preset-pill {
                padding: 0.3rem 0.65rem;
                font-size: 0.725rem;
                font-weight: 600;
                border-radius: 0.4rem;
                border: 1px solid #D5D7E2;
                background-color: #F8F9FA;
                color: #515267;
                cursor: pointer;
                transition: all 0.15s ease;
            }
            .dark .fi-ra-preset-pill {
                border-color: #3D3E4D;
                background-color: #181920;
                color: #C7C8D4;
            }
            .fi-ra-preset-pill:hover {
                background-color: #E8F5E9;
                border-color: #007A33;
                color: #007A33;
            }
            .dark .fi-ra-preset-pill:hover {
                background-color: rgba(103, 234, 148, 0.15);
                border-color: #67EA94;
                color: #67EA94;
            }
            .fi-ra-preset-pill-active {
                background-color: rgba(0, 122, 51, 0.12);
                border-color: #007A33;
                color: #007A33;
                font-weight: 700;
            }
            .dark .fi-ra-preset-pill-active {
                background-color: rgba(103, 234, 148, 0.2);
                border-color: #67EA94;
                color: #67EA94;
            }

            .fi-ra-checkbox-box {
                display: flex;
                align-items: center;
                gap: 0.75rem;
                padding: 0.85rem 1rem;
                border-radius: 0.625rem;
                border: 1.5px solid #E0E1EB;
                background-color: #F8F9FA;
                cursor: pointer;
                transition: all 0.15s ease;
            }
            .dark .fi-ra-checkbox-box {
                border-color: #3D3E4D;
                background-color: #181920;
            }
            .fi-ra-checkbox-box:hover {
                border-color: #007A33;
            }
            .dark .fi-ra-checkbox-box:hover {
                border-color: #67EA94;
            }
            .fi-ra-checkbox-box input[type="checkbox"] {
                width: 1.15rem;
                height: 1.15rem;
                accent-color: #007A33;
                cursor: pointer;
            }
            .fi-ra-checkbox-label {
                font-size: 0.8125rem;
                font-weight: 600;
                color: #2C2D3C;
                cursor: pointer;
                user-select: none;
            }
            .dark .fi-ra-checkbox-label {
                color: #F0F0F5;
            }

            .fi-ra-range-slider {
                width: 100%;
                accent-color: #007A33;
                cursor: pointer;
                margin: 0.5rem 0;
            }
            .fi-ra-range-labels {
                display: flex;
                justify-content: space-between;
                font-size: 0.7rem;
                color: #8D8EA6;
            }
            .dark .fi-ra-range-labels {
                color: #7E819B;
            }
            .fi-ra-config-tx-val {
                font-family: 'Ubuntu Mono', monospace;
                font-size: 0.875rem;
                font-weight: 800;
                color: #007A33;
            }
            .dark .fi-ra-config-tx-val {
                color: #67EA94;
            }

            .fi-ra-config-badge {
                font-size: 0.725rem;
                font-weight: 700;
                padding: 0.25rem 0.6rem;
                border-radius: 0.375rem;
                line-height: 1.2;
                white-space: nowrap;
            }
            .fi-ra-config-badge-emerald {
                background-color: rgba(16, 185, 129, 0.12);
                color: #065F46;
                border: 1px solid rgba(16, 185, 129, 0.3);
            }
            .dark .fi-ra-config-badge-emerald {
                color: #67EA94;
                border-color: rgba(103, 234, 148, 0.35);
            }
            .fi-ra-config-badge-amber {
                background-color: rgba(245, 158, 11, 0.12);
                color: #92400E;
                border: 1px solid rgba(245, 158, 11, 0.3);
            }
            .dark .fi-ra-config-badge-amber {
                color: #FCD34D;
                border-color: rgba(245, 158, 11, 0.35);
            }
            .fi-ra-config-badge-blue {
                background-color: rgba(59, 130, 246, 0.12);
                color: #1E40AF;
                border: 1px solid rgba(59, 130, 246, 0.3);
            }
            .dark .fi-ra-config-badge-blue {
                color: #93C5FD;
                border-color: rgba(59, 130, 246, 0.35);
            }
            .fi-ra-config-badge-purple {
                background-color: rgba(168, 85, 247, 0.12);
                color: #6B21A8;
                border: 1px solid rgba(168, 85, 247, 0.3);
            }
            .dark .fi-ra-config-badge-purple {
                color: #D8B4FE;
                border-color: rgba(168, 85, 247, 0.35);
            }
            .fi-ra-config-badge-indigo {
                background-color: rgba(99, 102, 241, 0.12);
                color: #3730A3;
                border: 1px solid rgba(99, 102, 241, 0.3);
            }
            .dark .fi-ra-config-badge-indigo {
                color: #A5B4FC;
                border-color: rgba(99, 102, 241, 0.35);
            }
            .fi-ra-config-badge-teal {
                background-color: rgba(20, 184, 166, 0.12);
                color: #115E59;
                border: 1px solid rgba(20, 184, 166, 0.3);
            }
            .dark .fi-ra-config-badge-teal {
                color: #5EEAD4;
                border-color: rgba(20, 184, 166, 0.35);
            }
            .fi-ra-config-badge-rose {
                background-color: rgba(244, 63, 94, 0.12);
                color: #9F1239;
                border: 1px solid rgba(244, 63, 94, 0.3);
            }
            .dark .fi-ra-config-badge-rose {
                color: #FDA4AF;
                border-color: rgba(244, 63, 94, 0.35);
            }
            .fi-ra-config-help {
                font-size: 0.75rem;
                color: #8D8EA6;
                line-height: 1.4;
                margin-top: 0.35rem;
            }
            .dark .fi-ra-config-help {
                color: #7E819B;
            }
        </style>

        {{-- Aviso destacado de compatibilidad obligatoria de navegador (Google Chrome o Edge) --}}
        <div class="fi-ra-warning-banner">
            <div class="fi-ra-warning-icon">⚠️</div>
            <div class="fi-ra-warning-content">
                <div class="fi-ra-warning-title">{{ __('admin.gestion_routers.warning_browser_title') }}</div>
                <div class="fi-ra-warning-text">
                    {{ __('admin.gestion_routers.warning_browser_desc') }}
                </div>
            </div>
        </div>

        {{-- 1. Hero Banner Institucional con Verde Andalucía --}}
        <div class="fi-ra-hero-banner">
            <div>
                <div class="fi-ra-hero-title">
                    <span>📡</span>
                    <span>{{ __('admin.gestion_routers.title') }}</span>
                </div>
                <div class="fi-ra-hero-desc">
                    {{ __('admin.gestion_routers.subheading') }}
                </div>
            </div>
            <div>
                <span class="fi-ra-status-pill fi-ra-status-connected" style="font-size: 0.75rem;">
                    <span>🛡️</span> Modo Operador Oficial
                </span>
            </div>
        </div>

        {{-- Guía Visual Rápida de Operación en 3 Pasos --}}
        <div class="fi-ra-guide-grid">
            <div class="fi-ra-guide-step">
                <div class="fi-ra-step-num">1</div>
                <div>
                    <div class="fi-ra-step-title">{{ __('admin.gestion_routers.step1_title') }}</div>
                    <div class="fi-ra-step-desc">{{ __('admin.gestion_routers.step1_desc') }}</div>
                </div>
            </div>

            <div class="fi-ra-guide-step">
                <div class="fi-ra-step-num">2</div>
                <div>
                    <div class="fi-ra-step-title">{{ __('admin.gestion_routers.step2_title') }}</div>
                    <div class="fi-ra-step-desc">{{ __('admin.gestion_routers.step2_desc') }}</div>
                </div>
            </div>

            <div class="fi-ra-guide-step">
                <div class="fi-ra-step-num">3</div>
                <div>
                    <div class="fi-ra-step-title">{{ __('admin.gestion_routers.step3_title') }}</div>
                    <div class="fi-ra-step-desc">{{ __('admin.gestion_routers.step3_desc') }}</div>
                </div>
            </div>
        </div>

        {{-- 2. Tarjeta: Conexión con el Nodo Local Físico del Operador --}}
        <div class="fi-ra-card">
            <div class="fi-ra-card-header">
                <div class="fi-ra-title-flex">
                    <div class="fi-ra-icon-badge">🔌</div>
                    <div>
                        <div class="fi-ra-card-heading">{{ __('admin.gestion_routers.local_connection_heading') }}</div>
                        <div class="fi-ra-card-subheading">{{ __('admin.gestion_routers.local_connection_desc') }}</div>
                    </div>
                </div>

                <div>
                    <template x-if="connectionStatus === 'connected'">
                        <span class="fi-ra-status-pill fi-ra-status-connected">
                            <span class="fi-ra-dot fi-ra-dot-connected"></span>
                            {{ __('admin.gestion_routers.status_connected') }}
                            <span x-show="localNode.hexId" x-text="`(${localNode.hexId})`" class="font-mono"></span>
                        </span>
                    </template>

                    <template x-if="connectionStatus === 'connecting'">
                        <span class="fi-ra-status-pill fi-ra-status-connecting">
                            <span class="fi-ra-dot fi-ra-dot-connecting"></span>
                            {{ __('admin.gestion_routers.status_connecting') }}
                        </span>
                    </template>

                    <template x-if="connectionStatus === 'disconnected'">
                        <span class="fi-ra-status-pill fi-ra-status-disconnected">
                            <span class="fi-ra-dot fi-ra-dot-disconnected"></span>
                            {{ __('admin.gestion_routers.status_disconnected') }}
                        </span>
                    </template>

                    <template x-if="connectionStatus === 'error'">
                        <span class="fi-ra-status-pill fi-ra-status-error">
                            <span class="fi-ra-dot fi-ra-dot-error"></span>
                            {{ __('admin.gestion_routers.status_error') }}
                        </span>
                    </template>
                </div>
            </div>

            {{-- Aviso proactivo si el navegador no soporta Web Serial (como Firefox) --}}
            <div x-show="!hasWebSerial && connectionStatus !== 'connected'" style="margin-bottom: 1rem; padding: 0.85rem 1.15rem; background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.25); border-radius: var(--radio-md, 0.5rem); display: flex; align-items: flex-start; gap: 0.75rem;">
                <span style="font-size: 1.25rem; line-height: 1;">💡</span>
                <div style="font-size: 0.84rem; color: var(--color-texto, #cbd5e1); line-height: 1.45;">
                    <strong style="color: #60a5fa;">{{ __('admin.gestion_routers.browser_no_serial_title') }}</strong>
                    <span>{{ __('admin.gestion_routers.browser_no_serial_tip', ['browser' => 'Firefox / Safari']) }}</span>
                </div>
            </div>

            {{-- Formulario de conexión al nodo físico --}}
            <div class="fi-ra-form-grid fi-ra-form-grid-3">
                <div class="fi-ra-form-group">
                    <label class="fi-ra-label">{{ __('admin.gestion_routers.transport_label') }}</label>
                    <select x-model="transportType" :disabled="connectionStatus === 'connected' || connectionStatus === 'connecting'" class="fi-ra-select">
                        <option value="serial">🔌 Web Serial (USB / COM)</option>
                        <option value="bluetooth">📶 Web Bluetooth (BLE)</option>
                        <option value="http">🌐 WiFi Local (HTTP / IP)</option>
                    </select>
                </div>

                <div class="fi-ra-form-group" x-show="transportType === 'serial'">
                    <label class="fi-ra-label">{{ __('admin.gestion_routers.baud_rate_label') }}</label>
                    <select x-model="baudRate" :disabled="connectionStatus === 'connected' || connectionStatus === 'connecting'" class="fi-ra-select font-mono">
                        <option value="115200">115200 baud</option>
                        <option value="921600">921600 baud</option>
                    </select>
                </div>

                <div class="fi-ra-form-group" x-show="transportType === 'http'">
                    <label class="fi-ra-label">{{ __('admin.gestion_routers.http_host_label') }}</label>
                    <input type="text" x-model="httpHost" :disabled="connectionStatus === 'connected' || connectionStatus === 'connecting'" placeholder="192.168.1.100 o meshtastic.local" class="fi-ra-input font-mono" />
                    <p style="margin-top: 0.4rem; font-size: 0.78rem; color: var(--color-texto-2, #94a3b8); line-height: 1.35;">
                        <span style="color: #f59e0b;">⚠️ {{ __('admin.gestion_routers.http_mixed_content_hint') }}</span>
                        <a :href="'http://' + (httpHost.replace(/^https?:\/\//i, '') || '192.168.1.100')" target="_blank" rel="noopener" style="color: #60a5fa; text-decoration: underline; margin-left: 0.25rem;">(Abrir web del nodo ↗)</a>
                    </p>
                </div>

                <div class="fi-ra-form-group">
                    <button type="button" x-show="connectionStatus !== 'connected'" @click="connectLocalNode()" :disabled="connectionStatus === 'connecting'" class="fi-ra-btn fi-ra-btn-primary" style="width: 100%;">
                        <span x-show="connectionStatus !== 'connecting'">⚡ {{ __('admin.gestion_routers.btn_connect') }}</span>
                        <span x-show="connectionStatus === 'connecting'">⏳ {{ __('admin.gestion_routers.status_connecting') }}</span>
                    </button>

                    <button type="button" x-show="connectionStatus === 'connected'" @click="disconnectLocalNode()" class="fi-ra-btn fi-ra-btn-danger" style="width: 100%;">
                        🔌 {{ __('admin.gestion_routers.btn_disconnect') }}
                    </button>
                </div>
            </div>

            {{-- Ficha informativa cuando el nodo local está conectado --}}
            <div x-show="connectionStatus === 'connected'" class="fi-ra-node-banner">
                <div>
                    <div class="fi-ra-node-banner-title">
                        <span>⚡</span>
                        <span>Nodo Local Operativo en Puesto de Trabajo</span>
                    </div>
                    <div class="fi-ra-node-banner-meta">
                        Identificador: <span class="font-mono font-bold" x-text="localNode.hexId || 'Identificando...'"></span>
                        · Puerto activo en navegador · Enlace de radiofrecuencia LoRa listo para inyectar paquetes.
                    </div>
                </div>
                <div class="font-mono text-xs" style="color: #007A33; font-weight: 700;">
                    Estado: ENLACE LORA ACTIVO
                </div>
            </div>

            {{-- Alerta de error si falla la conexión física --}}
            <div x-show="errorMessage" class="p-3 rounded-lg text-xs" style="background-color: rgba(244, 63, 94, 0.12); color: #9B1E15; border: 1px solid rgba(244, 63, 94, 0.3);">
                <strong>⚠️ Fallo de conexión:</strong> <span x-text="errorMessage"></span>
            </div>
        </div>

        {{-- 3. Tarjeta: Selector del Router Objetivo de Andalucía --}}
        <div class="fi-ra-card">
            <div class="fi-ra-card-header">
                <div class="fi-ra-title-flex">
                    <div class="fi-ra-icon-badge">🎯</div>
                    <div>
                        <div class="fi-ra-card-heading">{{ __('admin.gestion_routers.target_router_heading') }}</div>
                        <div class="fi-ra-card-subheading">{{ __('admin.gestion_routers.target_router_desc') }}</div>
                    </div>
                </div>
            </div>

            <div class="fi-ra-form-grid fi-ra-form-grid-2">
                <div class="fi-ra-form-group">
                    <label class="fi-ra-label">{{ __('admin.gestion_routers.select_router_label') }}</label>
                    <select data-router-select @change="onRouterSelectChange($event)" class="fi-ra-select">
                        <option value="">{{ __('admin.gestion_routers.select_placeholder') }}</option>
                        @php
                            $renderGroups = $groupedRouters ?? [];
                            if (empty($renderGroups) && !empty($routers)) {
                                $pNames = \App\Models\CoordinatedRouter::PROVINCES;
                                foreach ($pNames as $iso => $name) {
                                    $renderGroups["{$name} ({$iso})"] = [];
                                }
                                foreach ($routers as $r) {
                                    $rawP = strtoupper(trim((string) ($r['province'] ?? '')));
                                    if (! str_starts_with($rawP, 'ES-') && isset($pNames['ES-'.$rawP])) {
                                        $rawP = 'ES-'.$rawP;
                                    }
                                    if (isset($pNames[$rawP])) {
                                        $renderGroups["{$pNames[$rawP]} ({$rawP})"][] = $r;
                                    } else {
                                        $renderGroups[$rawP ?: 'Otras Provincias'][] = $r;
                                    }
                                }
                                $renderGroups = array_filter($renderGroups, fn ($list) => count($list) > 0);
                            }
                        @endphp
                        @foreach($renderGroups as $provGroupLabel => $provRouters)
                            <optgroup label="{{ $provGroupLabel }}">
                                @foreach($provRouters as $r)
                                    <option value="{{ $r['dec_id'] }}"
                                            data-hex="{{ $r['node_id'] }}"
                                            data-name="{{ $r['short_name'] }} · {{ $r['long_name'] }}"
                                            data-province="{{ $r['province'] }}"
                                            data-role="{{ $r['role'] }}"
                                            data-status="{{ $r['status'] }}">
                                        [{{ $r['province'] }}] {{ $r['short_name'] }} ({{ $r['node_id'] }}) · {{ $r['long_name'] }} [{{ $r['role'] }}]
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>

                <div class="fi-ra-form-group">
                    <label class="fi-ra-label">{{ __('admin.gestion_routers.manual_node_label') }}</label>
                    <div class="fi-ra-suggestions-container" @click.outside="showManualSuggestions = false">
                        <div class="relative flex items-center">
                            <input type="text"
                                   x-model="manualNodeInput"
                                   @input="onManualInputChange()"
                                   @focus="if (manualNodeInput && manualNodeInput.trim()) { showManualSuggestions = true; updateManualSuggestions(); }"
                                   @keydown.arrow-down.prevent="if (manualSuggestions.length > 0) { manualHighlightIndex = (manualHighlightIndex + 1) % manualSuggestions.length; }"
                                   @keydown.arrow-up.prevent="if (manualSuggestions.length > 0) { manualHighlightIndex = (manualHighlightIndex - 1 + manualSuggestions.length) % manualSuggestions.length; }"
                                   @keydown.enter.prevent="if (manualHighlightIndex >= 0 && manualSuggestions[manualHighlightIndex]) { selectManualNodeCandidate(manualSuggestions[manualHighlightIndex]); } else { onManualInputCommit(); }"
                                   @keydown.escape.prevent="showManualSuggestions = false"
                                   placeholder="{{ __('admin.gestion_routers.manual_node_placeholder') }}"
                                   class="fi-ra-input font-mono w-full" />
                            <template x-if="manualSearchingRemote">
                                <div class="absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none">
                                    <div class="fi-ra-spinner-mini"></div>
                                </div>
                            </template>
                        </div>

                        {{-- Menú de Sugerencias Predictivas Flotantes --}}
                        <ul x-show="showManualSuggestions && (manualSuggestions.length > 0 || (manualNodeInput && manualNodeInput.trim().length >= 2))"
                            x-transition
                            class="fi-ra-suggestions-dropdown">
                            <template x-for="(sug, sIdx) in manualSuggestions" :key="sug.hex">
                                <li class="fi-ra-suggestion-item"
                                    :class="{ 'active': sIdx === manualHighlightIndex }"
                                    @mouseenter="manualHighlightIndex = sIdx"
                                    @mousedown.prevent="selectManualNodeCandidate(sug)">
                                    <div class="fi-ra-suggestion-main">
                                        <div class="fi-ra-suggestion-title">
                                            <span x-text="sug.shortName || sug.hex"></span>
                                            <span class="fi-ra-suggestion-hex" x-text="sug.hex"></span>
                                        </div>
                                        <div class="fi-ra-suggestion-desc" x-text="sug.longName || sug.hex"></div>
                                    </div>
                                    <div class="fi-ra-suggestion-badges">
                                        <template x-if="sug.province && sug.province !== '-'">
                                            <span class="fi-ra-badge-prov" x-text="sug.province"></span>
                                        </template>
                                        <template x-if="sug.role">
                                            <span class="fi-ra-badge-role" x-text="sug.role"></span>
                                        </template>
                                        <template x-if="sug.isCustom">
                                            <span class="fi-ra-badge-custom">Manual</span>
                                        </template>
                                    </div>
                                </li>
                            </template>
                            <template x-if="manualSuggestions.length === 0 && !manualSearchingRemote">
                                <li class="fi-ra-suggestion-empty">
                                    <span>No se encontraron nodos coincidentes con "<strong x-text="manualNodeInput"></strong>"</span>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>
            </div>

            {{-- Ficha destacada del router seleccionado --}}
            <div x-show="selectedRouterHex" class="fi-ra-router-summary">
                <div>
                    <div class="fi-ra-router-name" x-text="selectedRouterName || 'Router Seleccionado'"></div>
                    <div class="fi-ra-router-meta-row">
                        <span>ID LoRa: <strong class="font-mono text-emerald-700 dark:text-emerald-400" x-text="selectedRouterHex"></strong></span>
                        <template x-if="selectedRouterProvince">
                            <span x-text="`· Provincia: ${selectedRouterProvince}`"></span>
                        </template>
                        <template x-if="selectedRouterRole">
                            <span x-text="`· Rol actual: ${selectedRouterRole}`"></span>
                        </template>
                    </div>
                </div>

                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
                    {{-- Badge de estado del router --}}
                    <template x-if="selectedRouterStatus">
                        <span class="fi-ra-badge"
                              :class="{
                                  'fi-ra-badge-managed': selectedRouterStatus === 'managed',
                                  'fi-ra-badge-known': selectedRouterStatus === 'known',
                                  'fi-ra-badge-new': selectedRouterStatus === 'new'
                              }"
                              x-text="`Estado: ${selectedRouterStatus.toUpperCase()}`">
                        </span>
                    </template>

                    {{-- Indicador de clave pública en NodeDB local --}}
                    <template x-if="targetHasPublicKeyInLocalRadio()">
                        <span class="fi-ra-badge fi-ra-badge-managed" title="Clave pública registrada en memoria del nodo local.">
                            🔒 Enlace Verificado
                        </span>
                    </template>
                    <template x-if="!targetHasPublicKeyInLocalRadio() && selectedRouterHex">
                        <span class="fi-ra-badge fi-ra-badge-known" title="Transmisión directa por radioenlace LoRa.">
                            📡 Enlace LoRa Directo
                        </span>
                    </template>
                </div>
            </div>

            {{-- Aviso cuando no hay ningún router seleccionado todavía --}}
            <div x-show="!selectedRouterHex" class="p-3 rounded-lg text-xs" style="background-color: rgba(148, 163, 184, 0.08); border: 1px dashed rgba(148, 163, 184, 0.3); color: #64748B;">
                <span>💡 {{ __('admin.gestion_routers.target_none_selected') }}</span>
            </div>
        </div>

        {{-- Banner de Notificaciones del Sistema Meshtastic (Éxito, Error o Advertencia) --}}
        <div x-show="notification.show" x-transition class="fi-ra-notification-banner"
             :class="{
                 'fi-ra-notif-success': notification.type === 'success',
                 'fi-ra-notif-error': notification.type === 'error',
                 'fi-ra-notif-warning': notification.type === 'warning',
                 'fi-ra-notif-info': notification.type === 'info'
             }">
            <div style="display: flex; align-items: center; gap: 0.75rem; flex: 1;">
                <span class="text-xl" x-text="notification.type === 'success' ? '✅' : (notification.type === 'error' ? '❌' : (notification.type === 'warning' ? '⚠️' : 'ℹ️'))"></span>
                <span class="text-sm font-semibold leading-normal" x-text="notification.message"></span>
            </div>
            <button type="button" @click="dismissNotification()" class="fi-ra-notif-close" title="Cerrar aviso">×</button>
        </div>

        {{-- 4. Contenedor de Pestañas de Acciones Operativas --}}
        <div class="fi-ra-card" style="padding: 0; overflow: hidden;">
            {{-- Barra de navegación de pestañas --}}
            <div class="fi-ra-tabs-nav">
                <button type="button" @click="activeTab = 'roles'" :class="activeTab === 'roles' ? 'active' : ''" class="fi-ra-tab-button">
                    <span>🔀</span>
                    <span>{{ __('admin.gestion_routers.tab_roles') }}</span>
                </button>

                <button type="button" @click="activeTab = 'favoritos'" :class="activeTab === 'favoritos' ? 'active' : ''" class="fi-ra-tab-button">
                    <span>⭐</span>
                    <span>{{ __('admin.gestion_routers.tab_favorites') }}</span>
                    <span x-show="getActiveRouterFavorites().length > 0" class="fi-ra-badge fi-ra-badge-managed" style="font-size: 0.7rem; padding: 0.15rem 0.45rem;" x-text="getActiveRouterFavorites().length"></span>
                </button>

                <button type="button" @click="activeTab = 'bloqueados'" :class="activeTab === 'bloqueados' ? 'active' : ''" class="fi-ra-tab-button">
                    <span>🚫</span>
                    <span>{{ __('admin.gestion_routers.tab_blocked') }}</span>
                    <span x-show="getActiveRouterBlocked().length > 0" class="fi-ra-badge fi-ra-badge-blocked" style="font-size: 0.7rem; padding: 0.15rem 0.45rem;" x-text="getActiveRouterBlocked().length"></span>
                </button>

                <button type="button" @click="activeTab = 'sondeo'" :class="activeTab === 'sondeo' ? 'active' : ''" class="fi-ra-tab-button">
                    <span>📡</span>
                    <span>{{ __('admin.gestion_routers.tab_poll') }}</span>
                </button>

                <button type="button" @click="activeTab = 'unicast'" :class="activeTab === 'unicast' ? 'active' : ''" class="fi-ra-tab-button">
                    <span>🎯</span>
                    <span>{{ __('admin.gestion_routers.tab_unicast') }}</span>
                </button>

                <button type="button" @click="activeTab = 'mantenimiento'" :class="activeTab === 'mantenimiento' ? 'active' : ''" class="fi-ra-tab-button">
                    <span>⚙️</span>
                    <span>{{ __('admin.gestion_routers.tab_maintenance') }}</span>
                </button>

                <button type="button" @click="activeTab = 'configuracion'" :class="activeTab === 'configuracion' ? 'active' : ''" class="fi-ra-tab-button">
                    <span>🛠️</span>
                    <span>{{ __('admin.gestion_routers.tab_config') }}</span>
                </button>
            </div>

            {{-- Contenido de las pestañas --}}
            <div class="fi-ra-tab-content">
                {{-- Banner universal de orden administrativa en curso (hasta 60s) --}}
                <div x-show="orderActive" class="mb-6 p-4 rounded-xl border border-blue-500/30 bg-blue-50/80 dark:bg-blue-950/40 flex items-center justify-between gap-4 transition-all shadow-sm">
                    <div class="flex items-center gap-3">
                        <span class="text-2xl animate-spin inline-block">⏳</span>
                        <div>
                            <div class="text-sm font-bold text-blue-900 dark:text-blue-200 flex items-center gap-2">
                                <span>Transmitiendo orden:</span>
                                <span class="font-mono text-emerald-700 dark:text-emerald-400" x-text="orderLabel"></span>
                                <span>hacia</span>
                                <span class="font-mono font-bold" x-text="orderTargetHex"></span>
                            </div>
                            <div class="text-xs text-blue-700 dark:text-blue-300 mt-0.5">
                                Esperando confirmación remota del router por radio LoRa... Por favor, mantén abierta esta pestaña.
                            </div>
                        </div>
                    </div>
                    <div class="shrink-0 flex items-center gap-2 bg-blue-200/70 dark:bg-blue-900/70 px-3.5 py-1.5 rounded-full font-mono text-xs font-bold text-blue-900 dark:text-blue-100 shadow-sm">
                        <span x-text="orderCountdown"></span>s restantes
                    </div>
                </div>

                {{-- PESTAÑA 1: ROLES --}}
                <div x-show="activeTab === 'roles'" class="space-y-6">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <span>🔀</span> {{ __('admin.gestion_routers.roles_title') }}
                        </h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">
                            {{ __('admin.gestion_routers.roles_desc') }}
                        </p>
                    </div>

                    <div class="fi-ra-role-grid">
                        <div class="fi-ra-role-card" :class="selectedRole == 1 ? 'selected' : ''" @click="selectedRole = 1">
                            <div class="fi-ra-role-header">
                                <span class="fi-ra-role-title">CLIENT_MUTE</span>
                                <span class="text-lg">🔇</span>
                            </div>
                            <div class="fi-ra-role-desc">
                                Silencia el nodo. No retransmite paquetes de otros usuarios. Ideal ante spam masivo o saturación temporal en la zona.
                            </div>
                        </div>

                        <div class="fi-ra-role-card" :class="selectedRole == 2 ? 'selected' : ''" @click="selectedRole = 2">
                            <div class="fi-ra-role-header">
                                <span class="fi-ra-role-title">ROUTER</span>
                                <span class="text-lg">⚡</span>
                            </div>
                            <div class="fi-ra-role-desc">
                                Reenvío prioritario inmediato en malla. Reservado para repetidores estratégicos en cotas elevadas aprobados en Andalucía.
                            </div>
                        </div>

                        <div class="fi-ra-role-card" :class="selectedRole == 11 ? 'selected' : ''" @click="selectedRole = 11">
                            <div class="fi-ra-role-header">
                                <span class="fi-ra-role-title">ROUTER_LATE</span>
                                <span class="text-lg">⏱️</span>
                            </div>
                            <div class="fi-ra-role-desc">
                                Reenvío retardado para respaldo. Proporciona redundancia controlada sin colisionar con el router principal.
                            </div>
                        </div>

                        <div class="fi-ra-role-card" :class="selectedRole == 0 ? 'selected' : ''" @click="selectedRole = 0">
                            <div class="fi-ra-role-header">
                                <span class="fi-ra-role-title">CLIENT</span>
                                <span class="text-lg">📱</span>
                            </div>
                            <div class="fi-ra-role-desc">
                                Rol cliente normal estándar con retransmisión comunitaria equilibrada.
                            </div>
                        </div>
                    </div>

                    <div class="fi-ra-action-bar">
                        <div class="fi-ra-action-bar-info">
                            <div class="fi-ra-action-bar-title">
                                <span>Orden preparada:</span>
                                <span class="font-mono text-emerald-700 dark:text-emerald-400 font-bold" x-text="`Cambiar rol a ${getRoleName(selectedRole)}`"></span>
                            </div>
                            <div x-show="selectedRouterHex || manualNodeInput" class="text-xs text-gray-500 dark:text-gray-400">
                                <span>Destino:</span>
                                <strong class="font-mono text-emerald-600 dark:text-emerald-400" x-text="selectedRouterHex || manualNodeInput"></strong>
                                <template x-if="selectedRouterName">
                                    <span class="text-gray-600 dark:text-gray-300" x-text="` · ${selectedRouterName}`"></span>
                                </template>
                            </div>
                            <div x-show="connectionStatus !== 'connected'" class="text-xs flex items-center gap-1.5 text-amber-700 dark:text-amber-400 font-medium">
                                <span>⚠️</span> <span>{{ __('admin.gestion_routers.connect_prompt_hint') }}</span>
                            </div>
                            <div x-show="connectionStatus === 'connected' && !selectedRouterNodeNum && !manualNodeInput" class="text-xs flex items-center gap-1.5 text-amber-700 dark:text-amber-400 font-medium">
                                <span>⚠️</span> <span>{{ __('admin.gestion_routers.select_prompt_hint') }}</span>
                            </div>
                        </div>

                        <div class="fi-ra-action-bar-btn">
                            <button type="button" @click="applyRemoteRole()" :disabled="roleSending || orderActive || connectionStatus !== 'connected' || (!selectedRouterNodeNum && !manualNodeInput)" class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-lg">
                                <span x-show="!roleSending">🚀 {{ __('admin.gestion_routers.btn_apply_role') }}</span>
                                <span x-show="roleSending">⏳ {{ __('admin.gestion_routers.transmitting') }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- PESTAÑA 2: FAVORITOS --}}
                <div x-show="activeTab === 'favoritos'" class="space-y-6">
                    <div class="flex items-start justify-between flex-wrap gap-4">
                        <div>
                            <h3 class="text-base font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                <span>⭐</span> {{ __('admin.gestion_routers.favorites_title') }}
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed max-w-2xl">
                                {{ __('admin.gestion_routers.favorites_desc') }}
                            </p>
                        </div>

                        {{-- Indicador del router objetivo activo --}}
                        <div>
                            <template x-if="getActiveRouterHex()">
                                <div class="flex items-center gap-2 text-xs font-semibold text-emerald-800 dark:text-emerald-300 bg-emerald-500/10 border border-emerald-500/30 px-3 py-1.5 rounded-lg">
                                    <span>🎯 Router activo:</span>
                                    <span class="font-mono font-bold" x-text="getActiveRouterHex()"></span>
                                    <template x-if="selectedRouterName">
                                        <span class="opacity-80" x-text="`· ${selectedRouterName}`"></span>
                                    </template>
                                </div>
                            </template>
                            <template x-if="!getActiveRouterHex()">
                                <div class="flex items-center gap-2 text-xs text-amber-700 dark:text-amber-400 bg-amber-500/10 border border-amber-500/30 px-3 py-1.5 rounded-lg">
                                    <span>⚠️</span> <span>{{ __('admin.gestion_routers.select_prompt_hint') }}</span>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- 1. Nodos favoritos configurados en este router --}}
                    <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/30 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300 flex items-center gap-2">
                                <span>⭐</span>
                                <span>{{ __('admin.gestion_routers.current_favorites_heading') }}</span>
                                <span class="font-mono px-2 py-0.5 rounded-full text-[10px] bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 font-bold"
                                      x-text="`${getActiveRouterFavorites().length} configurados`"></span>
                            </div>
                            <template x-if="getActiveRouterFavorites().length > 0">
                                <button type="button" @click="if (confirm('¿Deseas restablecer la lista de favoritos guardada para este router?')) { clearRouterFavorites(); }"
                                        class="text-[11px] text-gray-500 hover:text-rose-600 dark:text-gray-400 dark:hover:text-rose-400 transition-colors flex items-center gap-1 font-medium">
                                    <span>🗑️</span>
                                    <span>Restablecer lista</span>
                                </button>
                            </template>
                        </div>

                        {{-- Estado vacío --}}
                        <template x-if="getActiveRouterFavorites().length === 0">
                            <div class="text-xs text-gray-500 dark:text-gray-400 py-3 text-center italic bg-white dark:bg-gray-900/40 rounded-lg border border-dashed border-gray-300 dark:border-gray-700">
                                {{ __('admin.gestion_routers.no_favorites_registered') }}
                            </div>
                        </template>

                        {{-- Rejilla de tarjetas de nodos favoritos actuales --}}
                        <div x-show="getActiveRouterFavorites().length > 0" class="fi-ra-active-items-grid">
                            <template x-for="(fav, fIdx) in getActiveRouterFavorites()" :key="fav.hex || fav">
                                <div class="fi-ra-active-item-card">
                                    <div class="flex items-center gap-3 overflow-hidden">
                                        <div class="w-8 h-8 rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center text-sm font-bold shrink-0">
                                            ⭐
                                        </div>
                                        <div class="overflow-hidden">
                                            <div class="font-bold text-xs truncate text-gray-900 dark:text-gray-100" x-text="(fav.shortName || fav.short_name) || (fav.hex || fav)"></div>
                                            <div class="font-mono text-[11px] text-emerald-700 dark:text-emerald-400 truncate" x-text="fav.hex || fav"></div>
                                            <template x-if="(fav.longName || fav.long_name) && (fav.longName || fav.long_name) !== (fav.hex || fav)">
                                                <div class="text-[10px] text-gray-500 truncate" x-text="fav.longName || fav.long_name"></div>
                                            </template>
                                        </div>
                                    </div>
                                    <button type="button" @click="applyRemoteFavorite(fav, 'remove')" :disabled="favoriteSending || orderActive || connectionStatus !== 'connected'"
                                            class="fi-ra-btn fi-ra-btn-danger fi-ra-btn-sm shrink-0" title="Quitar este nodo de favoritos del router">
                                        <span>🗑️</span>
                                        <span class="hidden sm:inline">Quitar</span>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- 2. Buscador en tiempo real de nodos del catálogo --}}
                    <div class="space-y-3">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div>
                                <h4 class="text-sm font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                    <span>🔍</span> <span>Catálogo de Nodos de la Red</span>
                                </h4>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Escribe el nombre o ID para filtrar los nodos conocidos o introducir un nodo manual y añadirlo a favoritos.
                                </p>
                            </div>
                        </div>

                        <div class="fi-ra-search-input-wrap">
                            <span class="fi-ra-search-icon">🔍</span>
                            <input type="text" x-model="searchFavoriteQuery" placeholder="{{ __('admin.gestion_routers.search_nodes_placeholder') }}" class="fi-ra-input fi-ra-search-input" />
                        </div>

                        {{-- Tabla de resultados de búsqueda --}}
                        <div class="fi-ra-table-container">
                            <table class="fi-ra-table">
                                <thead>
                                    <tr>
                                        <th>Nodo / Identidad</th>
                                        <th>Provincia / Red</th>
                                        <th>Rol</th>
                                        <th>Estado en Router</th>
                                        <th style="text-align: right;">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-if="getFilteredFavoriteCandidates().length === 0">
                                        <tr>
                                            <td colspan="5" style="text-align: center; color: #8D8EA6; padding: 2rem;">
                                                No se encontraron nodos coincidentes. Puedes introducir un Node ID arriba en el buscador o en el campo manual inferior.
                                            </td>
                                        </tr>
                                    </template>
                                    <template x-for="c in getFilteredFavoriteCandidates()" :key="c.hex">
                                        <tr>
                                            <td>
                                                <div class="font-bold text-gray-900 dark:text-gray-100 flex items-center gap-1.5">
                                                    <span x-text="c.shortName || c.hex"></span>
                                                    <template x-if="c.isCustom">
                                                        <span class="text-[10px] px-1.5 py-0.5 rounded bg-purple-500/10 text-purple-600 font-mono">Manual</span>
                                                    </template>
                                                </div>
                                                <div class="font-mono text-xs text-emerald-700 dark:text-emerald-400" x-text="c.hex"></div>
                                                <template x-if="c.longName && c.longName !== c.hex">
                                                    <div class="text-[11px] text-gray-500 dark:text-gray-400 truncate max-w-xs" x-text="c.longName"></div>
                                                </template>
                                            </td>
                                            <td>
                                                <template x-if="c.province">
                                                    <span class="fi-ra-badge fi-ra-badge-known" x-text="c.province"></span>
                                                </template>
                                                <template x-if="!c.province">
                                                    <span class="text-xs text-gray-500">Malla Local</span>
                                                </template>
                                            </td>
                                            <td>
                                                <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300" x-text="c.role"></span>
                                            </td>
                                            <td>
                                                <template x-if="isNodeFavoriteInActiveRouter(c.hex)">
                                                    <span class="fi-ra-badge fi-ra-badge-favorite">⭐ En Favoritos</span>
                                                </template>
                                                <template x-if="!isNodeFavoriteInActiveRouter(c.hex) && isNodeBlockedInActiveRouter(c.hex)">
                                                    <span class="fi-ra-badge fi-ra-badge-blocked">🚫 Bloqueado</span>
                                                </template>
                                                <template x-if="!isNodeFavoriteInActiveRouter(c.hex) && !isNodeBlockedInActiveRouter(c.hex)">
                                                    <span class="text-xs text-gray-400">Normal</span>
                                                </template>
                                            </td>
                                            <td style="text-align: right;">
                                                <template x-if="isNodeFavoriteInActiveRouter(c.hex)">
                                                    <button type="button" @click="applyRemoteFavorite(c, 'remove')" :disabled="favoriteSending || orderActive || connectionStatus !== 'connected'"
                                                            class="fi-ra-btn fi-ra-btn-danger fi-ra-btn-sm" title="Quitar de favoritos">
                                                        <span>🗑️ Quitar</span>
                                                    </button>
                                                </template>
                                                <template x-if="!isNodeFavoriteInActiveRouter(c.hex)">
                                                    <button type="button" @click="applyRemoteFavorite(c, 'add')" :disabled="favoriteSending || orderActive || connectionStatus !== 'connected'"
                                                            class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-sm" title="Añadir este nodo a favoritos del router">
                                                        <span>➕ Añadir</span>
                                                    </button>
                                                </template>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- 3. Entrada manual rápida directa --}}
                    <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
                        <div class="text-xs font-semibold text-gray-600 dark:text-gray-400 mb-2">
                            <span>⌨️</span> <span>O introduce directamente un Node ID manual para añadir o quitar:</span>
                        </div>
                        <div class="fi-ra-form-grid" style="grid-template-columns: 2fr 1fr;">
                            <div class="fi-ra-form-group">
                                <input type="text" x-model="favoriteNodeInput" placeholder="!2df0a1b2 o ID decimal" class="fi-ra-input font-mono" />
                            </div>

                            <div style="display: flex; gap: 0.75rem;">
                                <button type="button" @click="applyRemoteFavorite(favoriteNodeInput, 'add')" :disabled="favoriteSending || orderActive || !favoriteNodeInput || connectionStatus !== 'connected'" class="fi-ra-btn fi-ra-btn-primary" style="flex: 1;">
                                    <span>⭐</span> {{ __('admin.gestion_routers.btn_add_favorite') }}
                                </button>

                                <button type="button" @click="applyRemoteFavorite(favoriteNodeInput, 'remove')" :disabled="favoriteSending || orderActive || !favoriteNodeInput || connectionStatus !== 'connected'" class="fi-ra-btn fi-ra-btn-danger" style="flex: 1;">
                                    <span>🗑️</span> {{ __('admin.gestion_routers.btn_remove_favorite') }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div x-show="connectionStatus !== 'connected'" class="text-xs mt-1 flex items-center gap-1.5" style="color: #D97706;">
                        <span>⚠️</span> <span>{{ __('admin.gestion_routers.connect_prompt_hint') }}</span>
                    </div>
                    <div x-show="connectionStatus === 'connected' && !selectedRouterNodeNum && !manualNodeInput" class="text-xs mt-1 flex items-center gap-1.5" style="color: #D97706;">
                        <span>⚠️</span> <span>{{ __('admin.gestion_routers.select_prompt_hint') }}</span>
                    </div>
                </div>

                {{-- PESTAÑA 3: BLOQUEADOS / IGNORADOS --}}
                <div x-show="activeTab === 'bloqueados'" class="space-y-6">
                    <div class="flex items-start justify-between flex-wrap gap-4">
                        <div>
                            <h3 class="text-base font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                <span>🚫</span> {{ __('admin.gestion_routers.blocked_title') }}
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed max-w-2xl">
                                {{ __('admin.gestion_routers.blocked_desc') }}
                            </p>
                        </div>

                        {{-- Indicador del router objetivo activo --}}
                        <div>
                            <template x-if="getActiveRouterHex()">
                                <div class="flex items-center gap-2 text-xs font-semibold text-emerald-800 dark:text-emerald-300 bg-emerald-500/10 border border-emerald-500/30 px-3 py-1.5 rounded-lg">
                                    <span>🎯 Router activo:</span>
                                    <span class="font-mono font-bold" x-text="getActiveRouterHex()"></span>
                                    <template x-if="selectedRouterName">
                                        <span class="opacity-80" x-text="`· ${selectedRouterName}`"></span>
                                    </template>
                                </div>
                            </template>
                            <template x-if="!getActiveRouterHex()">
                                <div class="flex items-center gap-2 text-xs text-amber-700 dark:text-amber-400 bg-amber-500/10 border border-amber-500/30 px-3 py-1.5 rounded-lg">
                                    <span>⚠️</span> <span>{{ __('admin.gestion_routers.select_prompt_hint') }}</span>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- 1. Nodos bloqueados configurados en este router --}}
                    <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/30 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300 flex items-center gap-2">
                                <span>🚫</span>
                                <span>{{ __('admin.gestion_routers.current_blocked_heading') }}</span>
                                <span class="font-mono px-2 py-0.5 rounded-full text-[10px] bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 font-bold"
                                      x-text="`${getActiveRouterBlocked().length} bloqueados`"></span>
                            </div>
                            <template x-if="getActiveRouterBlocked().length > 0">
                                <button type="button" @click="if (confirm('¿Deseas restablecer la lista de nodos bloqueados guardada para este router?')) { clearRouterBlocked(); }"
                                        class="text-[11px] text-gray-500 hover:text-rose-600 dark:text-gray-400 dark:hover:text-rose-400 transition-colors flex items-center gap-1 font-medium">
                                    <span>🗑️</span>
                                    <span>Restablecer lista</span>
                                </button>
                            </template>
                        </div>

                        {{-- Estado vacío --}}
                        <template x-if="getActiveRouterBlocked().length === 0">
                            <div class="text-xs text-gray-500 dark:text-gray-400 py-3 text-center italic bg-white dark:bg-gray-900/40 rounded-lg border border-dashed border-gray-300 dark:border-gray-700">
                                {{ __('admin.gestion_routers.no_blocked_registered') }}
                            </div>
                        </template>

                        {{-- Rejilla de tarjetas de nodos bloqueados actuales --}}
                        <div x-show="getActiveRouterBlocked().length > 0" class="fi-ra-active-items-grid">
                            <template x-for="(blk, bIdx) in getActiveRouterBlocked()" :key="blk.hex || blk">
                                <div class="fi-ra-active-item-card">
                                    <div class="flex items-center gap-3 overflow-hidden">
                                        <div class="w-8 h-8 rounded-lg bg-rose-500/10 text-rose-600 dark:text-rose-400 flex items-center justify-center text-sm font-bold shrink-0">
                                            🚫
                                        </div>
                                        <div class="overflow-hidden">
                                            <div class="font-bold text-xs truncate text-gray-900 dark:text-gray-100" x-text="(blk.shortName || blk.short_name) || (blk.hex || blk)"></div>
                                            <div class="font-mono text-[11px] text-rose-700 dark:text-rose-400 truncate" x-text="blk.hex || blk"></div>
                                            <template x-if="(blk.longName || blk.long_name) && (blk.longName || blk.long_name) !== (blk.hex || blk)">
                                                <div class="text-[10px] text-gray-500 truncate" x-text="blk.longName || blk.long_name"></div>
                                            </template>
                                        </div>
                                    </div>
                                    <button type="button" @click="applyRemoteBlocked(blk, 'remove')" :disabled="blockedSending || orderActive || connectionStatus !== 'connected'"
                                            class="fi-ra-btn fi-ra-btn-warning fi-ra-btn-sm shrink-0" title="Desbloquear este nodo en el router">
                                        <span>🔓</span>
                                        <span class="hidden sm:inline">Desbloquear</span>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- 2. Buscador en tiempo real de nodos a bloquear --}}
                    <div class="space-y-3">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div>
                                <h4 class="text-sm font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                                    <span>🔍</span> <span>Catálogo de Nodos de la Red</span>
                                </h4>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Localiza cualquier nodo conflictivo por nombre o ID y pulsa «Bloquear» para que el router descarte su tráfico.
                                </p>
                            </div>
                        </div>

                        <div class="fi-ra-search-input-wrap">
                            <span class="fi-ra-search-icon">🔍</span>
                            <input type="text" x-model="searchBlockedQuery" placeholder="{{ __('admin.gestion_routers.search_nodes_placeholder') }}" class="fi-ra-input fi-ra-search-input" />
                        </div>

                        {{-- Tabla de resultados de búsqueda para bloqueo --}}
                        <div class="fi-ra-table-container">
                            <table class="fi-ra-table">
                                <thead>
                                    <tr>
                                        <th>Nodo / Identidad</th>
                                        <th>Provincia / Red</th>
                                        <th>Rol</th>
                                        <th>Estado en Router</th>
                                        <th style="text-align: right;">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-if="getFilteredBlockedCandidates().length === 0">
                                        <tr>
                                            <td colspan="5" style="text-align: center; color: #8D8EA6; padding: 2rem;">
                                                No se encontraron nodos coincidentes. Puedes introducir un Node ID arriba en el buscador o en el campo manual inferior.
                                            </td>
                                        </tr>
                                    </template>
                                    <template x-for="c in getFilteredBlockedCandidates()" :key="c.hex">
                                        <tr>
                                            <td>
                                                <div class="font-bold text-gray-900 dark:text-gray-100 flex items-center gap-1.5">
                                                    <span x-text="c.shortName || c.hex"></span>
                                                    <template x-if="c.isCustom">
                                                        <span class="text-[10px] px-1.5 py-0.5 rounded bg-purple-500/10 text-purple-600 font-mono">Manual</span>
                                                    </template>
                                                </div>
                                                <div class="font-mono text-xs text-emerald-700 dark:text-emerald-400" x-text="c.hex"></div>
                                                <template x-if="c.longName && c.longName !== c.hex">
                                                    <div class="text-[11px] text-gray-500 dark:text-gray-400 truncate max-w-xs" x-text="c.longName"></div>
                                                </template>
                                            </td>
                                            <td>
                                                <template x-if="c.province">
                                                    <span class="fi-ra-badge fi-ra-badge-known" x-text="c.province"></span>
                                                </template>
                                                <template x-if="!c.province">
                                                    <span class="text-xs text-gray-500">Malla Local</span>
                                                </template>
                                            </td>
                                            <td>
                                                <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300" x-text="c.role"></span>
                                            </td>
                                            <td>
                                                <template x-if="isNodeBlockedInActiveRouter(c.hex)">
                                                    <span class="fi-ra-badge fi-ra-badge-blocked">🚫 Bloqueado</span>
                                                </template>
                                                <template x-if="!isNodeBlockedInActiveRouter(c.hex) && isNodeFavoriteInActiveRouter(c.hex)">
                                                    <span class="fi-ra-badge fi-ra-badge-favorite">⭐ En Favoritos</span>
                                                </template>
                                                <template x-if="!isNodeBlockedInActiveRouter(c.hex) && !isNodeFavoriteInActiveRouter(c.hex)">
                                                    <span class="text-xs text-gray-400">Normal</span>
                                                </template>
                                            </td>
                                            <td style="text-align: right;">
                                                <template x-if="isNodeBlockedInActiveRouter(c.hex)">
                                                    <button type="button" @click="applyRemoteBlocked(c, 'remove')" :disabled="blockedSending || orderActive || connectionStatus !== 'connected'"
                                                            class="fi-ra-btn fi-ra-btn-warning fi-ra-btn-sm" title="Desbloquear este nodo">
                                                        <span>🔓 Desbloquear</span>
                                                    </button>
                                                </template>
                                                <template x-if="!isNodeBlockedInActiveRouter(c.hex)">
                                                    <button type="button" @click="applyRemoteBlocked(c, 'add')" :disabled="blockedSending || orderActive || connectionStatus !== 'connected'"
                                                            class="fi-ra-btn fi-ra-btn-danger fi-ra-btn-sm" title="Bloquear nodo en el router remoto">
                                                        <span>🚫 Bloquear</span>
                                                    </button>
                                                </template>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- 3. Entrada manual rápida directa --}}
                    <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
                        <div class="text-xs font-semibold text-gray-600 dark:text-gray-400 mb-2">
                            <span>⌨️</span> <span>O introduce directamente un Node ID manual para bloquear o desbloquear:</span>
                        </div>
                        <div class="fi-ra-form-grid" style="grid-template-columns: 2fr 1fr;">
                            <div class="fi-ra-form-group">
                                <input type="text" x-model="blockedNodeInput" placeholder="!2df0a1b2 o ID decimal" class="fi-ra-input font-mono" />
                            </div>

                            <div style="display: flex; gap: 0.75rem;">
                                <button type="button" @click="applyRemoteBlocked(blockedNodeInput, 'add')" :disabled="blockedSending || orderActive || !blockedNodeInput || connectionStatus !== 'connected'" class="fi-ra-btn fi-ra-btn-danger" style="flex: 1;">
                                    <span>🚫</span> {{ __('admin.gestion_routers.btn_add_blocked') }}
                                </button>

                                <button type="button" @click="applyRemoteBlocked(blockedNodeInput, 'remove')" :disabled="blockedSending || orderActive || !blockedNodeInput || connectionStatus !== 'connected'" class="fi-ra-btn fi-ra-btn-warning" style="flex: 1;">
                                    <span>🔓</span> {{ __('admin.gestion_routers.btn_remove_blocked') }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div x-show="connectionStatus !== 'connected'" class="text-xs mt-1 flex items-center gap-1.5" style="color: #D97706;">
                        <span>⚠️</span> <span>{{ __('admin.gestion_routers.connect_prompt_hint') }}</span>
                    </div>
                    <div x-show="connectionStatus === 'connected' && !selectedRouterNodeNum && !manualNodeInput" class="text-xs mt-1 flex items-center gap-1.5" style="color: #D97706;">
                        <span>⚠️</span> <span>{{ __('admin.gestion_routers.select_prompt_hint') }}</span>
                    </div>
                </div>

                {{-- PESTAÑA 3: SONDEO DE MALLA (BROADCAST) --}}
                <div x-show="activeTab === 'sondeo'" class="space-y-6">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <span>📡</span> {{ __('admin.gestion_routers.poll_title') }}
                        </h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">
                            {{ __('admin.gestion_routers.poll_desc') }}
                        </p>
                    </div>

                    <div class="fi-ra-action-grid fi-ra-action-grid-3">
                        <button type="button" @click="sendMeshPoll('nodeinfo')" :disabled="pollSending || connectionStatus !== 'connected'" class="fi-ra-action-card">
                            <div class="fi-ra-action-icon">📡</div>
                            <div class="fi-ra-action-title">{{ __('admin.gestion_routers.btn_poll_nodeinfo') }}</div>
                            <div class="fi-ra-action-desc">
                                Anuncia la identidad de tu nodo local a toda la malla (^all). Los routers cercanos registrarán tu clave pública y actualizarán su NodeDB.
                            </div>
                        </button>

                        <button type="button" @click="sendMeshPoll('position')" :disabled="pollSending || connectionStatus !== 'connected'" class="fi-ra-action-card">
                            <div class="fi-ra-action-icon">📍</div>
                            <div class="fi-ra-action-title">{{ __('admin.gestion_routers.btn_poll_position') }}</div>
                            <div class="fi-ra-action-desc">
                                Transmite tus coordenadas GPS o posición fija configurada a toda la malla (^all).
                            </div>
                        </button>

                        <button type="button" @click="sendMeshPoll('telemetry')" :disabled="pollSending || connectionStatus !== 'connected'" class="fi-ra-action-card">
                            <div class="fi-ra-action-icon">🔋</div>
                            <div class="fi-ra-action-title">{{ __('admin.gestion_routers.btn_poll_telemetry') }}</div>
                            <div class="fi-ra-action-desc">
                                Emite tus métricas de batería, voltaje y saturación de canal (ChUtil / AirUtil) a la malla (^all).
                            </div>
                        </button>
                    </div>

                    <div x-show="connectionStatus !== 'connected'" class="text-xs mt-1 flex items-center gap-1.5" style="color: #D97706;">
                        <span>⚠️</span> <span>{{ __('admin.gestion_routers.connect_prompt_hint') }}</span>
                    </div>
                </div>

                {{-- PESTAÑA 4: PETICIÓN A UN NODO (UNICAST) --}}
                <div x-show="activeTab === 'unicast'" class="space-y-6">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <span>🎯</span> {{ __('admin.gestion_routers.unicast_title') }}
                        </h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">
                            {{ __('admin.gestion_routers.unicast_desc') }}
                        </p>
                    </div>

                    {{-- Barra de búsqueda más estrecha, centrada y separada de los botones inferiores --}}
                    <div class="fi-ra-unicast-search-wrapper" style="max-width: 460px; margin-left: auto; margin-right: auto; margin-bottom: 2.25rem; width: 100%; display: flex; flex-direction: column; align-items: center;">
                        <label class="fi-ra-label" style="text-align: center; margin-bottom: 0.5rem; width: 100%; display: block;">
                            {{ __('admin.gestion_routers.unicast_target_label') }}
                        </label>

                        <div class="fi-ra-unicast-input-group" style="display: flex; align-items: center; gap: 0.5rem; width: 100%;">
                            {{-- Botón verde "Router Actual" a la izquierda (habilitado solo si hay router en Opción A o B) --}}
                            <button type="button"
                                    @click="setUnicastTargetToActiveRouter()"
                                    :disabled="!hasActiveRouter()"
                                    class="fi-ra-btn-current-router"
                                    :title="hasActiveRouter() ? `Copiar ${getActiveRouterHex()} como destinatario` : 'Selecciona primero un router en la Opción A o B'">
                                <span>📡</span>
                                <span>Router Actual</span>
                            </button>

                            {{-- Campo de búsqueda con autocompletado entre todos los nodos --}}
                            <div class="fi-ra-suggestions-container" style="flex: 1 1 auto; min-width: 0; width: auto;" @click.outside="showUnicastSuggestions = false">
                                <div class="relative flex items-center" style="position: relative; display: flex; align-items: center; width: 100%;">
                                    <input type="text"
                                           x-model="unicastTargetInput"
                                           @input="onUnicastInputChange()"
                                           @focus="if (unicastTargetInput && unicastTargetInput.trim()) { showUnicastSuggestions = true; updateUnicastSuggestions(); }"
                                           @keydown.arrow-down.prevent="if (unicastSuggestions.length > 0) { unicastHighlightIndex = (unicastHighlightIndex + 1) % unicastSuggestions.length; }"
                                           @keydown.arrow-up.prevent="if (unicastSuggestions.length > 0) { unicastHighlightIndex = (unicastHighlightIndex - 1 + unicastSuggestions.length) % unicastSuggestions.length; }"
                                           @keydown.enter.prevent="if (unicastHighlightIndex >= 0 && unicastSuggestions[unicastHighlightIndex]) { selectUnicastNodeCandidate(unicastSuggestions[unicastHighlightIndex]); }"
                                           @keydown.escape.prevent="showUnicastSuggestions = false"
                                           :placeholder="getActiveRouterHex() ? `Por defecto: ${getActiveRouterHex()} o busca por nombre` : 'Introduce !hex, decimal o busca por nombre'"
                                           class="fi-ra-input font-mono w-full"
                                           style="width: 100%;" />
                                    <template x-if="unicastSearchingRemote">
                                        <div style="position: absolute; right: 0.75rem; top: 50%; transform: translateY(-50%); pointer-events: none;">
                                            <div class="fi-ra-spinner-mini"></div>
                                        </div>
                                    </template>
                                </div>

                                {{-- Menú de Sugerencias Predictivas Flotantes --}}
                                <ul x-show="showUnicastSuggestions && (unicastSuggestions.length > 0 || (unicastTargetInput && unicastTargetInput.trim().length >= 2))"
                                    x-transition
                                    class="fi-ra-suggestions-dropdown">
                                    <template x-for="(sug, sIdx) in unicastSuggestions" :key="sug.hex">
                                        <li class="fi-ra-suggestion-item"
                                            :class="{ 'active': sIdx === unicastHighlightIndex }"
                                            @mouseenter="unicastHighlightIndex = sIdx"
                                            @mousedown.prevent="selectUnicastNodeCandidate(sug)">
                                            <div class="fi-ra-suggestion-main">
                                                <div class="fi-ra-suggestion-title">
                                                    <span x-text="sug.shortName || sug.hex"></span>
                                                    <span class="fi-ra-suggestion-hex" x-text="sug.hex"></span>
                                                </div>
                                                <div class="fi-ra-suggestion-desc" x-text="sug.longName || sug.hex"></div>
                                            </div>
                                            <div class="fi-ra-suggestion-badges">
                                                <template x-if="sug.province && sug.province !== '-'">
                                                    <span class="fi-ra-badge-prov" x-text="sug.province"></span>
                                                </template>
                                                <template x-if="sug.role">
                                                    <span class="fi-ra-badge-role" x-text="sug.role"></span>
                                                </template>
                                                <template x-if="sug.isCustom">
                                                    <span class="fi-ra-badge-custom">Manual</span>
                                                </template>
                                            </div>
                                        </li>
                                    </template>
                                    <template x-if="unicastSuggestions.length === 0 && !unicastSearchingRemote">
                                        <li class="fi-ra-suggestion-empty">
                                            <span>No se encontraron nodos coincidentes con "<strong x-text="unicastTargetInput"></strong>"</span>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        </div>

                        {{-- Ayuda / Indicador del destinatario actual --}}
                        <div class="fi-ra-unicast-hint" style="margin-top: 0.5rem; text-align: center; font-size: 0.75rem; width: 100%;">
                            <template x-if="unicastTargetInput && unicastTargetInput.trim()">
                                <span>Destino fijado: <strong class="font-mono text-emerald-600 dark:text-emerald-400" x-text="unicastTargetInput.trim()"></strong></span>
                            </template>
                            <template x-if="!unicastTargetInput || !unicastTargetInput.trim()">
                                <span>
                                    <template x-if="hasActiveRouter()">
                                        <span>Sin valor escrito: se enviará por defecto al router actual (<strong class="font-mono text-emerald-600 dark:text-emerald-400" x-text="getActiveRouterHex()"></strong>).</span>
                                    </template>
                                    <template x-if="!hasActiveRouter()">
                                        <span>Indica un nodo destino o selecciona un router en la barra superior.</span>
                                    </template>
                                </span>
                            </template>
                        </div>
                    </div>

                    <div class="fi-ra-action-grid fi-ra-action-grid-5">
                        <button type="button" @click="sendUnicastRequest('nodeinfo')" :disabled="unicastSending || orderActive || tracerouteActive || connectionStatus !== 'connected'" class="fi-ra-action-card">
                            <div class="fi-ra-action-icon">ℹ️</div>
                            <div class="fi-ra-action-title">{{ __('admin.gestion_routers.btn_req_nodeinfo') }}</div>
                            <div class="fi-ra-action-desc">Identidad, modelo de hardware y roles del nodo.</div>
                        </button>

                        <button type="button" @click="sendUnicastRequest('position')" :disabled="unicastSending || orderActive || tracerouteActive || connectionStatus !== 'connected'" class="fi-ra-action-card">
                            <div class="fi-ra-action-icon">📍</div>
                            <div class="fi-ra-action-title">{{ __('admin.gestion_routers.btn_req_position') }}</div>
                            <div class="fi-ra-action-desc">Coordenadas y altitud GPS directa.</div>
                        </button>

                        <button type="button" @click="sendUnicastRequest('telemetry')" :disabled="unicastSending || orderActive || tracerouteActive || connectionStatus !== 'connected'" class="fi-ra-action-card">
                            <div class="fi-ra-action-icon">🔋</div>
                            <div class="fi-ra-action-title">{{ __('admin.gestion_routers.btn_req_telemetry') }}</div>
                            <div class="fi-ra-action-desc">Batería, voltaje y presión del canal (ChUtil).</div>
                        </button>

                        <button type="button" @click="sendUnicastRequest('environment')" :disabled="unicastSending || orderActive || tracerouteActive || connectionStatus !== 'connected'" class="fi-ra-action-card">
                            <div class="fi-ra-action-icon">🌡️</div>
                            <div class="fi-ra-action-title">Telemetría Ambiental</div>
                            <div class="fi-ra-action-desc">Temperatura, humedad y presión atmosférica.</div>
                        </button>

                        <button type="button" @click="sendUnicastRequest('traceroute')" :disabled="unicastSending || orderActive || tracerouteActive || connectionStatus !== 'connected'" class="fi-ra-action-card">
                            <div class="fi-ra-action-icon">🔄</div>
                            <div class="fi-ra-action-title">{{ __('admin.gestion_routers.btn_req_traceroute') }}</div>
                            <div class="fi-ra-action-desc">Rastreo de saltos y calidad SNR de retorno (35s).</div>
                        </button>
                    </div>

                    {{-- Caja de estado reactivo y resultados de Traceroute (espera de 35s) --}}
                    <div x-show="tracerouteActive || tracerouteResult" class="p-4 rounded-xl border transition-all mt-3"
                         :style="tracerouteActive ? 'background-color: rgba(59, 130, 246, 0.08); border-color: rgba(59, 130, 246, 0.3);' : 'background-color: rgba(16, 185, 129, 0.08); border-color: rgba(16, 185, 129, 0.3);'">
                        <div class="flex items-center justify-between mb-2">
                            <div class="text-xs font-bold uppercase tracking-wider flex items-center gap-2"
                                 :style="tracerouteActive ? 'color: #2563EB;' : 'color: #059669;'">
                                <span x-show="tracerouteActive" class="animate-spin inline-block">🔄</span>
                                <span x-show="!tracerouteActive">📍</span>
                                <span>Ruta Traceroute hacia <strong class="font-mono" x-text="tracerouteTargetHex"></strong></span>
                            </div>
                            <template x-if="tracerouteActive">
                                <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900/60 dark:text-blue-300">
                                    <span x-text="tracerouteCountdown"></span>s restantes
                                </span>
                            </template>
                        </div>

                        <template x-if="tracerouteActive">
                            <div class="text-xs text-gray-600 dark:text-gray-300">
                                Emitiendo sonda de enrutamiento por radiofrecuencia a través de los nodos de la malla... Esperando hasta 35 segundos a que los paquetes de ida y vuelta completen el recorrido.
                            </div>
                        </template>

                        <template x-if="tracerouteResult">
                            <div class="mt-2 p-3 rounded-lg bg-white/70 dark:bg-black/30 font-mono text-xs font-bold text-emerald-800 dark:text-emerald-300 border border-emerald-500/20"
                                 x-text="tracerouteResult">
                            </div>
                        </template>
                    </div>

                    <div x-show="connectionStatus !== 'connected'" class="text-xs mt-1 flex items-center gap-1.5" style="color: #D97706;">
                        <span>⚠️</span> <span>{{ __('admin.gestion_routers.connect_prompt_hint') }}</span>
                    </div>
                    <div x-show="connectionStatus === 'connected' && !unicastTargetInput && !selectedRouterHex && !manualNodeInput" class="text-xs mt-1 flex items-center gap-1.5" style="color: #D97706;">
                        <span>⚠️</span> <span>{{ __('admin.gestion_routers.select_prompt_hint') }}</span>
                    </div>
                </div>

                {{-- PESTAÑA 5: MANTENIMIENTO --}}
                <div x-show="activeTab === 'mantenimiento'" class="space-y-6">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <span>⚙️</span> {{ __('admin.gestion_routers.maintenance_title') }}
                        </h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">
                            {{ __('admin.gestion_routers.maintenance_desc') }}
                        </p>
                    </div>

                    <div class="fi-ra-reboot-box">
                        <div class="font-bold text-base text-amber-800 dark:text-amber-300 flex items-center gap-2">
                            <span>⚠️</span> {{ __('admin.gestion_routers.reboot_heading') }}
                        </div>
                        <p class="text-xs text-amber-800/80 dark:text-amber-200/80 leading-relaxed">
                            {{ __('admin.gestion_routers.reboot_desc') }}
                        </p>

                        <div class="fi-ra-reboot-footer-bar">
                            <div style="display: flex; align-items: center; gap: 0.75rem;">
                                <label class="fi-ra-label" style="margin: 0; font-size: 0.875rem;">{{ __('admin.gestion_routers.delay_secs_label') }}:</label>
                                <input type="number" min="1" max="600" x-model="rebootSeconds" class="fi-ra-input font-mono" style="width: 6.5rem; text-align: center; padding: 0.5rem 0.75rem;" />
                                <span class="text-xs text-gray-600 dark:text-gray-300 font-semibold">segundos</span>
                            </div>

                            <div class="fi-ra-action-bar-btn">
                                <button type="button" @click="applyRemoteReboot()" :disabled="rebootSending || orderActive || connectionStatus !== 'connected' || (!selectedRouterNodeNum && !manualNodeInput)" class="fi-ra-btn fi-ra-btn-warning fi-ra-btn-lg">
                                    <span x-show="!rebootSending">⚠️ {{ __('admin.gestion_routers.btn_apply_reboot') }}</span>
                                    <span x-show="rebootSending">⏳ {{ __('admin.gestion_routers.transmitting') }}</span>
                                </button>
                            </div>
                        </div>

                        <div x-show="connectionStatus !== 'connected'" class="text-xs flex items-center gap-1.5 text-amber-800 dark:text-amber-300 font-medium">
                            <span>⚠️</span> <span>{{ __('admin.gestion_routers.connect_prompt_hint') }}</span>
                        </div>
                        <div x-show="connectionStatus === 'connected' && !selectedRouterNodeNum && !manualNodeInput" class="text-xs flex items-center gap-1.5 text-amber-800 dark:text-amber-300 font-medium">
                            <span>⚠️</span> <span>{{ __('admin.gestion_routers.select_prompt_hint') }}</span>
                        </div>
                    </div>
                </div>

                {{-- PESTAÑA 7: CONFIGURACIÓN REMOTA --}}
                <div x-show="activeTab === 'configuracion'" class="fi-ra-config-pane">
                    <div class="fi-ra-config-header">
                        <div>
                            <h3 class="fi-ra-config-title">
                                <span>🛠️</span> {{ __('admin.gestion_routers.config_title') }}
                            </h3>
                            <p class="fi-ra-config-desc">
                                {{ __('admin.gestion_routers.config_desc') }}
                            </p>
                        </div>

                        {{-- Barra de acción superior: Consultar configuración e indicador de estado --}}
                        <div class="fi-ra-config-actions">
                            <template x-if="configForm.last_detected_at">
                                <div class="fi-ra-config-last-sync">
                                    <span>🕒</span>
                                    <span>{{ __('admin.gestion_routers.config_last_sync') }}</span>
                                    <strong style="color: #2C2D3C;" class="dark:text-gray-200" x-text="new Date(configForm.last_detected_at).toLocaleTimeString()"></strong>
                                </div>
                            </template>

                            <button type="button" @click="fetchRemoteNodeConfig()" :disabled="configSaving.fetching || orderActive || connectionStatus !== 'connected' || !getActiveRouterHex()" class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-sm" title="{{ __('admin.gestion_routers.btn_fetch_config_desc') }}">
                                <span x-show="!configSaving.fetching">🔍 {{ __('admin.gestion_routers.btn_fetch_config') }}</span>
                                <span x-show="configSaving.fetching">⏳ {{ __('admin.gestion_routers.fetching_config') }}</span>
                            </button>
                        </div>
                    </div>

                    {{-- Banner si no hay conexión o no hay router seleccionado --}}
                    <div x-show="connectionStatus !== 'connected'" class="fi-ra-prompt-banner">
                        <span>⚠️</span> <span>{{ __('admin.gestion_routers.connect_prompt_hint') }}</span>
                    </div>
                    <div x-show="connectionStatus === 'connected' && !getActiveRouterHex()" class="fi-ra-prompt-banner">
                        <span>⚠️</span> <span>{{ __('admin.gestion_routers.select_prompt_hint') }}</span>
                    </div>

                    {{-- Grid de 7 configuraciones independientes --}}
                    <div class="fi-ra-config-grid">

                        {{-- 1. Posición Fija (Coordenadas) --}}
                        <div class="fi-ra-config-card">
                            <div>
                                <div class="fi-ra-config-card-header">
                                    <h4 class="fi-ra-config-card-title">
                                        <span>📍</span> {{ __('admin.gestion_routers.config_position_title') }}
                                    </h4>
                                    <span class="fi-ra-config-badge fi-ra-config-badge-emerald">GPS / Fijo</span>
                                </div>
                                <p class="fi-ra-config-card-desc">
                                    {{ __('admin.gestion_routers.config_position_desc') }}
                                </p>

                                <div class="fi-ra-config-card-body">
                                    <div class="fi-ra-config-subgrid-3">
                                        <div class="fi-ra-form-group">
                                            <label class="fi-ra-label">{{ __('admin.gestion_routers.config_lat_label') }}</label>
                                            <input type="number" step="0.0000001" min="-90" max="90" x-model="configForm.latitude" placeholder="36.7345" class="fi-ra-input" style="font-family: monospace; font-size: 0.8125rem;" />
                                        </div>
                                        <div class="fi-ra-form-group">
                                            <label class="fi-ra-label">{{ __('admin.gestion_routers.config_lon_label') }}</label>
                                            <input type="number" step="0.0000001" min="-180" max="180" x-model="configForm.longitude" placeholder="-6.4321" class="fi-ra-input" style="font-family: monospace; font-size: 0.8125rem;" />
                                        </div>
                                        <div class="fi-ra-form-group">
                                            <label class="fi-ra-label">{{ __('admin.gestion_routers.config_alt_label') }}</label>
                                            <input type="number" step="1" x-model="configForm.altitude" placeholder="120" class="fi-ra-input" style="font-family: monospace; font-size: 0.8125rem;" />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="fi-ra-config-card-footer">
                                <button type="button" @click="saveRouterPosition()" :disabled="configSaving.position || orderActive || connectionStatus !== 'connected' || !getActiveRouterHex()" class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-sm">
                                    <span x-show="!configSaving.position">💾 {{ __('admin.gestion_routers.btn_save_position') }}</span>
                                    <span x-show="configSaving.position">⏳ {{ __('admin.gestion_routers.transmitting') }}</span>
                                </button>
                            </div>
                        </div>

                        {{-- 2. Multiplicador ADC para la Batería --}}
                        <div class="fi-ra-config-card">
                            <div>
                                <div class="fi-ra-config-card-header">
                                    <h4 class="fi-ra-config-card-title">
                                        <span>🔋</span> {{ __('admin.gestion_routers.config_adc_title') }}
                                    </h4>
                                    <span class="fi-ra-config-badge fi-ra-config-badge-amber">PowerConfig</span>
                                </div>
                                <p class="fi-ra-config-card-desc">
                                    {{ __('admin.gestion_routers.config_adc_desc') }}
                                </p>

                                <div class="fi-ra-config-card-body">
                                    <div class="fi-ra-form-group">
                                        <label class="fi-ra-label">{{ __('admin.gestion_routers.config_adc_label') }}</label>
                                        <input type="number" step="0.01" min="0" max="100" x-model="configForm.adc_multiplier_override" placeholder="Ej: 3.20 ó 5.15" class="fi-ra-input" style="font-family: monospace; font-size: 0.8125rem;" />
                                    </div>
                                    <div class="fi-ra-config-help">
                                        Calibra el voltaje reportado en telemetría ante divisores resistivos no estándar de placas solares o baterías LiFePO4 / 18650.
                                    </div>
                                </div>
                            </div>

                            <div class="fi-ra-config-card-footer">
                                <button type="button" @click="saveRouterAdcMultiplier()" :disabled="configSaving.adc || orderActive || connectionStatus !== 'connected' || !getActiveRouterHex()" class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-sm">
                                    <span x-show="!configSaving.adc">💾 {{ __('admin.gestion_routers.btn_save_adc') }}</span>
                                    <span x-show="configSaving.adc">⏳ {{ __('admin.gestion_routers.transmitting') }}</span>
                                </button>
                            </div>
                        </div>

                        {{-- 3. Identidad (Nombre Largo y Nombre Corto) --}}
                        <div class="fi-ra-config-card">
                            <div>
                                <div class="fi-ra-config-card-header">
                                    <h4 class="fi-ra-config-card-title">
                                        <span>🏷️</span> {{ __('admin.gestion_routers.config_owner_title') }}
                                    </h4>
                                    <span class="fi-ra-config-badge fi-ra-config-badge-blue">User / Owner</span>
                                </div>
                                <p class="fi-ra-config-card-desc">
                                    {{ __('admin.gestion_routers.config_owner_desc') }}
                                </p>

                                <div class="fi-ra-config-card-body">
                                    <div class="fi-ra-config-subgrid-owner">
                                        <div class="fi-ra-form-group">
                                            <label class="fi-ra-label">{{ __('admin.gestion_routers.config_long_name_label') }}</label>
                                            <input type="text" maxlength="32" x-model="configForm.long_name" placeholder="Ej: Router Sierra CA01" class="fi-ra-input" style="font-size: 0.8125rem;" />
                                        </div>
                                        <div class="fi-ra-form-group">
                                            <label class="fi-ra-label">{{ __('admin.gestion_routers.config_short_name_label') }}</label>
                                            <input type="text" maxlength="4" x-model="configForm.short_name" placeholder="CA01" class="fi-ra-input" style="font-family: monospace; text-transform: uppercase; text-align: center; font-size: 0.8125rem;" />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="fi-ra-config-card-footer">
                                <button type="button" @click="saveRouterOwner()" :disabled="configSaving.owner || orderActive || connectionStatus !== 'connected' || !getActiveRouterHex()" class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-sm">
                                    <span x-show="!configSaving.owner">💾 {{ __('admin.gestion_routers.btn_save_owner') }}</span>
                                    <span x-show="configSaving.owner">⏳ {{ __('admin.gestion_routers.transmitting') }}</span>
                                </button>
                            </div>
                        </div>

                        {{-- 4. Transmit Power TX (LoRa) --}}
                        <div class="fi-ra-config-card">
                            <div>
                                <div class="fi-ra-config-card-header">
                                    <h4 class="fi-ra-config-card-title">
                                        <span>📡</span> {{ __('admin.gestion_routers.config_tx_title') }}
                                    </h4>
                                    <span class="fi-ra-config-badge fi-ra-config-badge-purple">LoRaConfig</span>
                                </div>
                                <p class="fi-ra-config-card-desc">
                                    {{ __('admin.gestion_routers.config_tx_desc') }}
                                </p>

                                <div class="fi-ra-config-card-body">
                                    <div class="fi-ra-form-group">
                                        <div style="display: flex; align-items: center; justify-content: space-between;">
                                            <label class="fi-ra-label">{{ __('admin.gestion_routers.config_tx_label') }}</label>
                                            <span class="fi-ra-config-tx-val" x-text="`${configForm.tx_power || 30} dBm`"></span>
                                        </div>
                                        <input type="range" min="1" max="30" step="1" x-model="configForm.tx_power" class="fi-ra-range-slider" />
                                        <div class="fi-ra-range-labels">
                                            <span>1 dBm (Mín)</span>
                                            <span>20 dBm (SX1262 STD)</span>
                                            <span>30 dBm (PA 1W Máx)</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="fi-ra-config-card-footer">
                                <button type="button" @click="saveRouterTxPower()" :disabled="configSaving.tx_power || orderActive || connectionStatus !== 'connected' || !getActiveRouterHex()" class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-sm">
                                    <span x-show="!configSaving.tx_power">💾 {{ __('admin.gestion_routers.btn_save_tx') }}</span>
                                    <span x-show="configSaving.tx_power">⏳ {{ __('admin.gestion_routers.transmitting') }}</span>
                                </button>
                            </div>
                        </div>

                        {{-- 5. NodeInfo Broadcast Interval --}}
                        <div class="fi-ra-config-card">
                            <div>
                                <div class="fi-ra-config-card-header">
                                    <h4 class="fi-ra-config-card-title">
                                        <span>⏱️</span> {{ __('admin.gestion_routers.config_node_info_title') }}
                                    </h4>
                                    <span class="fi-ra-config-badge fi-ra-config-badge-indigo">DeviceConfig</span>
                                </div>
                                <p class="fi-ra-config-card-desc">
                                    {{ __('admin.gestion_routers.config_node_info_desc') }}
                                </p>

                                <div class="fi-ra-config-card-body">
                                    <div class="fi-ra-form-group">
                                        <label class="fi-ra-label">{{ __('admin.gestion_routers.config_node_info_label') }}</label>
                                        <div style="display: flex; align-items: center; gap: 0.65rem;">
                                            <input type="number" min="60" max="604800" step="60" x-model="configForm.node_info_broadcast_secs" placeholder="259200" class="fi-ra-input" style="font-family: monospace; font-size: 0.8125rem;" />
                                            <span style="font-family: monospace; font-size: 0.8125rem; color: #8D8EA6; white-space: nowrap;" x-text="`(${(configForm.node_info_broadcast_secs / 3600).toFixed(1)} h)`"></span>
                                        </div>
                                    </div>
                                    <div class="fi-ra-preset-group">
                                        <button type="button" @click="configForm.node_info_broadcast_secs = 86400" class="fi-ra-preset-pill" :class="{ 'fi-ra-preset-pill-active': configForm.node_info_broadcast_secs == 86400 }">24h Mín. (86400s)</button>
                                        <button type="button" @click="configForm.node_info_broadcast_secs = 172800" class="fi-ra-preset-pill" :class="{ 'fi-ra-preset-pill-active': configForm.node_info_broadcast_secs == 172800 }">48h (172800s)</button>
                                        <button type="button" @click="configForm.node_info_broadcast_secs = 259200" class="fi-ra-preset-pill" :class="{ 'fi-ra-preset-pill-active': configForm.node_info_broadcast_secs == 259200 }">72h Rec. (259200s)</button>
                                    </div>
                                </div>
                            </div>

                            <div class="fi-ra-config-card-footer">
                                <button type="button" @click="saveRouterNodeInfoInterval()" :disabled="configSaving.node_info || orderActive || connectionStatus !== 'connected' || !getActiveRouterHex()" class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-sm">
                                    <span x-show="!configSaving.node_info">💾 {{ __('admin.gestion_routers.btn_save_node_info') }}</span>
                                    <span x-show="configSaving.node_info">⏳ {{ __('admin.gestion_routers.transmitting') }}</span>
                                </button>
                            </div>
                        </div>

                        {{-- 6. Device Metrics Interval --}}
                        <div class="fi-ra-config-card">
                            <div>
                                <div class="fi-ra-config-card-header">
                                    <h4 class="fi-ra-config-card-title">
                                        <span>📊</span> {{ __('admin.gestion_routers.config_device_metrics_title') }}
                                    </h4>
                                    <span class="fi-ra-config-badge fi-ra-config-badge-teal">TelemetryModule</span>
                                </div>
                                <p class="fi-ra-config-card-desc">
                                    {{ __('admin.gestion_routers.config_device_metrics_desc') }}
                                </p>

                                <div class="fi-ra-config-card-body">
                                    <div class="fi-ra-form-group">
                                        <label class="fi-ra-label">{{ __('admin.gestion_routers.config_device_metrics_label') }}</label>
                                        <div style="display: flex; align-items: center; gap: 0.65rem;">
                                            <input type="number" min="60" max="604800" step="60" x-model="configForm.device_update_interval" placeholder="14400" class="fi-ra-input" style="font-family: monospace; font-size: 0.8125rem;" />
                                            <span style="font-family: monospace; font-size: 0.8125rem; color: #8D8EA6; white-space: nowrap;" x-text="`(${(configForm.device_update_interval / 3600).toFixed(1)} h)`"></span>
                                        </div>
                                    </div>
                                    <div class="fi-ra-preset-group">
                                        <button type="button" @click="configForm.device_update_interval = 7200" class="fi-ra-preset-pill" :class="{ 'fi-ra-preset-pill-active': configForm.device_update_interval == 7200 }">2h Mín. (7200s)</button>
                                        <button type="button" @click="configForm.device_update_interval = 14400" class="fi-ra-preset-pill" :class="{ 'fi-ra-preset-pill-active': configForm.device_update_interval == 14400 }">4h Solar Rec. (14400s)</button>
                                        <button type="button" @click="configForm.device_update_interval = 21600" class="fi-ra-preset-pill" :class="{ 'fi-ra-preset-pill-active': configForm.device_update_interval == 21600 }">6h Troncal Rec. (21600s)</button>
                                    </div>
                                </div>
                            </div>

                            <div class="fi-ra-config-card-footer">
                                <button type="button" @click="saveRouterDeviceMetricsInterval()" :disabled="configSaving.device_metrics || orderActive || connectionStatus !== 'connected' || !getActiveRouterHex()" class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-sm">
                                    <span x-show="!configSaving.device_metrics">💾 {{ __('admin.gestion_routers.btn_save_device_metrics') }}</span>
                                    <span x-show="configSaving.device_metrics">⏳ {{ __('admin.gestion_routers.transmitting') }}</span>
                                </button>
                            </div>
                        </div>

                        {{-- 7. Mediciones Ambientales (Environment Measurements) --}}
                        <div class="fi-ra-config-card fi-ra-config-card-full">
                            <div>
                                <div class="fi-ra-config-card-header">
                                    <h4 class="fi-ra-config-card-title">
                                        <span>🌡️</span> {{ __('admin.gestion_routers.config_env_title') }}
                                    </h4>
                                    <span class="fi-ra-config-badge fi-ra-config-badge-rose">Environment Sensors</span>
                                </div>
                                <p class="fi-ra-config-card-desc">
                                    {{ __('admin.gestion_routers.config_env_desc') }}
                                </p>

                                <div class="fi-ra-config-card-body">
                                    <div class="fi-ra-config-subgrid-env">
                                        <label for="envEnabled" class="fi-ra-checkbox-box">
                                            <input type="checkbox" id="envEnabled" x-model="configForm.environment_measurement_enabled" />
                                            <span class="fi-ra-checkbox-label">
                                                {{ __('admin.gestion_routers.config_env_enabled_label') }}
                                            </span>
                                        </label>

                                        <div class="fi-ra-form-group">
                                            <label class="fi-ra-label">{{ __('admin.gestion_routers.config_env_interval_label') }}</label>
                                            <div style="display: flex; align-items: center; gap: 0.65rem;">
                                                <input type="number" min="60" max="604800" step="60" x-model="configForm.environment_update_interval" placeholder="14400" class="fi-ra-input" style="font-family: monospace; font-size: 0.8125rem;" />
                                                <span style="font-family: monospace; font-size: 0.8125rem; color: #8D8EA6; white-space: nowrap;" x-text="`(${(configForm.environment_update_interval / 3600).toFixed(1)} h)`"></span>
                                            </div>
                                            <div class="fi-ra-preset-group" style="margin-top: 0.5rem;">
                                                <button type="button" @click="configForm.environment_update_interval = 7200" class="fi-ra-preset-pill" :class="{ 'fi-ra-preset-pill-active': configForm.environment_update_interval == 7200 }">2h (7200s)</button>
                                                <button type="button" @click="configForm.environment_update_interval = 14400" class="fi-ra-preset-pill" :class="{ 'fi-ra-preset-pill-active': configForm.environment_update_interval == 14400 }">4h Rec. (14400s)</button>
                                                <button type="button" @click="configForm.environment_update_interval = 21600" class="fi-ra-preset-pill" :class="{ 'fi-ra-preset-pill-active': configForm.environment_update_interval == 21600 }">6h (21600s)</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="fi-ra-config-card-footer">
                                <button type="button" @click="saveRouterEnvironment()" :disabled="configSaving.environment || orderActive || connectionStatus !== 'connected' || !getActiveRouterHex()" class="fi-ra-btn fi-ra-btn-primary fi-ra-btn-sm">
                                    <span x-show="!configSaving.environment">💾 {{ __('admin.gestion_routers.btn_save_env') }}</span>
                                    <span x-show="configSaving.environment">⏳ {{ __('admin.gestion_routers.transmitting') }}</span>
                                </button>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        {{-- 5. Tarjeta: Consola / Terminal de Actividad en Tiempo Real --}}
        <div class="fi-ra-terminal-card">
            <div class="fi-ra-terminal-topbar">
                <div class="fi-ra-terminal-title">
                    <span>📟</span>
                    <span>{{ __('admin.gestion_routers.terminal_heading') }}</span>
                    <span style="font-size: 0.75rem; color: #94A3B8; font-weight: normal;" x-text="`(${logs.length} eventos registrados)`"></span>
                </div>

                <div style="display: flex; align-items: center; gap: 0.65rem;">
                    {{-- Filtro de eventos --}}
                    <select x-model="logFilter" class="fi-ra-select" style="padding: 0.3rem 0.6rem; font-size: 0.75rem; width: auto; background-color: #1E293B; color: #F1F5F9; border-color: #334155;">
                        <option value="all">Todos los eventos</option>
                        <option value="tx">Solo TX (Transmitidos)</option>
                        <option value="rx">Solo RX (Recibidos)</option>
                        <option value="ack">Solo ACKs</option>
                        <option value="error">Solo Errores</option>
                    </select>

                    <button type="button" @click="copyLogs()" class="fi-ra-btn" style="background-color: #1E293B; color: #F1F5F9; border: 1px solid #334155; padding: 0.35rem 0.75rem; font-size: 0.75rem;">
                        📋 Copiar
                    </button>

                    <button type="button" @click="clearLogs()" class="fi-ra-btn" style="background-color: #1E293B; color: #F1F5F9; border: 1px solid #334155; padding: 0.35rem 0.75rem; font-size: 0.75rem;">
                        🗑️ Limpiar
                    </button>
                </div>
            </div>

            <div id="meshAdminConsole" class="fi-ra-terminal-body">
                <template x-if="filteredLogs.length === 0">
                    <div style="color: #64748B; font-style: italic; text-align: center; padding: 3rem 1rem;">
                        {{ __('admin.gestion_routers.terminal_empty') }}
                    </div>
                </template>

                <template x-for="(l, idx) in filteredLogs" :key="idx">
                    <div class="fi-ra-terminal-line">
                        <span style="color: #64748B; user-select: none;" x-text="`[${l.time}]`"></span>
                        
                        <template x-if="l.type === 'tx'">
                            <span class="fi-ra-log-badge fi-ra-log-tx">TX ➡️</span>
                        </template>
                        <template x-if="l.type === 'rx'">
                            <span class="fi-ra-log-badge fi-ra-log-rx">RX ⬅️</span>
                        </template>
                        <template x-if="l.type === 'ack'">
                            <span class="fi-ra-log-badge fi-ra-log-ack">ACK ✅</span>
                        </template>
                        <template x-if="l.type === 'error'">
                            <span class="fi-ra-log-badge fi-ra-log-error">ERR ❌</span>
                        </template>
                        <template x-if="l.type === 'info'">
                            <span class="fi-ra-log-badge fi-ra-log-info">INFO</span>
                        </template>

                        <span style="flex: 1; word-break: break-all;" x-text="l.text"></span>
                    </div>
                </template>
            </div>
        </div>
    </div>
</x-filament-panels::page>
