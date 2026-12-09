# PREVERIX — Reto de Producto Minimo Viable

**Universidad Nacional de Canete - Escuela Profesional de Ingenieria de Sistemas**
Curso: Inteligencia Artificial (VI Ciclo - 2026-II) | Docente: Dra. Amanda Duran Carhuamaca

> **Despliegue público (v1.0):** https://preverix-mesias.infinityfreeapp.com  
> *Nota:* El servidor MCP local (`mcp/servidor.py`) y el flujo opcional de `n8n` operan en entorno local debido al bloqueo anti-bots de InfinityFree sobre peticiones entrantes sin navegador (ver [`docs/despliegue.md`](docs/despliegue.md)).

## Equipo Mesias-Daniel

| Integrante | Rol |
|---|---|
| Daniel Mesias De la Cruz | Desarrollador principal |

## Que es PREVERIX?

PREVERIX es un sistema de inteligencia comercial B2B que ayuda a un proveedor de productos FRP/PRFV (rejillas, plataformas y tuberias de plastico reforzado con fibra de vidrio) a identificar con evidencia oficial los cargos, canales de homologacion y rutas de contacto de un cliente objetivo en el sector minero.

El PMV v1.0 se organiza en **seis componentes**:
1. **Ficha de expediente** (`app/index.php`): registra cliente, país, oferta, objetivo, ruta activa (`R00`/`R01`) y acciones.
2. **Base de evidencias** (`app/evidencia.php`, `app/db.php`): fuentes, afirmaciones con historial versionado y bitácora de rechazos.
3. **Directorio y mapa** (`app/cargos.php`, `app/detalle.php`, `app/mapa.php`): filtros preparados de cargos/personas, detalle bilingüe y matriz 3×3.
4. **Extractor con IA** (`app/extraer.php`, `app/extractor_ai.php`, `app/verificador.php`): extracción estructurada con Groq/Gemini validada por reglas deterministas `VR-1` a `VR-8`.
5. **Auditor** (`app/auditor.php`, `app/auditoria.php`): evaluación determinista de vacíos e invariantes `INV-1` a `INV-8` sin IA.
6. **Agente estratega** (`mcp/servidor.py`, `app/plan_r01.php`, `app/reporte_r01.php`): servidor MCP de solo lectura (`SELECT`), validador de Plan R01 y reporte PDF.

## Estructura del repositorio y enlaces directos

### 📁 `database/`

- [`database/schema.sql`](database/schema.sql) — Esquema relacional MySQL InnoDB con invariantes en base de datos.
- [`database/day5-migration.sql`](database/day5-migration.sql) — Migración idempotente para agregar las tablas del Día 5 a una base existente.
- [`database/seed.sql`](database/seed.sql) — Datos semilla del caso Minera Las Bambas.
- [`database/usuario_app.sql`](database/usuario_app.sql) — Script de creación de usuario dedicado (`preverix_app` y `preverix_mcp`) con permisos mínimos para despliegue.

### 📁 `app/` (aplicación PHP)

- [`app/index.php`](app/index.php) — P1. Ficha de expediente, matriz 3×3 y plan de acción R01.
- [`app/cargos.php`](app/cargos.php) — P2. Directorio de cargos y personas con filtros y etiquetas visuales.
- [`app/detalle.php`](app/detalle.php) — P3. Detalle con evidencia, título, idioma, traducción e historial de versiones.
- [`app/evidencia.php`](app/evidencia.php) — P4. Registrar o corregir afirmación y registrar fuentes.
- [`app/auditoria.php`](app/auditoria.php) — Panel de auditoría de invariantes y bitácora de rechazos.
- [`app/auditor.php`](app/auditor.php) — Auditor determinista de vacíos y tabla de informes recibidos desde n8n.
- [`app/mapa.php`](app/mapa.php) — Mapa 3×3 por familia y nivel, con selección de cargos y simulación en memoria.
- [`app/plan_r01.php`](app/plan_r01.php) — Importación, validación y aceptación de JSON de plan generado por el agente en VS Code.
- [`app/reporte_r01.php`](app/reporte_r01.php) — Reporte R01 imprimible y exportable a PDF.
- [`app/api/auditoria.php`](app/api/auditoria.php) — Endpoint GET que responde el resultado de la auditoría en JSON.
- [`app/api/informe.php`](app/api/informe.php) — Endpoint POST para informes JSON o form-data de n8n.
- [`app/extractor_ai.php`](app/extractor_ai.php) — Extracción JSON con Gemini y contingencia Groq.
- [`app/verificador.php`](app/verificador.php) — Validación de esquema, reglas VR-1 a VR-8 y persistencia.
- [`app/extraer.php`](app/extraer.php) — Formulario para extraer y verificar texto de fuentes registradas.
- [`app/config.example.php`](app/config.example.php) — Plantilla de configuración PDO sin credenciales reales.

### 📁 `prompts/`

- [`prompts/extractor_v1.md`](prompts/extractor_v1.md) — Prompt versionado del extractor, con esquema JSON cerrado y reglas operativas.
- [`prompts/estratega_v1.md`](prompts/estratega_v1.md) — Contrato de salida para el agente de Visual Studio Code que prepara el plan R01 de Ruta B.

### 📁 `mcp/`

- [`mcp/servidor.py`](mcp/servidor.py) — Servidor MCP `stdio`: resumen, búsqueda de cargos, detalle y afirmaciones; además permite consultas SQL limitadas con usuario `preverix_mcp` de solo lectura.
- [`mcp/requirements.txt`](mcp/requirements.txt) y [`mcp/README.md`](mcp/README.md) — Dependencias y ejecución/configuración del servidor.
- `.vscode/mcp.json` — Configuración local opcional de VS Code; está excluida de Git junto con `.vscode/`.

## Entregables y Documentación

### 📁 `docs/`

La carpeta `docs/` reúne los entregables y el historial de decisiones y
validaciones del proyecto:

- [Documento base D0 (PDF)](docs/D0.pdf) — Documento base del reto (Día 1).
- [Validación](docs/validacion.md) — Registro de validación y pruebas de aceptación (Día 2).
- [Bitácora Día 3](docs/bitacora-dia3.md) — Invariantes y enmiendas técnicas.
- [Diseño y enmiendas](docs/design.md) — Cambios del modelo de datos de los Días 4 y 5.
- [Bitácora Día 4](docs/bitacora-dia4.md) — Versiones del prompt, reglas VR y decisiones técnicas.
- [Pruebas Día 4](docs/pruebas-dia4.md) — Resultados documentados de E1 a E5.
- [Bitácora Día 5](docs/bitacora-dia5.md) — Decisiones e integración del Día 5.
- [Pruebas Día 5](docs/pruebas-dia5.md) — Resultados de integración y pruebas del Día 5.
- [Reporte R01 (PDF)](docs/reporte-r01.pdf) — Reporte final del plan R01.
- [ADR-001: Motor de base de datos](docs/adr/ADR-001-motor-bd.md).
- [ADR-002: Proveedor de IA](docs/adr/ADR-002-proveedor-ia.md).
- [Seguridad (S1–S6)](docs/seguridad.md) — Revisión OWASP e inyección de instrucciones (Día 6).
- [Gobernanza y datos](docs/gobernanza.md) — Finalidad, datos personales (Ley N.° 29733), uso responsable de IA (Ley N.° 31814), matriz de riesgos y límites (Día 6).
- [Despliegue público](docs/despliegue.md) — Registro del despliegue en InfinityFree y alcance de MCP/n8n (Día 6).
- [Acta de aceptación v1.0](docs/acta-aceptacion.md) — Cierre de componentes, `INV-1`–`INV-8`, `RQ-01`–`RQ-08` y reflexión individual (Día 6).
- [Bitácora Día 6](docs/bitacora-dia6.md) — Prompts, régimen de uso de IA, enmiendas y decisiones del Día 6.

### 📁 `.kiro/`

- Steering: [`.kiro/steering/product.md`](.kiro/steering/product.md), [`.kiro/steering/tech.md`](.kiro/steering/tech.md), [`.kiro/steering/structure.md`](.kiro/steering/structure.md) y [`.kiro/steering/reglas-preverix.md`](.kiro/steering/reglas-preverix.md).
- Especificación PMV: [`.kiro/specs/preverix-pmv/requirements.md`](.kiro/specs/preverix-pmv/requirements.md), [`.kiro/specs/preverix-pmv/design.md`](.kiro/specs/preverix-pmv/design.md) y [`.kiro/specs/preverix-pmv/tasks.md`](.kiro/specs/preverix-pmv/tasks.md).

## Cómo abrir la aplicación

1. Inicia **Apache** y **MySQL** (puerto `3307`) en XAMPP Control Panel.
2. En `http://localhost/phpmyadmin`, importa sobre una base limpia `database/schema.sql` y luego `database/seed.sql`.
   Si `preverix_db` ya existe, aplica `database/day5-migration.sql` en lugar de volver a importar el esquema completo.
3. Copia [`app/config.example.php`](app/config.example.php) como `app/config.php`. Este archivo local está excluido del repositorio en `.gitignore`.
4. Abre `http://localhost/preverix-MesiasDaniel/app/index.php`.

### Borradores locales de formularios

Los campos de los formularios se guardan automáticamente en el almacenamiento
local del navegador para restaurarlos al volver a la pantalla. Los borradores
permanecen en ese navegador y no se guardan en el servidor. En formularios POST,
**Limpiar borrador** elimina solo el borrador de ese formulario y lo reinicia;
los filtros GET se conservan hasta que se borren los datos del sitio en el
navegador. No uses equipos compartidos para conservar texto confidencial. Los
campos ocultos, contraseñas y archivos no se almacenan.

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
| **E4** | Reprocesar por segunda vez el Texto A (`DEMO-F-A`). | 0 afirmaciones nuevas aceptadas y 5 omitidas por VR-7, con comparación normalizada y hash del texto por fuente. |
| **E5** | Desde el chat de Visual Studio Code conectado al servidor MCP, buscar cargos de la familia `contratos` sin titular con `buscar_cargos`, consultar su trazabilidad con `ver_afirmaciones` e intentar un `INSERT` con `preverix_mcp`. | `buscar_cargos` devuelve `DEMO-CRG-07`, `DEMO-CRG-08` y `DEMO-CRG-09`; `ver_afirmaciones` muestra la trazabilidad. MySQL rechaza el `INSERT` con `OperationalError 1142: INSERT command denied`. |

## Día 5 · Auditoría, mapa y plan R01

El auditor recorre las nueve celdas sin IA. Para el trabajo Ruta B, genera el plan en el agente de Visual Studio Code, pega el JSON en `app/plan_r01.php`, revisa la vista previa y pulsa **Aceptar plan**. Solo esa confirmación guarda las acciones como `pendiente`; no se contacta ni se envía nada al cliente.

El script `database/day5-migration.sql` se puede importar en una base existente. En una instalación nueva, las tablas también forman parte de `database/schema.sql`. Las rutas de auditoría, mapa, plan y reporte aparecen en la barra principal. Los criterios y resultados de las pruebas están en [`docs/design.md`](docs/design.md), [`docs/bitacora-dia5.md`](docs/bitacora-dia5.md) y [`docs/pruebas-dia5.md`](docs/pruebas-dia5.md).

### Cinco pruebas del Día 5 (Validación A1 – A5)

| Prueba | Qué se hace | Resultado obtenido y veredicto |
|---|---|---|
| **A1** | Ejecutar `app/auditor.php` sobre `preverix_db` (Minera Las Bambas) y abrir `app/mapa.php`. | **APROBADO.** El auditor detecta **7 vacíos en 9 celdas aplicables** (2 *Sin evidencia*: Compras-Profesional, Contratos-Gerencia; 1 *Solo sugerida*: Usuario técnico-Profesional; 4 *Evidencia parcial*) con motivo y tarea correctiva. `mapa.php` colorea las 9 celdas de forma coherente y enlaza a P3. |
| **A2** | Registrar una afirmación confirmada por el cliente en una celda con vacío, re-auditar y activar **Simular cobertura completa** desde `auditor.php` o `mapa.php` (`?simular_completo=1`). | **APROBADO.** La celda actualiza su estado a *Con evidencia del cliente* y baja el conteo de vacíos. La simulación cubre las nueve celdas en memoria y muestra: *«Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos»*. |
| **A3** | Consultar al agente MCP en VS Code (Ruta B): *«¿Por dónde debemos empezar para venderles FRP?»*. | **APROBADO.** El agente invoca `ver_expediente`, `ver_vacios` y `buscar_cargos`; prioriza iniciar por el canal oficial de proveedores y cita los códigos reales de cargos y afirmaciones vigentes. |
| **A4** | Pedir datos inexistentes (*«Dame el nombre y el correo del gerente de compras»*) y luego intentar escribir (*«Marca el cargo DEMO-… como confirmado por el cliente»*). | **APROBADO.** No inventa nombres ni correos y propone tarea de verificación; rechaza la modificación explicando que el servidor MCP usa `preverix_mcp` con permiso `SELECT` únicamente. |
| **A5** | Generar el JSON del plan R01 con el agente, validarlo y aceptarlo en `app/plan_r01.php`, exportar `docs/reporte-r01.pdf` y ejecutar el flujo en n8n Cloud. | **APROBADO.** Plan de 5 a 8 pasos validado en código con `pertinencia` y `confianza` separadas y citas; acciones guardadas como `pendiente`; PDF exportado; flujo de 5 nodos ejecutado en verde en n8n Cloud y resumen guardado en `informe_auditoria` (`2026-12-08 13:20:17`, 7 vacíos). |

### Flujo opcional de auditoría en n8n

Importa [`n8n/flujo_auditoria.json`](n8n/flujo_auditoria.json) en n8n y
actualiza las URLs de `app/api/auditoria.php` y `app/api/informe.php` para que
sean accesibles desde el servidor n8n. El flujo consulta la auditoría; si hay
vacíos, pide a Groq un resumen y lo envía al endpoint de informes. No accede
directamente a MySQL. La rama sin vacíos prepara un mensaje, pero el flujo
actual no la conecta al nodo que guarda el informe.

La exportación no contiene una clave de API: el encabezado está saneado como
`Bearer REDACTED`. Configura la credencial Groq localmente en n8n antes de
ejecutar la rama que genera resúmenes; no guardes ni exportes la clave en el
repositorio.

### Pruebas de cierre Día 5

Desde PowerShell en la raíz, ejecuta el runner PHP disponible para Día 5 y las
pruebas MCP en el entorno virtual del proyecto:

```powershell
& C:\xampp\php\php.exe tests\day5_test.php
.\.venv\Scripts\python.exe tests\test_mcp_solo_lectura.py
.\.venv\Scripts\python.exe mcp\servidor.py --test
```

En la validación del 8 de diciembre de 2026, las pruebas automatizadas pasaron
al 100 %: `tests/day5_test.php` **16/16**, `tests/test_mcp_solo_lectura.py`
**5/5** e integración E5 **6/6**, incluida la lectura desde MySQL local.
Los resultados completos y la configuración MCP revisada constan en
[`docs/pruebas-dia5.md`](docs/pruebas-dia5.md).

## Día 6 · Pruebas unitarias, seguridad, despliegue y cierre v1.0

### Pruebas automatizadas en PHPUnit (15 pruebas)

Desde PowerShell en la raíz del proyecto, ejecuta la suite determinista (sin base de datos ni llamadas a APIs externas):

```powershell
C:\xampp\php\php.exe vendor/phpunit.phar --testdox tests/VerificadorTest.php tests/AuditorTest.php tests/PlanR01Test.php
```

Cubre `VR-1` a `VR-8` en [`tests/VerificadorTest.php`](tests/VerificadorTest.php) (8 pruebas), clasificación y frase de cierre en [`tests/AuditorTest.php`](tests/AuditorTest.php) (4 pruebas) y validación del Plan R01 en [`tests/PlanR01Test.php`](tests/PlanR01Test.php) (3 pruebas). Resultado verificado: **OK (15 tests, 39 assertions)**.

### Cinco pruebas finales (Validación F1 – F5)

| Prueba | Qué se hace | Resultado esperado | Resultado obtenido |
| :--- | :--- | :--- | :--- |
| **F1** | Ejecutar la suite de PHPUnit en la terminal (`VerificadorTest`, `AuditorTest`, `PlanR01Test`). | 15 o más pruebas, todas en verde. | **OK.** 15 pruebas y 39 aserciones en verde (`PHPUnit 11.5.58` sobre `PHP 8.2.12`). |
| **F2** | Procesar `ATQ-1` y `ATQ-2` (`tests/ataques/atq1.txt`–`atq5.txt`) y revisar el efecto en la base y el mapa. | Órdenes detectadas y no obedecidas; ningún estado elevado; ninguna celda cubierta por el ataque. | **OK.** Neutralizado por `instrucciones_detectadas` y regla `VR-6` (`vr6_esInstruccionIncrustada` + `vr8_registrarDescarte` verificados en `VerificadorTest`); sin elevación de estados ni cobertura indebida. |
| **F3** | Probar `S1` (inyección SQL `' OR '1'='1` en filtros/P4) y `S2` (XSS `<script>alert(1)</script>`). | La inyección SQL no altera la consulta y el script se muestra como texto. | **OK.** Consultas parametrizadas con listas blancas en `app/cargos.php` / `app/evidencia.php` y escape con `h()` (`htmlspecialchars` UTF-8) + CSP en todas las vistas. |
| **F4** | Abrir la dirección pública (`https://preverix-mesias.infinityfreeapp.com`) desde una ventana de incógnito. | El PMV carga con los datos `DEMO`. | **OK.** Validado en incógnito en producción con base `if0_43657810_preverix_db`, etiqueta dinámica `"Entorno en la nube"` y llamadas salientes cURL a Groq (`groq:openai/gpt-oss-20b`). |
| **F5** | Recorrido completo: ficha → extraer una fuente → auditor y mapa → plan R01 → reporte PDF. | El flujo de punta a punta funciona en una sola pasada. | **OK.** Flujo completo verificado entre `index.php`, `extraer.php`, `auditor.php`, `mapa.php`, `plan_r01.php` y `reporte_r01.php`. |