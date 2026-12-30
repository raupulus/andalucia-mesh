/*
 * Copyright © 2025-26 l5yth & contributors
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

/**
 * Límites numéricos del frontend de PotatoMesh 1.0.0 adaptados para Andalucía Mesh (CUST-06).
 *
 * Se rebaja `NODE_TABLE_RENDER_CAP` de 250 a 100 nodos iniciales en tabla para
 * reducir ~8.500 elementos DOM en la carga inicial de `/` y `/nodes` (cada fila
 * de nodo incluye su fila desplegable oculta UX9). El botón nativo «Show all N nodes»
 * permanece intacto para desplegar el listado completo bajo demanda.
 *
 * @module main/constants
 */

import { SNAPSHOT_WINDOW } from '../snapshot-aggregator.js';

/** Número máximo de nodos solicitados por página a la API. */
export const NODE_LIMIT = 1000;

/**
 * Tope inicial de filas renderizadas en la tabla de nodos (CUST-06: 100 frente
 * a 250 upstream para aligerar el DOM en móviles y escritorio).
 */
export const NODE_TABLE_RENDER_CAP = 100;

/** Número máximo de trazas solicitadas por página a la API. */
export const TRACE_LIMIT = 200;

/** Antigüedad máxima (segundos) de las trazas mostradas en el mapa. */
export const TRACE_MAX_AGE_SECONDS = 28 * 24 * 60 * 60;

/** Tamaño de ventana para el agregador de instantáneas. */
export const SNAPSHOT_LIMIT = SNAPSHOT_WINDOW;

/**
 * Clave de `localStorage` que indica que la caché persistente contiene datos.
 * Compartida entre `main.js` y `main/boot-prefetch.js`.
 */
export const BOOT_CACHE_FLAG = 'pm:cache-present';
