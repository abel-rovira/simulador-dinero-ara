# AGENTS.md

Guia para agentes que trabajen en este repositorio.

## Proyecto

`simulador-ara` es un simulador web en PHP para una maquina de control de efectivo. Incluye una interfaz de pruebas y una API REST JSON para consultar estado, iniciar cobros, insertar efectivo simulado, rellenar inventario y ejecutar vaciados.

La marca visible del proyecto es:

```text
Simulador ARA
```

## Archivos principales

- `index.php`: entrada principal, router de API y carga del dashboard.
- `Views/dashboard.php`: interfaz web del simulador y laboratorio API.
- `assets/styles.css`: estilos, paleta visual y layout.
- `assets/app.js`: comportamiento del dashboard, llamadas REST y renderizado de estado.
- `assets/ara-logo.svg`: logo actual de Simulador ARA.
- `app/bootstrap.php`: inicializacion de servicios y helpers.
- `app/Services/MachineService.php`: logica de maquina, cobros, rellenado, inventario y vaciados.
- `app/Services/MachineRepository.php`: lectura y persistencia de estado.
- `app/Support/helpers.php`: helpers compartidos.
- `storage/state.json`: estado local por defecto.
- `storage/instances/*/state.json`: estados locales por instancia.

## Reglas de trabajo

- Mantener el codigo y los textos visibles en espanol.
- No volver a usar marcas antiguas como ImaSim, Imaginaits o ImaCash salvo que el usuario lo pida expresamente.
- Mantener la marca visible como `Simulador ARA`.
- No subir secretos, claves, tokens ni credenciales.
- No subir carpetas locales de IDE, caches ni estados generados.
- No romper los endpoints existentes salvo que el usuario pida cambiar la API.
- Si se renombran campos de respuesta, actualizar tambien `README.md` y el laboratorio API.
- Mantener la interfaz funcional como primera pantalla, sin convertirla en landing page.
- Evitar dependencias nuevas si PHP nativo resuelve el cambio de forma clara.

## API principal

Rutas actuales:

```text
GET  /api/dashboard
GET  /api/heartbeat
GET  /api/inventory
GET  /api/transaction
POST /api/transaction
POST /api/transaction/cancel
GET  /api/refill
POST /api/refill/start
POST /api/refill/finalize
POST /api/sim/insert
POST /api/empty/full
POST /api/empty/bills
POST /api/empty/coins
POST /api/empty/work
POST /api/dispense
POST /api/admin/issue
POST /api/reset
```

## Estado e instancias

El simulador guarda estado local en JSON. La interfaz permite usar `?instance=...` para separar estados por caja, terminal o entorno.

No modificar ni borrar estados reales de `storage/` salvo que el usuario lo pida.

## Comandos utiles

Si PHP esta disponible en la maquina:

```powershell
php -S 127.0.0.1:8080 -t .
php -l .\index.php
php -l .\app\Services\MachineService.php
```

Probar API:

```powershell
curl.exe "http://127.0.0.1:8080/api/heartbeat"
curl.exe "http://127.0.0.1:8080/api/dashboard"
```

## Validacion antes de entregar

Despues de cambios de codigo:

- Buscar referencias antiguas de marca: `ImaSim`, `imaginaits`, `ImaCash`, `imacash`.
- Validar sintaxis PHP si `php` esta disponible.
- Revisar que `assets/ara-logo.svg` sigue referenciado desde `Views/dashboard.php`.
- Comprobar que la interfaz sigue cargando y que el laboratorio API conserva ejemplos validos.
- No crear CSV/JSON/TXT extra salvo que el usuario lo pida.

## Git

Antes de preparar cambios:

```powershell
git status --short --ignored
```

Solo deben quedar trackeados codigo fuente, documentacion, configuracion necesaria y assets del proyecto. No incluir:

- `.vs/`
- caches locales
- logs
- estados generados en `storage/`
- claves o tokens
- builds o paquetes generados
