<!DOCTYPE html>
<html lang="es" data-base-url="<?php echo simulator_h($baseUrl); ?>" data-instance-id="<?php echo simulator_h($instanceId); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo simulator_h($pageTitle); ?></title>
    <link rel="stylesheet" href="<?php echo simulator_h($stylesUrl); ?>">
</head>
<body>
    <main class="layout">
        <div class="workspace">
            <section class="simulator-pane">
                <section class="hero card">
                    <div class="hero-brand">
                        <img class="hero-logo" src="<?php echo simulator_h(simulator_asset_url('ara-logo.svg')); ?>" alt="ARA">
                        <div class="hero-brand-copy">
                            <p class="eyebrow">simulador ara</p>
                            <p class="hero-kicker">ARA</p>
                        </div>
                    </div>
                    <h1>Simulador ARA de Efectivo</h1>
                    <p class="lead">
                        Borrador funcional en PHP con API REST JSON para estado, cobros, rellenado, inventario y vaciados.
                    </p>
                    <div class="status-strip">
                        <span id="heartbeatBadge" class="badge badge-neutral">Cargando</span>
                        <span id="heartbeatMessage" class="muted">Leyendo estado de la maquina...</span>
                    </div>
                    <!-- Instancias: permite separar el estado por persona/equipo sin duplicar el proyecto. -->
                    <form id="instanceForm" class="instance-form">
                        <label for="instanceId">Instancia</label>
                        <div class="instance-row">
                            <input id="instanceId" name="instance" type="text" value="<?php echo simulator_h($instanceId); ?>" maxlength="40" placeholder="default">
                            <button type="submit" class="button button-secondary">Cambiar</button>
                            <button id="copyInstanceUrl" type="button" class="button">Copiar URL</button>
                        </div>
                        <p class="hint">Usa una instancia distinta por caja, terminal o entorno, por ejemplo <strong>caja-1</strong>, <strong>caja-2</strong> o <strong>integracion-api</strong>.</p>
                    </form>
                </section>

                <section class="grid two-columns">
                    <article class="card">
                        <h2>Estado e Incidencias</h2>
                        <div id="heartbeatMeta" class="meta-list"></div>
                        <form id="issueForm" class="stack">
                            <label for="issueCode">Incidencia actual</label>
                            <select id="issueCode" name="issue_code"></select>
                            <button type="submit" class="button button-primary">Aplicar incidencia</button>
                        </form>
                    </article>

                    <article class="card">
                        <h2>Nuevo Cobro</h2>
                        <form id="transactionForm" class="stack">
                            <label for="transactionId">ID de transaccion ARA</label>
                            <input id="transactionId" name="transaction_id" type="text" maxlength="80" placeholder="TX-ARA-537">
                            <p class="hint">Opcional. Si lo informas, el simulador devolvera el mismo ID en el payload de respuesta.</p>
                            <label for="amount">Importe en centimos</label>
                            <input id="amount" name="amount" type="number" min="1" step="1" placeholder="11260">
                            <p class="hint">Ejemplo: <strong>11260</strong> equivale a 112,60 EUR.</p>
                            <button type="submit" class="button button-primary">Iniciar cobro</button>
                        </form>
                        <div id="transactionSummary" class="summary-box"></div>
                    </article>
                </section>

                <section class="grid two-columns">
                    <article class="card">
                        <h2>Rellenado</h2>
                        <div class="button-row">
                            <button id="startRefill" class="button">Abrir rellenado</button>
                            <button id="finalizeRefill" class="button button-secondary">Finalizar rellenado</button>
                        </div>
                        <div id="refillSummary" class="summary-box"></div>
                    </article>

                    <article class="card">
                        <h2>Vaciados</h2>
                        <div class="button-row">
                            <button id="emptyCoins" class="button">Vaciar monedas</button>
                            <button id="emptyBills" class="button">Vaciar solo billetes</button>
                            <button id="emptyWork" class="button button-secondary">Vaciado de trabajo</button>
                            <button id="emptyFull" class="button button-danger">Vaciar completo</button>
                        </div>
                        <p class="hint">Los vaciados parciales mueven inventario al cajon de retirada. El vaciado completo deja inventario y cajon de retirada a cero.</p>
                        <details class="work-empty-panel">
                            <summary>Minimos para vaciado de trabajo</summary>
                            <p class="hint">Indica cuantas unidades quieres conservar en inventario. El exceso se mueve al cajon de retirada.</p>
                            <div id="workMinimums" class="minimum-grid"></div>
                        </details>
                    </article>
                </section>

                <section class="card">
                    <h2>Insercion de Efectivo</h2>
                    <p class="hint">Estos botones simulan pulsaciones de monedas y billetes cuando hay un cobro o un rellenado activos.</p>
                    <div class="denomination-area">
                        <div>
                            <h3>Monedas</h3>
                            <div id="coinButtons" class="button-grid"></div>
                        </div>
                        <div>
                            <h3>Billetes</h3>
                            <div id="billButtons" class="button-grid"></div>
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="section-head">
                        <h2>Inventario</h2>
                        <div id="inventoryTotals" class="muted"></div>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Tipo</th>
                                    <th>Denominacion</th>
                                    <th>Unidades</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody id="inventoryRows"></tbody>
                        </table>
                    </div>
                </section>

                <section class="card">
                        <h2>Cajon de Retirada</h2>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Tipo</th>
                                    <th>Denominacion</th>
                                    <th>Unidades</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody id="stackerRows"></tbody>
                        </table>
                    </div>
                    <p id="stackerTotal" class="muted"></p>
                </section>
            </section>

            <aside class="api-pane">
                <details class="card api-lab-card" open>
                    <summary class="api-lab-summary">
                        <div>
                            <p class="eyebrow">laboratorio api rest</p>
                            <h2>Simulador de Peticiones</h2>
                            <p class="api-lab-lead">
                                A la derecha tienes un banco de pruebas para desarrollo: selecciona una ruta, ajusta el JSON y lanza la misma llamada que haria una integracion REST.
                            </p>
                        </div>
                        <span class="api-lab-toggle">Plegable</span>
                    </summary>

                    <div class="api-lab-body">
                        <div class="api-note api-note-soft">
                            <strong>Mismo backend, dos vistas.</strong>
                            <p>
                                Lo que envies desde este panel afecta al simulador de la izquierda. Tambien tienes ejemplos listos para <code>fetch</code> y <code>cURL</code>.
                            </p>
                        </div>

                        <div id="apiPresetButtons" class="api-preset-grid"></div>

                        <form id="apiWorkbenchForm" class="stack api-workbench-form">
                            <div class="stack">
                                <label for="apiEndpointSelect">Ruta</label>
                                <select id="apiEndpointSelect" name="api_endpoint"></select>
                            </div>

                            <div class="api-request-head">
                                <span id="apiMethodBadge" class="badge badge-neutral">GET</span>
                                <code id="apiPathBadge" class="api-path-badge">/api/heartbeat</code>
                            </div>

                            <div class="api-note">
                                <strong id="apiEndpointTitle">Salud de la maquina</strong>
                                <p id="apiEndpointDescription" class="hint"></p>
                                <p class="api-url-line">
                                    <span>URL real</span>
                                    <code id="apiUrlPreview"></code>
                                </p>
                            </div>

                            <div class="stack">
                                <label for="apiRequestBody">Cuerpo JSON</label>
                                <textarea id="apiRequestBody" name="api_request_body" spellcheck="false"></textarea>
                                <p id="apiBodyHint" class="hint">Esta ruta no necesita cuerpo.</p>
                            </div>

                            <div class="button-row">
                                <button id="apiSend" type="submit" class="button button-primary">Enviar peticion</button>
                                <button id="apiCopyCurl" type="button" class="button">Copiar cURL</button>
                                <button id="apiCopyFetch" type="button" class="button button-secondary">Copiar ejemplo fetch</button>
                            </div>
                        </form>

                        <div class="api-code-grid">
                            <section class="api-code-card">
                                <div class="section-head api-mini-head">
                                    <h3>Ejemplo cURL</h3>
                                </div>
                                <pre id="apiCurlCode" class="code-block"></pre>
                            </section>

                            <section class="api-code-card">
                                <div class="section-head api-mini-head">
                                    <h3>Ejemplo fetch</h3>
                                </div>
                                <pre id="apiFetchCode" class="code-block"></pre>
                            </section>
                        </div>

                        <section class="api-response-card">
                            <div class="section-head api-mini-head">
                                <h3>Respuesta</h3>
                            </div>
                            <div class="api-response-meta">
                                <span id="apiResponseStatus" class="api-response-status">Sin ejecutar</span>
                                <span id="apiResponseRoute" class="api-response-chip">GET /api/heartbeat</span>
                            </div>
                            <p id="apiResponseUrl" class="muted api-response-url">Todavia no se ha enviado ninguna peticion desde este panel.</p>
                            <pre id="apiResponseBody" class="code-block">Ejecuta una peticion para ver aqui la respuesta JSON.</pre>
                        </section>
                    </div>
                </details>
            </aside>
        </div>

        <section id="feedback" class="feedback feedback-info" aria-live="polite">Simulador listo para cargar.</section>
    </main>

    <script src="<?php echo simulator_h($scriptUrl); ?>"></script>
</body>
</html>
