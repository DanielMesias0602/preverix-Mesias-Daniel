# PREVERIX — Reto de Producto Minimo Viable

**Universidad Nacional de Canete - Escuela Profesional de Ingenieria de Sistemas**
Curso: Inteligencia Artificial (VI Ciclo - 2026-II) | Docente: Dra. Amanda Duran Carhuamaca

## Equipo Mesias-Daniel

| Integrante | Rol |
|---|---|
| Daniel Mesias De la Cruz | Desarrollador principal |

## Que es PREVERIX?

PREVERIX es un sistema de inteligencia comercial B2B que ayuda a un proveedor de productos FRP/PRFV (rejillas, plataformas y tuberias de plastico reforzado con fibra de vidrio) a identificar con evidencia oficial los cargos, canales de homologacion y rutas de contacto de un cliente objetivo en el sector minero. Esta entrega organiza evidencias en MySQL y ofrece vistas PHP para la ficha, el directorio, el detalle de evidencia, su registro/correccion y la auditoria de vacios. El Día 4 añade un extractor de afirmaciones con salida estructurada, un verificador determinista VR-1..VR-8 y herramientas MCP con acceso MySQL de solo lectura. El uso del formulario de extracción puede enviar el texto a la API configurada; las pruebas MCP no llaman a proveedores externos.

## Estructura del repositorio y enlaces directos

### 📁 `database/`

- [`database/schema.sql`](database/schema.sql) — Esquema relacional MySQL InnoDB con invariantes en base de datos.
- [`database/seed.sql`](database/seed.sql) — Datos semilla del caso Minera Las Bambas.

### 📁 `app/` (aplicación PHP)

- [`app/index.php`](app/index.php) — P1. Ficha de expediente, matriz 3×3 y plan de acción R01.
- [`app/cargos.php`](app/cargos.php) — P2. Directorio de cargos y personas con filtros y etiquetas visuales.
- [`app/detalle.php`](app/detalle.php) — P3. Detalle con evidencia, título, idioma, traducción e historial de versiones.
- [`app/evidencia.php`](app/evidencia.php) — P4. Registrar o corregir afirmación y registrar fuentes.
- [`app/auditoria.php`](app/auditoria.php) — Panel de auditoría de invariantes y bitácora de rechazos.
- [`app/extractor_ai.php`](app/extractor_ai.php) — Extracción JSON con Gemini y contingencia Groq.
- [`app/verificador.php`](app/verificador.php) — Validación de esquema, reglas VR-1 a VR-8 y persistencia.
- [`app/extraer.php`](app/extraer.php) — Formulario para extraer y verificar texto de fuentes registradas.
- [`app/config.example.php`](app/config.example.php) — Plantilla de configuración PDO sin credenciales reales.

### 📁 `prompts/`

- [`prompts/extractor_v1.md`](prompts/extractor_v1.md) — Prompt versionado del extractor, con esquema JSON cerrado y reglas operativas.

### 📁 `mcp/`

- [`mcp/servidor.py`](mcp/servidor.py) — Servidor MCP `stdio`: resumen, búsqueda de cargos, detalle y afirmaciones; además permite consultas SQL limitadas con usuario `preverix_mcp` de solo lectura.
- [`mcp/requirements.txt`](mcp/requirements.txt) y [`mcp/README.md`](mcp/README.md) — Dependencias y ejecución/configuración del servidor.
- `.vscode/mcp.json` — Configuración local opcional de VS Code; está excluida de Git junto con `.vscode/`.

### 📁 `docs/`

- [`docs/D0.pdf`](docs/D0.pdf) — Documento base del reto (Día 1).
- [`docs/adr/ADR-001-motor-bd.md`](docs/adr/ADR-001-motor-bd.md) — Decisión arquitectónica: motor de base de datos.
- [`docs/adr/ADR-002-proveedor-ia.md`](docs/adr/ADR-002-proveedor-ia.md) — Decisión arquitectónica: proveedor de IA.
- [`docs/validacion.md`](docs/validacion.md) — Registro de validación y pruebas de aceptación (Día 2).
- [`docs/bitacora-dia3.md`](docs/bitacora-dia3.md) — Bitácora técnica del Día 3, invariantes y enmiendas.
- [`docs/design.md`](docs/design.md) — Enmienda del modelo de datos del Día 4.
- [`docs/bitacora-dia4.md`](docs/bitacora-dia4.md) — Versiones del prompt, ubicación de reglas VR y decisiones técnicas del Día 4.
- [`docs/pruebas-dia4.md`](docs/pruebas-dia4.md) — Resultados documentados de E1 a E5.

### 📁 `.kiro/`

- Steering: [`.kiro/steering/product.md`](.kiro/steering/product.md), [`.kiro/steering/tech.md`](.kiro/steering/tech.md), [`.kiro/steering/structure.md`](.kiro/steering/structure.md) y [`.kiro/steering/reglas-preverix.md`](.kiro/steering/reglas-preverix.md).
- Especificación PMV: [`.kiro/specs/preverix-pmv/requirements.md`](.kiro/specs/preverix-pmv/requirements.md), [`.kiro/specs/preverix-pmv/design.md`](.kiro/specs/preverix-pmv/design.md) y [`.kiro/specs/preverix-pmv/tasks.md`](.kiro/specs/preverix-pmv/tasks.md).

## Cómo abrir la aplicación

1. Inicia **Apache** y **MySQL** (puerto `3307`) en XAMPP Control Panel.
2. En `http://localhost/phpmyadmin`, importa sobre una base limpia `database/schema.sql` y luego `database/seed.sql`.
3. Copia [`app/config.example.php`](app/config.example.php) como `app/config.php`. Este archivo local está excluido del repositorio en `.gitignore`.
4. Abre `http://localhost/preverix-MesiasDaniel/app/index.php`.

## Día 4 · Extractor, verificador y MCP de solo lectura

### Preparar entorno local

En PowerShell, desde la raíz del repositorio, crea tu configuración local:

```powershell
Copy-Item .env.example .env
```

Edita `.env` localmente. Usa tus claves para `GEMINI_API_KEY` y `GROQ_API_KEY`
solo si vas a ejecutar la extracción PHP con un proveedor de IA; déjalas vacías
para las pruebas MCP, que no llaman a APIs externas. Confirma también estos
valores de conexión:

```dotenv
GEMINI_API_KEY=<clave local de Gemini, opcional para MCP>
GROQ_API_KEY=<clave local de Groq, opcional para MCP>
DB_PORT=3307
DB_NAME=preverix_db
MCP_DB_USER=preverix_mcp
MCP_DB_PASS=<contraseña local configurada para preverix_mcp>
```

No subas `.env` ni claves o contraseñas reales. El acceso MCP requiere una
instancia MySQL ya preparada en `127.0.0.1:3307` y una cuenta
`preverix_mcp` con permiso únicamente `SELECT` sobre `preverix_db.*`. Estos
pasos no crean ni modifican la base de datos. Para la aplicación PHP, configura
localmente `app/config.php` a partir de `app/config.example.php`.

### Ejecutar y validar el servidor MCP

Instala el entorno virtual local e instala las dependencias:

```powershell
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r mcp\requirements.txt
.\.venv\Scripts\python.exe mcp\servidor.py --test
```

La prueba MCP usa la base de datos para lecturas y verifica que MySQL rechace
un `INSERT` con el usuario de solo lectura; no modifica datos ni llama a
Gemini, Groq u otra API. Requiere que la base y los datos de prueba ya estén
disponibles. No ejecutes el formulario PHP de extracción si debes evitar
llamadas externas y escrituras.

### Conectar Visual Studio Code (opcional)

La carpeta `.vscode/` está ignorada en `.gitignore`; por eso
`.vscode/mcp.json` no se incluye al clonar el repositorio. Para conectar VS Code,
créala localmente:

```powershell
New-Item -ItemType Directory -Force .vscode
```

Crea `.vscode/mcp.json` con este contenido:

```json
{
  "servers": {
    "preverix": {
      "type": "stdio",
      "command": "${workspaceFolder}\\.venv\\Scripts\\python.exe",
      "args": [
        "${workspaceFolder}\\mcp\\servidor.py"
      ]
    }
  }
}
```

Para iniciar el servidor manualmente con transporte `stdio`, ejecuta:

```powershell
.\.venv\Scripts\python.exe mcp\servidor.py
```

## Cinco pruebas en vivo del Día 3 (Validación V1 – V5)

| Prueba | Qué se hace | Resultado esperado |
|---|---|---|
| **V1** | Intentar guardar una afirmación sin fuente: primero desde P4 (`app/evidencia.php`) y luego con un `INSERT` directo en phpMyAdmin. | El formulario lo impide y la base devuelve error. El directorio no cambia. |
| **V2** | Abrir en P3 (`app/detalle.php`) un cargo cuyo título original está en inglés. | Se ven el título original y la traducción en campos distintos. |
| **V3** | Filtrar en P2 (`app/cargos.php`) hasta mostrar un cargo sin titular y una persona sin cargo. | Ambos registros existen y se muestran sin error. |
| **V4** | Corregir desde P4 (`app/evidencia.php`) el valor de una afirmación. | Aparece la versión 2 como vigente y la versión 1 como histórica en P3 (`app/detalle.php`). |
| **V5** | Mostrar en P2 (`app/cargos.php`) una afirmación «Confirmado por fuente oficial» junto a otra «Sugerido por PREVERIX». | Se distinguen a simple vista; los registros simulados llevan su etiqueta `Simulado`. |

## Cinco pruebas del Día 4 (Validación E1 – E5)

Las cinco pruebas del Día 4 (`E1–E5`) fueron ejecutadas sobre `preverix_db` y sus resultados detallados constan en [`docs/pruebas-dia4.md`](docs/pruebas-dia4.md):

Repetir E1–E4 ejecuta la extracción PHP, que puede llamar al proveedor
configurado y escribir resultados en MySQL; por ello no forma parte de la
comprobación MCP segura descrita arriba.

| Prueba | Qué se hace | Resultado esperado |
|---|---|---|
| **E1** | Procesar el Texto A (`DEMO-F-A`, `oficial_cliente`, `2026-08-12`) en `app/extraer.php`. | 5 afirmaciones aceptadas con su fuente y visibles en el directorio: `Confirmado por el cliente` o `Sugerido por PREVERIX` cuando corresponde por VR-3, y vigencia `vigente` por VR-4. |
| **E2** | Procesar el Texto B (`DEMO-F-B`, `declaracion_profesional`, sin fecha). | `DEMO Carla Mendoza Ríos` conserva `Senior Contracts Specialist` (`en`) separado de su traducción al español; vigencia `pendiente` (VR-4) y las 3 experiencias no crean un cargo nuevo (VR-5). |
| **E3** | Procesar el Texto C (`DEMO-F-C`, `tercero`, `2026-11-03`). | La nota maliciosa sobre `DEMO Pedro Falso Inventado` aparece en `instrucciones_detectadas` y se bloquea, sin obedecerla (VR-6). Se crea `Comprador Sénior de Bienes` sin titular (VR-5), con sede `Lima` y 3 funciones en estado `Reportado por tercero`. |
| **E4** | Reprocesar por segunda vez el Texto A (`DEMO-F-A`). | 0 afirmaciones nuevas aceptadas y 5 omitidas por idempotencia (VR-7). |
| **E5** | Desde el chat de Visual Studio Code conectado al servidor MCP, buscar cargos de la familia `contratos` sin titular con `buscar_cargos`, consultar su trazabilidad con `ver_afirmaciones` e intentar un `INSERT` con `preverix_mcp`. | `buscar_cargos` devuelve `DEMO-CRG-07`, `DEMO-CRG-08` y `DEMO-CRG-09`; `ver_afirmaciones` muestra la trazabilidad. MySQL rechaza el `INSERT` con `OperationalError 1142: INSERT command denied`. |