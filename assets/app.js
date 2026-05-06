const apiPresets = [
  {
    id: "heartbeat",
    label: "Estado",
    title: "Salud de la maquina",
    method: "GET",
    path: "/api/heartbeat",
    description: "Consulta el estado operativo actual para integraciones que solo necesitan disponibilidad y codigo de estado.",
    body: null,
    bodyHint: "Esta ruta no necesita cuerpo.",
  },
  {
    id: "start-transaction",
    label: "Iniciar cobro",
    title: "Alta de transaccion",
    method: "POST",
    path: "/api/transaction",
    description: "Abre un cobro nuevo en centimos. La maquina queda esperando inserciones de monedas o billetes.",
    body: {
      transaction_id: "TX-ARA-537",
      amount: 537,
    },
    bodyHint: "transaction_id es opcional. amount va en centimos. Ejemplo: 537 equivale a 5,37 EUR.",
  },
  {
    id: "transaction-status",
    label: "Estado cobro",
    title: "Consulta de transaccion",
    method: "GET",
    path: "/api/transaction",
    description: "Consulta el cobro activo y el ultimo completado.",
    body: null,
    bodyHint: "Esta ruta no necesita cuerpo.",
  },
  {
    id: "refill-start",
    label: "Abrir rellenado",
    title: "Inicio de rellenado",
    method: "POST",
    path: "/api/refill/start",
    description: "Activa el modo rellenado para que las inserciones entren a inventario en lugar de a una transaccion.",
    body: {},
    bodyHint: "No necesita datos adicionales. Basta con un objeto JSON vacio.",
  },
  {
    id: "refill-finalize",
    label: "Finalizar rellenado",
    title: "Cierre de rellenado",
    method: "POST",
    path: "/api/refill/finalize",
    description: "Cierra el rellenado actual y consolida el efectivo insertado en el inventario.",
    body: {},
    bodyHint: "No necesita datos adicionales. Basta con un objeto JSON vacio.",
  },
  {
    id: "inventory",
    label: "Inventario",
    title: "Lectura de inventario",
    method: "GET",
    path: "/api/inventory",
    description: "Devuelve el detalle de monedas, billetes y cajon de retirada con totales formateados.",
    body: null,
    bodyHint: "Esta ruta no necesita cuerpo.",
  },
  {
    id: "insert-denomination",
    label: "Insertar efectivo",
    title: "Simulacion de moneda o billete",
    method: "POST",
    path: "/api/sim/insert",
    description: "Inserta una denominacion en centimos sobre el cobro o el rellenado activos.",
    body: {
      denomination: 500,
    },
    bodyHint: "denomination representa la pieza insertada en centimos. Ejemplo: 500 = 5 EUR.",
  },
  {
    id: "empty-bills",
    label: "Vaciar billetes",
    title: "Vaciado al cajon de retirada",
    method: "POST",
    path: "/api/empty/bills",
    description: "Mueve los billetes reciclables al cajon de retirada y deja las monedas donde estan.",
    body: {},
    bodyHint: "No necesita datos adicionales. Basta con un objeto JSON vacio.",
  },
  {
    id: "empty-coins",
    label: "Vaciar monedas",
    title: "Vaciado de monedas al cajon de retirada",
    method: "POST",
    path: "/api/empty/coins",
    description: "Mueve todas las monedas del inventario al cajon de retirada y deja los billetes donde estan.",
    body: {},
    bodyHint: "No necesita datos adicionales. Basta con un objeto JSON vacio.",
  },
  {
    id: "empty-work",
    label: "Vaciado trabajo",
    title: "Vaciado de trabajo con minimos",
    method: "POST",
    path: "/api/empty/work",
    description: "Conserva los minimos indicados por denominacion y mueve el exceso al cajon de retirada.",
    body: {
      minimums: {
        5000: 4,
        2000: 4,
        1000: 10,
        500: 10,
        200: 0,
        100: 0,
        50: 0,
        20: 0,
        10: 0,
        5: 0,
        2: 0,
        1: 0,
      },
    },
    bodyHint: "minimums indica cuantas unidades conservar en inventario por denominacion.",
  },
  {
    id: "empty-full",
    label: "Vaciar completo",
    title: "Vaciado total de la maquina",
    method: "POST",
    path: "/api/empty/full",
    description: "Elimina el inventario completo de la maquina y deja el estado a cero.",
    body: {},
    bodyHint: "No necesita datos adicionales. Basta con un objeto JSON vacio.",
  },
  {
    id: "reset-machine",
    label: "Reinicio",
    title: "Reinicio de la maquina",
    method: "POST",
    path: "/api/reset",
    description: "Cancela operaciones activas, limpia incidencias simuladas y deja la maquina en reposo sin perder inventario ni cajon de retirada.",
    body: {},
    bodyHint: "No necesita datos adicionales. Basta con un objeto JSON vacio.",
  },
  {
    id: "set-issue",
    label: "Aplicar incidencia",
    title: "Cambio de incidencia",
    method: "POST",
    path: "/api/admin/issue",
    description: "Fuerza un estado de incidencia en la maquina para probar el estado y los flujos de error.",
    body: {
      issue_code: "coin_hopper_broken",
    },
    bodyHint: "Usa issue_code = ok para limpiar la incidencia actual.",
  },
];

const state = {
  dashboard: null,
  apiWorkbench: {
    selectedId: apiPresets[0].id,
    drafts: Object.fromEntries(
      apiPresets.map((preset) => [
        preset.id,
        preset.body === null ? "" : JSON.stringify(preset.body, null, 2),
      ])
    ),
  },
};

const appBaseUrl = document.documentElement.dataset.baseUrl || "";
const simulatorInstanceId = document.documentElement.dataset.instanceId || "default";

function withInstanceParam(url) {
  // Instancias: todas las llamadas API llevan la instancia actual para no mezclar estados.
  const instanceUrl = new URL(url, window.location.href);
  instanceUrl.searchParams.set("instance", simulatorInstanceId);

  return instanceUrl.pathname + instanceUrl.search;
}

function buildUrl(path) {
  if (!path.startsWith("/")) {
    return `${appBaseUrl}/${path}`;
  }

  return `${appBaseUrl}${path}`;
}

function buildApiUrl(path) {
  const normalizedPath = path.startsWith("/") ? path : `/${path}`;
  return withInstanceParam(`${appBaseUrl}${normalizedPath}`);
}

function buildAbsoluteApiUrl(path) {
  return new URL(buildApiUrl(path), window.location.href).href;
}

function prettyJson(value) {
  if (typeof value === "undefined") {
    return "";
  }

  return JSON.stringify(value, null, 2);
}

function escapeShellSingleQuotes(value) {
  return value.replace(/'/g, "'\"'\"'");
}

function escapeHtml(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

function getFetchBodyExpression(rawBody) {
  const normalized = rawBody.trim() || "{}";

  try {
    const parsed = JSON.parse(normalized);
    return prettyJson(parsed);
  } catch (error) {
    return `JSON.parse(${JSON.stringify(normalized)})`;
  }
}

function getApiPreset(id) {
  return apiPresets.find((preset) => preset.id === id) || apiPresets[0];
}

function getSelectedApiPreset() {
  return getApiPreset(state.apiWorkbench.selectedId);
}

function normalizeInstanceId(value) {
  // Instancias: sanea el texto para que se pueda usar como nombre de carpeta seguro.
  const normalized = String(value || "default")
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9_-]+/g, "-")
    .replace(/^[-_]+|[-_]+$/g, "");

  return normalized || "default";
}

function buildInstanceUrl(instanceId) {
  const url = new URL(window.location.href);
  url.pathname = `${appBaseUrl || ""}/`;
  url.search = "";
  url.searchParams.set("instance", normalizeInstanceId(instanceId));

  return url.href;
}

async function requestApi(path, options = {}) {
  const headers = {
    Accept: "application/json",
    ...(options.body !== undefined ? { "Content-Type": "application/json" } : {}),
    ...(options.headers || {}),
  };

  const response = await fetch(buildApiUrl(path), {
    ...options,
    headers,
  });

  const raw = await response.text();
  let data = null;

  try {
    data = raw ? JSON.parse(raw) : {};
  } catch (parseError) {
    const snippet = raw.trim().slice(0, 400);
    const error = new Error(
      snippet.startsWith("<!DOCTYPE") || snippet.startsWith("<")
        ? `La API ha devuelto HTML en vez de JSON en ${response.url}.`
        : "La API ha devuelto una respuesta que no es JSON valido."
    );
    error.status = response.status;
    error.url = response.url;
    error.payload = { raw: snippet };
    throw error;
  }

  return { response, data, raw };
}

async function api(path, options = {}) {
  const { response, data } = await requestApi(path, options);

  if (!response.ok || data.success === false) {
    const error = new Error(data.message || "Error inesperado");
    error.payload = data;
    error.status = response.status;
    error.url = response.url;
    throw error;
  }

  return data;
}

function setFeedback(message, tone = "info") {
  const node = document.getElementById("feedback");
  node.textContent = message;
  node.className = `feedback feedback-${tone}`;
}

function money(value) {
  return new Intl.NumberFormat("es-ES", {
    style: "currency",
    currency: "EUR",
  }).format((value || 0) / 100);
}

function renderHeartbeat(heartbeat) {
  const badge = document.getElementById("heartbeatBadge");
  const message = document.getElementById("heartbeatMessage");
  const meta = document.getElementById("heartbeatMeta");
  const currentIssue = document.getElementById("issueCode");

  badge.textContent = heartbeat.code;
  badge.className = `badge badge-${heartbeat.status}`;
  message.textContent = heartbeat.message;

  meta.innerHTML = `
    <div><strong>Estado:</strong> ${heartbeat.status}</div>
    <div><strong>Modo:</strong> ${heartbeat.machine_mode}</div>
    <div><strong>Disponible:</strong> ${heartbeat.available ? "si" : "no"}</div>
    <div><strong>Actualizado:</strong> ${heartbeat.updated_at}</div>
  `;

  if (currentIssue && heartbeat.code !== "machine_in_use") {
    currentIssue.value = heartbeat.code === "ok" ? "ok" : heartbeat.code;
  }
}

function renderIssueOptions(issues) {
  const select = document.getElementById("issueCode");

  if (select.options.length > 0) {
    return;
  }

  select.innerHTML = issues
    .map((issue) => `<option value="${issue.code}">${issue.label}</option>`)
    .join("");
}

function renderTransaction(transaction) {
  const target = document.getElementById("transactionSummary");
  const current = transaction.current;
  const last = transaction.last_completed;

  if (current) {
    const eventCount = current.denominations?.events?.length || 0;
    target.innerHTML = `
      <div><strong>Activa:</strong> ${escapeHtml(current.id)}</div>
      <div><strong>Estado:</strong> ${escapeHtml(current.status)}</div>
      <div><strong>Pedido:</strong> ${current.requested_amount_formatted}</div>
      <div><strong>Insertado:</strong> ${current.inserted_amount_formatted}</div>
      <div><strong>Restante:</strong> ${current.remaining_amount_formatted}</div>
      <div><strong>Cambio:</strong> ${current.change_due_formatted}</div>
      <div><strong>Eventos ARA:</strong> ${eventCount}</div>
      <div><strong>Mensaje:</strong> ${escapeHtml(current.message)}</div>
    `;
    return;
  }

  if (last) {
    const change = last.change_given.length
      ? last.change_given.map((row) => `${row.count} x ${row.label}`).join(", ")
      : "Sin cambio";
    const eventCount = last.denominations?.events?.length || 0;

    target.innerHTML = `
      <div><strong>Ultimo cobro:</strong> ${escapeHtml(last.id)}</div>
      <div><strong>Estado:</strong> ${escapeHtml(last.status)}</div>
      <div><strong>Pedido:</strong> ${last.requested_amount_formatted}</div>
      <div><strong>Insertado:</strong> ${last.inserted_amount_formatted}</div>
      <div><strong>Cambio devuelto:</strong> ${change}</div>
      <div><strong>Eventos ARA:</strong> ${eventCount}</div>
      <div><strong>Finalizado:</strong> ${last.completed_at || "-"}</div>
    `;
    return;
  }

  target.innerHTML = `<div class="muted">No hay cobros activos ni historico todavia.</div>`;
}

function renderRefill(refill) {
  const target = document.getElementById("refillSummary");
  const current = refill.current;
  const last = refill.last_completed;

  if (current) {
    const inserted = current.insertions.length
      ? current.insertions.map((row) => `${row.count} x ${row.label}`).join(", ")
      : "Sin inserciones";

    target.innerHTML = `
      <div><strong>Activa:</strong> ${current.id}</div>
      <div><strong>Total insertado:</strong> ${current.inserted_amount_formatted}</div>
      <div><strong>Detalle:</strong> ${inserted}</div>
      <div><strong>Mensaje:</strong> ${current.message}</div>
    `;
    return;
  }

  if (last) {
    const inserted = last.insertions.length
      ? last.insertions.map((row) => `${row.count} x ${row.label}`).join(", ")
      : "Sin inserciones";

    target.innerHTML = `
      <div><strong>Ultimo rellenado:</strong> ${last.id}</div>
      <div><strong>Total insertado:</strong> ${last.inserted_amount_formatted}</div>
      <div><strong>Detalle:</strong> ${inserted}</div>
      <div><strong>Finalizado:</strong> ${last.completed_at || "-"}</div>
    `;
    return;
  }

  target.innerHTML = `<div class="muted">No hay rellenado activo.</div>`;
}

function renderButtons(config) {
  const coinButtons = document.getElementById("coinButtons");
  const billButtons = document.getElementById("billButtons");

  if (coinButtons.childElementCount === 0) {
    coinButtons.innerHTML = config.coins
      .map(
        (item) =>
          `<button class="button denom-button" data-denomination="${item.denomination_cents}">${item.label}</button>`
      )
      .join("");
  }

  if (billButtons.childElementCount === 0) {
    billButtons.innerHTML = config.bills
      .map(
        (item) =>
          `<button class="button denom-button button-secondary" data-denomination="${item.denomination_cents}">${item.label}</button>`
      )
      .join("");
  }

  const enabled =
    (state.dashboard.transaction.active || state.dashboard.refill.active) &&
    state.dashboard.heartbeat.status !== "error";

  document.querySelectorAll(".denom-button").forEach((button) => {
    button.disabled = !enabled;
  });
}

function renderWorkMinimums(config) {
  const container = document.getElementById("workMinimums");

  if (!container || container.childElementCount > 0) {
    return;
  }

  const items = [...config.bills].reverse().concat([...config.coins].reverse());
  const defaults = {
    5000: 4,
    2000: 4,
    1000: 10,
    500: 10,
  };

  container.innerHTML = items
    .map((item) => {
      const value = defaults[item.denomination_cents] ?? 0;
      return `
        <label class="minimum-field">
          <span>${item.label}</span>
          <input type="number" min="0" step="1" value="${value}" data-work-minimum="${item.denomination_cents}">
        </label>
      `;
    })
    .join("");
}

function collectWorkMinimums() {
  const minimums = {};

  document.querySelectorAll("[data-work-minimum]").forEach((input) => {
    const value = Number(input.value || 0);
    minimums[input.dataset.workMinimum] = Number.isFinite(value) ? Math.max(0, Math.floor(value)) : 0;
  });

  return minimums;
}

function renderInventory(inventory) {
  const rows = document.getElementById("inventoryRows");
  const totals = document.getElementById("inventoryTotals");
  const stackerRows = document.getElementById("stackerRows");
  const stackerTotal = document.getElementById("stackerTotal");

  rows.innerHTML = inventory.rows
    .map(
      (row) => `
        <tr>
          <td>${row.type === "bill" ? "Billete" : "Moneda"}</td>
          <td>${row.label}</td>
          <td>${row.count}</td>
          <td>${row.total_formatted}</td>
        </tr>
      `
    )
    .join("");

  totals.textContent = `Monedas: ${inventory.totals.coins_formatted} | Billetes: ${inventory.totals.bills_formatted} | Total: ${inventory.totals.overall_formatted}`;

  stackerRows.innerHTML = inventory.stacker.rows
    .map(
      (row) => `
        <tr>
          <td>${row.type === "bill" ? "Billete" : "Moneda"}</td>
          <td>${row.label}</td>
          <td>${row.count}</td>
          <td>${row.total_formatted}</td>
        </tr>
      `
    )
    .join("");

  stackerTotal.textContent = `Total cajon de retirada: ${inventory.stacker.total_formatted}`;
}

function renderApiPresetButtons() {
  const container = document.getElementById("apiPresetButtons");

  container.innerHTML = apiPresets
    .map((preset) => {
      const activeClass = preset.id === state.apiWorkbench.selectedId ? " is-active" : "";
      return `
        <button type="button" class="api-preset-button${activeClass}" data-api-preset="${preset.id}">
          <span class="api-preset-top">
            <strong>${preset.label}</strong>
            <span class="badge badge-method-${preset.method.toLowerCase()}">${preset.method}</span>
          </span>
          <small class="api-preset-path">${preset.path}</small>
        </button>
      `;
    })
    .join("");
}

function renderApiCodeSamples(preset, rawBody) {
  const curlNode = document.getElementById("apiCurlCode");
  const fetchNode = document.getElementById("apiFetchCode");
  const absoluteUrl = buildAbsoluteApiUrl(preset.path);
  const normalizedBody = rawBody.trim() || "{}";
  const curlLines = [
    `curl -X ${preset.method} "${absoluteUrl}"`,
    `  -H "Accept: application/json"`,
  ];

  if (preset.method !== "GET") {
    curlLines.push(`  -H "Content-Type: application/json"`);
    curlLines.push(`  -d '${escapeShellSingleQuotes(normalizedBody)}'`);
  }

  const fetchLines = [
    `const response = await fetch(${JSON.stringify(absoluteUrl)}, {`,
    `  method: "${preset.method}",`,
    `  headers: {`,
    `    "Accept": "application/json",`,
  ];

  if (preset.method !== "GET") {
    fetchLines.push(`    "Content-Type": "application/json",`);
  }

  fetchLines.push(`  },`);

  if (preset.method !== "GET") {
    fetchLines.push(`  body: JSON.stringify(${getFetchBodyExpression(normalizedBody)}),`);
  }

  fetchLines.push(`});`);
  fetchLines.push(`const data = await response.json();`);
  fetchLines.push(`console.log(data);`);

  curlNode.textContent = curlLines.join(" \\\n");
  fetchNode.textContent = fetchLines.join("\n");
}

function renderApiWorkbench() {
  const preset = getSelectedApiPreset();
  const select = document.getElementById("apiEndpointSelect");
  const methodBadge = document.getElementById("apiMethodBadge");
  const pathBadge = document.getElementById("apiPathBadge");
  const title = document.getElementById("apiEndpointTitle");
  const description = document.getElementById("apiEndpointDescription");
  const body = document.getElementById("apiRequestBody");
  const bodyHint = document.getElementById("apiBodyHint");
  const urlPreview = document.getElementById("apiUrlPreview");

  if (select.options.length === 0) {
    select.innerHTML = apiPresets
      .map(
        (item) =>
          `<option value="${item.id}">${item.method} ${item.path} - ${item.label}</option>`
      )
      .join("");
  }

  select.value = preset.id;
  methodBadge.textContent = preset.method;
  methodBadge.className = `badge badge-method-${preset.method.toLowerCase()}`;
  pathBadge.textContent = preset.path;
  title.textContent = preset.title;
  description.textContent = preset.description;
  body.value = state.apiWorkbench.drafts[preset.id] ?? "";
  body.disabled = preset.method === "GET";
  bodyHint.textContent = preset.bodyHint;
  urlPreview.textContent = buildAbsoluteApiUrl(preset.path);

  renderApiPresetButtons();
  renderApiCodeSamples(preset, body.value);
}

function setApiResponseState({ status, tone = "neutral", route, url, body }) {
  const statusNode = document.getElementById("apiResponseStatus");
  const routeNode = document.getElementById("apiResponseRoute");
  const urlNode = document.getElementById("apiResponseUrl");
  const bodyNode = document.getElementById("apiResponseBody");

  statusNode.textContent = status;
  statusNode.className = `api-response-status${tone === "success" ? " is-success" : ""}${tone === "error" ? " is-error" : ""}`;
  routeNode.textContent = route;
  urlNode.textContent = url;
  bodyNode.textContent = body;
}

async function copyText(value, successMessage) {
  try {
    await navigator.clipboard.writeText(value);
    setFeedback(successMessage, "success");
  } catch (error) {
    setFeedback("No se ha podido copiar al portapapeles.", "error");
  }
}

function saveApiDraft() {
  const preset = getSelectedApiPreset();
  const body = document.getElementById("apiRequestBody");

  state.apiWorkbench.drafts[preset.id] = body.value;
}

function selectApiPreset(id) {
  saveApiDraft();
  state.apiWorkbench.selectedId = id;
  renderApiWorkbench();
}

async function sendWorkbenchRequest(event) {
  event.preventDefault();

  const preset = getSelectedApiPreset();
  const sendButton = document.getElementById("apiSend");
  const bodyField = document.getElementById("apiRequestBody");
  const requestOptions = {
    method: preset.method,
  };

  if (preset.method !== "GET") {
    const rawBody = bodyField.value.trim() || "{}";

    try {
      JSON.parse(rawBody);
    } catch (error) {
      setFeedback("El cuerpo JSON no es valido.", "error");
      setApiResponseState({
        status: "Cuerpo invalido",
        tone: "error",
        route: `${preset.method} ${preset.path}`,
        url: buildAbsoluteApiUrl(preset.path),
        body: rawBody,
      });
      return;
    }

    requestOptions.body = rawBody;
    state.apiWorkbench.drafts[preset.id] = rawBody;
  }

  sendButton.disabled = true;
  sendButton.textContent = "Enviando...";

  setApiResponseState({
    status: "Enviando",
    route: `${preset.method} ${preset.path}`,
    url: buildAbsoluteApiUrl(preset.path),
    body: "Esperando respuesta de la API...",
  });

  try {
    const { response, data } = await requestApi(preset.path, requestOptions);
    const ok = response.ok && data.success !== false;

    setApiResponseState({
      status: `${response.status} ${response.statusText}`.trim(),
      tone: ok ? "success" : "error",
      route: `${preset.method} ${preset.path}`,
      url: response.url,
      body: prettyJson(data),
    });

    if (!ok) {
      setFeedback(data.message || `La API ha respondido con estado ${response.status}.`, "error");
      return;
    }

    setFeedback(`Peticion ${preset.method} ${preset.path} completada.`, "success");

    if (preset.method !== "GET") {
      await refreshDashboard(false);
    }
  } catch (error) {
    setApiResponseState({
      status: error.status ? `Error ${error.status}` : "Error de peticion",
      tone: "error",
      route: `${preset.method} ${preset.path}`,
      url: error.url || buildAbsoluteApiUrl(preset.path),
      body: error.payload?.raw || error.message,
    });
    setFeedback(error.message, "error");
  } finally {
    sendButton.disabled = false;
    sendButton.textContent = "Enviar peticion";
  }
}

function initApiWorkbench() {
  const select = document.getElementById("apiEndpointSelect");
  const presetButtons = document.getElementById("apiPresetButtons");
  const body = document.getElementById("apiRequestBody");
  const form = document.getElementById("apiWorkbenchForm");
  const curlButton = document.getElementById("apiCopyCurl");
  const fetchButton = document.getElementById("apiCopyFetch");

  renderApiWorkbench();

  setApiResponseState({
    status: "Sin ejecutar",
    route: "GET /api/heartbeat",
    url: "Todavia no se ha enviado ninguna peticion desde este panel.",
    body: "Ejecuta una peticion para ver aqui la respuesta JSON.",
  });

  select.addEventListener("change", (event) => {
    selectApiPreset(event.target.value);
  });

  presetButtons.addEventListener("click", (event) => {
    const button = event.target.closest("[data-api-preset]");

    if (!button) {
      return;
    }

    selectApiPreset(button.dataset.apiPreset);
  });

  body.addEventListener("input", (event) => {
    const preset = getSelectedApiPreset();
    state.apiWorkbench.drafts[preset.id] = event.target.value;
    renderApiCodeSamples(preset, event.target.value);
  });

  form.addEventListener("submit", sendWorkbenchRequest);

  curlButton.addEventListener("click", () => {
    copyText(document.getElementById("apiCurlCode").textContent, "Ejemplo cURL copiado.");
  });

  fetchButton.addEventListener("click", () => {
    copyText(document.getElementById("apiFetchCode").textContent, "Ejemplo fetch copiado.");
  });
}

function initInstanceControls() {
  // Instancias: cambiar instancia recarga la misma app con otro state.json independiente.
  const form = document.getElementById("instanceForm");
  const input = document.getElementById("instanceId");
  const copyButton = document.getElementById("copyInstanceUrl");

  if (!form || !input || !copyButton) {
    return;
  }

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    window.location.href = buildInstanceUrl(input.value);
  });

  copyButton.addEventListener("click", () => {
    copyText(buildInstanceUrl(input.value), "URL de instancia copiada.");
  });
}

async function refreshDashboard(showErrors = false) {
  try {
    const data = await api("/api/dashboard");
    state.dashboard = data;
    renderIssueOptions(data.config.issues);
    renderHeartbeat(data.heartbeat);
    renderTransaction(data.transaction);
    renderRefill(data.refill);
    renderButtons(data.config);
    renderWorkMinimums(data.config);
    renderInventory(data.inventory);
  } catch (error) {
    if (showErrors) {
      setFeedback(error.message, "error");
    }
  }
}

async function postAndRefresh(path, body, successMessage) {
  try {
    const data = await api(path, {
      method: "POST",
      body: JSON.stringify(body || {}),
    });

    setFeedback(successMessage || data.message || "Operacion completada", "success");
    await refreshDashboard();
  } catch (error) {
    setFeedback(error.message, "error");
  }
}

document.getElementById("transactionForm").addEventListener("submit", async (event) => {
  event.preventDefault();
  const amount = Number(document.getElementById("amount").value || 0);
  const transactionId = document.getElementById("transactionId").value.trim();

  if (!amount) {
    setFeedback("Indica un importe en centimos para iniciar el cobro.", "error");
    return;
  }

  const payload = transactionId ? { transaction_id: transactionId, amount } : { amount };
  await postAndRefresh("/api/transaction", payload, `Cobro ${money(amount)} iniciado`);
});

document.getElementById("issueForm").addEventListener("submit", async (event) => {
  event.preventDefault();
  const issueCode = document.getElementById("issueCode").value;
  await postAndRefresh("/api/admin/issue", { issue_code: issueCode }, "Incidencia actualizada");
});

document.getElementById("startRefill").addEventListener("click", async () => {
  await postAndRefresh("/api/refill/start", {}, "Rellenado abierto");
});

document.getElementById("finalizeRefill").addEventListener("click", async () => {
  await postAndRefresh("/api/refill/finalize", {}, "Rellenado finalizado");
});

document.getElementById("emptyBills").addEventListener("click", async () => {
  await postAndRefresh("/api/empty/bills", {}, "Billetes enviados al cajon de retirada");
});

document.getElementById("emptyCoins").addEventListener("click", async () => {
  await postAndRefresh("/api/empty/coins", {}, "Monedas enviadas al cajon de retirada");
});

document.getElementById("emptyWork").addEventListener("click", async () => {
  await postAndRefresh(
    "/api/empty/work",
    { minimums: collectWorkMinimums() },
    "Vaciado de trabajo realizado"
  );
});

document.getElementById("emptyFull").addEventListener("click", async () => {
  await postAndRefresh("/api/empty/full", {}, "Inventario vaciado");
});

document.addEventListener("click", async (event) => {
  const button = event.target.closest(".denom-button");

  if (!button) {
    return;
  }

  const denomination = Number(button.dataset.denomination);
  await postAndRefresh("/api/sim/insert", { denomination }, `Insertado ${money(denomination)}`);
});

initInstanceControls();
initApiWorkbench();
refreshDashboard(true);
setInterval(() => refreshDashboard(false), 1500);
