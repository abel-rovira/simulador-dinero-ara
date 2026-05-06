# Simulador ARA de efectivo

Borrador funcional en PHP para simular una maquina de efectivo conectable por REST API desde ARA.

## Que incluye

- Heartbeat con estados `ok`, `machine_in_use`, `not_available`, `coin_hopper_broken`, `coin_acceptor_jammed` y `bill_acceptor_broken`
- Cobro (`transaction`) con importe en centimos, insercion simulada y devolucion de cambio
- Payload `denominations` y `ara_status_update` para que ARA pueda actualizar la REST API con monedas, billetes, cambio y tiempos
- Rellenado manual de monedas y billetes
- Inventario con todas las denominaciones soportadas
- Vaciado completo
- Vaciado solo de billetes al stacker
- Vaciado solo de monedas al stacker
- Vaciado de trabajo conservando minimos por denominacion
- Interfaz web para probar el simulador pulsando botones

## Denominaciones soportadas

- Monedas: `1c`, `2c`, `5c`, `10c`, `20c`, `50c`, `1 EUR`, `2 EUR`
- Billetes reciclables: `5 EUR`, `10 EUR`, `20 EUR`, `50 EUR`

## Persistencia

El estado se guarda en `storage/state.json`.

Para este primer borrador no hace falta MariaDB. Si quieres, en el siguiente paso lo pasamos a MariaDB manteniendo la misma API.

## Requisitos

- PHP 8.0 o superior
- Apache con `mod_rewrite` si quieres rutas limpias como `/api/heartbeat`

## Endpoints REST

### GET `/api/heartbeat`

Devuelve el estado operativo de la maquina.

### GET `/api/dashboard`

Devuelve heartbeat, operacion activa, inventario y configuracion del simulador en una sola llamada.

### POST `/api/transaction`

Inicia un cobro y deja la maquina esperando pago.

```json
{
  "transaction_id": "TX-ARA-537",
  "amount": 537
}
```

`transaction_id` es opcional. Si se informa, el simulador lo conserva para que coincida con la transaccion creada por ARA. `537` significa `5,37 EUR`.

### GET `/api/transaction`

Consulta el cobro activo y el ultimo completado. En este borrador la integracion es asincrona: se inicia el cobro y luego se consulta hasta ver `status = success`.

Cada cobro devuelve tambien:

- `denominations`: resumen de efectivo insertado, cambio devuelto, eventos y tiempos.
- `ara_status_update`: JSON listo para que ARA lo envie a su endpoint de cambio de estado junto con sus credenciales habituales.

Ejemplo final al pagar `5,37 EUR` insertando `1c`, `1 EUR` y `5 EUR`:

```json
{
  "transaction_id": "TX-ARA-537",
  "state": "PAID",
  "target_amount": 537,
  "amount_paid": 601,
  "denominations": {
    "target_amount": 537,
    "amount_paid": 601,
    "amount_inserted": 601,
    "inserted": {
      "1": 1,
      "100": 1,
      "500": 1
    },
    "returned": {
      "2": 2,
      "10": 1,
      "50": 1
    },
    "change_returned_amount": 64,
    "events": [
      {
        "type": "inserted",
        "denomination": 1,
        "quantity": 1,
        "amount": 1,
        "total_inserted": 1
      },
      {
        "type": "completed",
        "denomination": null,
        "quantity": 0,
        "amount": 0,
        "total_inserted": 601,
        "total_returned": 64
      }
    ]
  }
}
```

### POST `/api/sim/insert`

Simula insercion de una denominacion en la operacion activa.

```json
{
  "denomination": 500
}
```

### POST `/api/refill/start`

Abre el modo rellenado.

### POST `/api/refill/finalize`

Cierra el rellenado y deja el efectivo en inventario.

### GET `/api/refill`

Consulta el rellenado activo y el ultimo completado.

### GET `/api/inventory`

Devuelve el inventario completo y el stacker.

### POST `/api/empty/full`

Vacia inventario y stacker completamente.

Respuesta:

```json
{
  "message": "Inventario y stacker vaciados correctamente.",
  "removed": [],
  "removed_from_stacker": [],
  "inventory": {}
}
```

### POST `/api/empty/bills`

Deja las monedas y mueve los billetes al stacker.

### POST `/api/empty/coins`

Deja los billetes y mueve todas las monedas al stacker.

Respuesta:

```json
{
  "message": "Las monedas se han vaciado al stacker.",
  "moved_to_stacker": [
    { "denomination": 100, "denomination_cents": 100, "count": 5 }
  ],
  "inventory": {}
}
```

### POST `/api/empty/work`

Realiza un vaciado de trabajo. Recibe los minimos por denominacion que se quieren conservar en inventario y mueve al stacker todo lo que supere esos minimos.

```json
{
  "minimums": {
    "5000": 4,
    "2000": 4,
    "1000": 10,
    "500": 10,
    "200": 0,
    "100": 0,
    "50": 0,
    "20": 0,
    "10": 0,
    "5": 0,
    "2": 0,
    "1": 0
  }
}
```

Respuesta:

```json
{
  "message": "Vaciado de trabajo realizado correctamente.",
  "moved_to_stacker": [
    { "denomination": 5000, "denomination_cents": 5000, "count": 6 }
  ],
  "minimums": {
    "5000": 4
  },
  "inventory": {}
}
```

### POST `/api/admin/issue`

Aplica o limpia incidencias.

```json
{
  "issue_code": "coin_hopper_broken"
}
```

Para limpiar la incidencia:

```json
{
  "issue_code": "ok"
}
```

### POST `/api/reset`

Reinicia logicamente el simulador: cancela operaciones activas, limpia la incidencia simulada, vuelve a `machine_mode = idle` y conserva inventario y stacker.

## Estructura

La carpeta sigue ahora el mismo patron general del proyecto:

- `index.php` como front controller del modulo
- `app/` para bootstrap y logica PHP
- `Views/` para la interfaz HTML
- `assets/` para JS y CSS
- `storage/` para el estado persistido

## Puesta en marcha

Con Apache apuntando a la carpeta `simulador/` ya deberia funcionar.

Si quieres usar el servidor embebido de PHP:

```bash
php -S 127.0.0.1:8080 -t . index.php
```

Luego abre:

- `http://127.0.0.1:8080/`

## Flujo recomendado de prueba

1. Llamar a `/api/heartbeat`
2. Iniciar un cobro en `/api/transaction`, idealmente con el `transaction_id` real de ARA
3. Insertar monedas y billetes desde la web o con `/api/sim/insert`
4. Consultar `/api/transaction` o `/api/dashboard` para leer `ara_status_update`
5. Consultar `/api/inventory`
