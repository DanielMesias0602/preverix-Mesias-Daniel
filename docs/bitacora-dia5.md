# Bitácora técnica · Día 5

## Alcance implementado

- Auditor determinista de la matriz 3×3 en `app/auditor.php`, reutilizado por
  `app/api/auditoria.php`, `app/mapa.php` y `app/reporte_r01.php`. No se invoca
  IA y las consultas no alteran las celdas.
- Mapa navegable por familia/nivel; cada celda muestra cargos y afirmaciones
  vigentes y enlaza el cargo a P3. `?simular_completo=1` fuerza cobertura en
  memoria, conserva los conteos reales y deja la etiqueta `Simulado`.
  `?simular_todo=1` se mantiene como alias compatible.
- Importador Ruta B en `app/plan_r01.php`: el agente de Visual Studio Code
  genera el JSON; PHP verifica forma, seis hitos, citas existentes no
  históricas, pertinencia/confianza separadas, booleanos y advertencia exacta.
  La previsualización no escribe. La aceptación guarda cabecera y acciones en
  una transacción con estado `pendiente`.
- Reporte R01 imprimible con ficha, mapa, vacíos, plan y referencias a
  afirmaciones; el botón de impresión usa `window.print()` desde un archivo JS
  local permitido por la CSP existente.
- Endpoints `app/api/auditoria.php` (JSON GET) y `app/api/informe.php` (POST
  JSON/form-data/form-urlencoded). El informe se almacena como texto
  parametrizado y la interfaz lo presenta escapado.
- Los enlaces de Auditor, Mapa, Plan R01 y Reporte R01 se agregaron a la
  navegación principal sin quitar la auditoría previa de invariantes.

## Modelo de datos y despliegue

La instancia revisada es MariaDB `10.4.32`, `preverix_db`, en
`127.0.0.1:3307`. Se aplicó `database/day5-migration.sql`; se comprobaron
`informe_auditoria`, `plan_r01` y `plan_r01_accion`. Las mismas tablas forman
parte de `database/schema.sql` para instalaciones limpias. La migración usa
`CREATE TABLE IF NOT EXISTS` y es segura para repetirse cuando las tablas ya
existen.

`plan_r01` conserva los vacíos y la advertencia de cada plan aceptado.
`plan_r01_accion` conserva el número y hito, la acción, cargo/canal,
pertinencia, confianza, IDs citados, indicadores `es_verificacion` y
`simulado`, estado y fecha. Los IDs se almacenan como JSON en `TEXT` para
mantener compatibilidad con MariaDB/XAMPP.

## Criterio de vigencia y estados

Una afirmación se considera vigente cuando no es histórica y `vigencia` es
`vigente` o `vigente con evidencia`; si también existe `estado_vigencia`, ese
estado tampoco puede ser pendiente o vencido. Las afirmaciones `Sin evidencia`
y `Descartado` no aportan evidencia. Una corroboración independiente o
confirmación del cliente satisface el estado completo. Los otros estados
activos distintos de sugerido/conflicto se presentan como evidencia parcial
para evitar elevar una confirmación oficial aislada a confirmación del cliente.

Las búsquedas C1, C2 y C3 de la matriz D0 se integran en la tarea correctiva de
sus celdas correspondientes. Para el resto se proponen consultas sobre las
hipótesis y canales oficiales descritos en el D0.

## Agente MCP, validación y decisiones

- Se eligió **Ruta B**: el servidor MCP de solo lectura ya estaba estable y
  permitía consultar el expediente sin añadir llamadas de proveedor, claves de
  IA ni dependencias o límites de API al PHP. El agente opera en Visual Studio
  Code y entrega JSON; la aplicación PHP conserva la validación y la decisión
  humana de aceptar el plan.
  La Ruta B es la elección del proyecto para el caso Minera Las Bambas porque
  conserva trazabilidad MCP, permite que el agente prepare el plan desde datos
  reales y mantiene la aplicación como el límite final de validación y
  aceptación. Esta ruta evita escribir en MySQL desde el agente y no depende
  de una API de IA dentro de PHP.
- En `app/auditor.php`, `auditorAfirmacionVigente`,
  `auditorClasificarCelda`, `auditorEsVacio`, `auditorFraseCierre`,
  `auditorMotivo`, `auditorTareaCorrectiva` y `auditorObtenerResultado`
  implementan la clasificación determinista y las consultas D0. En
  `app/plan_r01.php`, `validarPlanR01` comprueba el contrato JSON,
  `validarCitasPlanR01` verifica las citas y `guardarPlanR01` persiste el plan
  solo después de la confirmación.
- `mcp/servidor.py` expone `ver_vacios()` y `ver_expediente()` como consultas
  `SELECT`, conserva `buscar_cargos` y `ver_afirmaciones` de solo lectura y
  limita `ejecutar_sql` a `SELECT`; DML/DDL se rechaza antes de contactar MySQL.
  La lógica Python de vacíos se mantiene alineada con los estados, motivos,
  tareas y frase exacta del auditor PHP.
- La enmienda en `docs/design.md` registra la frontera MCP estrictamente de
  solo lectura y las cuatro herramientas que usa el estratega. El prompt
  `prompts/estratega_v1.md` fija las siete reglas operativas y la salida JSON
  que valida el importador.
- n8n queda como integración opcional de informes de auditoría mediante
  `app/api/informe.php`; no genera ni acepta planes, no consulta ni modifica la
  base directamente y no es una dependencia para usar Ruta B.
  En el cierre real se usó un túnel temporal desde el entorno local hacia n8n
  Cloud. Las URLs públicas quedaron disponibles solo durante la ejecución y el
  payload recibido se saneó retirando HTML antes de guardarlo. El flujo exportó
  la autorización Groq como `Bearer REDACTED`, sin incluir la clave.

## Cierre técnico y validación del 8 de diciembre de 2026

### Integración n8n

El flujo importable es [`n8n/flujo_auditoria.json`](../n8n/flujo_auditoria.json).
Parte de un disparador manual, consulta `app/api/auditoria.php`, evalúa si hay
vacíos y, cuando los hay, solicita a Groq un resumen de cinco líneas y lo envía
a `app/api/informe.php`. La rama sin vacíos prepara el mensaje
`sin vacíos detectados`; en el JSON actual esa rama no está conectada al nodo
que guarda el informe.

El encabezado de autorización del nodo Groq quedó como `Bearer REDACTED`; no
hay una API key exportada. Antes de ejecutar la rama con vacíos hay que
configurar la credencial local de Groq en n8n (preferiblemente como credencial
administrada por n8n) y confirmar que las URLs de los endpoints sean accesibles
desde esa instancia. Las URLs de acceso público que aparezcan en la exportación
deben actualizarse si cambia el túnel o el host.

### Cierre de credenciales y configuración MCP

- Se verificaron los prefijos de claves Groq (`gsk_`), Google (`AIza`) y
  `AQ.` en los archivos del árbol de trabajo, excluyendo `.env`, entornos
  virtuales y directorios de dependencias; no hubo coincidencias. También se
  revisaron los 200 commits del historial Git local sin encontrar esos
  prefijos.
- `.env` existe localmente, está ignorado por `.gitignore` y no está registrado
  en Git. Sus valores no se imprimieron ni se añadieron a la documentación.
- `.vscode/mcp.json` apunta a
  `${workspaceFolder}\\.venv\\Scripts\\python.exe` y
  `${workspaceFolder}\\mcp\\servidor.py`; ambas rutas se resolvieron a archivos
  existentes. El entorno virtual usa Python 3.14.3 y MCP 1.30.0.
- La prueba de integración E5 se conectó correctamente a MySQL en el entorno
  local configurado con `MCP_DB_USER`; validó lecturas de `preverix_db` y las
  seis verificaciones de solo lectura.

### Resultados automatizados ejecutados hoy

- `tests/day5_test.py` no existe en el repositorio. El runner disponible es
  `tests/day5_test.php`; ejecutado con PHP 8.2.12 de XAMPP, pasó **16/16**.
- Las regresiones PHP `tests/extractor_ai_test.php` y
  `tests/verificador_extraccion_test.php` también pasaron hoy: **5/5** y
  **6/6**, respectivamente.
- La invocación de `python tests/test_mcp_solo_lectura.py` con el Python global
  falló al importar MCP 2.x, incompatible con el código que usa FastMCP v1.
  Repetida con `.venv\\Scripts\\python.exe`, pasó **5/5**.
- `.venv\\Scripts\\python.exe mcp\\servidor.py --test` pasó la prueba E5:
  **6/6**, incluidas las lecturas MySQL y el rechazo local de DML.
- Las páginas `auditor.php`, `mapa.php`, `plan_r01.php`, `reporte_r01.php` y el
  endpoint `api/auditoria.php` respondieron **HTTP 200**.
- El JSON del flujo n8n se parseó correctamente después de la sanitización.

## Prompts usados con el agente de código

### Prompt 1 — Esqueleto de carpetas y archivos del Día 5

> Prepara el esqueleto inicial del Día 5 creando `app/auditor.php`,
> `app/mapa.php`, `app/plan_r01.php`, `app/reporte_r01.php`,
> `app/api/auditoria.php`, `app/api/informe.php`,
> `prompts/estratega_v1.md`, `n8n/flujo_auditoria.json`,
> `docs/pruebas-dia5.md` y `docs/bitacora-dia5.md`. Limita esta etapa a la
> estructura necesaria para esas entregas y no alteres los días anteriores ni
> su comportamiento.

### Prompt 2 — Implementación Ruta B, BD, Auditor, Mapa, Plan R01, Reporte y API

> Implementa la Ruta B para el Día 5. Crea en la base de datos las tablas
> `informe_auditoria` y `plan_r01_accion`. Construye un auditor determinista,
> de código puro y sin IA, que clasifique las celdas de la matriz 3×3 con las
> cinco clasificaciones acordadas y emita la frase de cierre obligatoria.
> Implementa el mapa 3×3 y su modo de simulación `?simular_todo=1`, sin
> confundir la simulación con cambios persistidos. En `app/plan_r01.php`,
> valida estrictamente el JSON y acepta únicamente planes de 5 a 8 pasos.
> Crea en `app/reporte_r01.php` un reporte imprimible y desarrolla
> `app/api/informe.php` para recibir informes. Integra los enlaces a las
> nuevas pantallas en la navegación principal y conserva el comportamiento
> existente que no forme parte de este alcance.

### Prompt 3 — Servidor MCP de solo lectura y verificación documental

> Conserva `buscar_cargos` y `ver_afirmaciones` en `mcp/servidor.py` como
> herramientas de solo lectura que ejecutan únicamente `SELECT`. Añade
> `ver_vacios()` replicando exactamente la lógica de auditoría de
> `app/auditor.php` y añade `ver_expediente()`. Comprueba las siete reglas de
> `prompts/estratega_v1.md`, incluida la prohibición de escrituras, y
> documenta en `docs/bitacora-dia5.md` por qué el proyecto eligió la Ruta B.

### Prompt 4 — Homologación visual de Mapa, Reporte y Plan R01

> Homologa `app/mapa.php`, `app/reporte_r01.php` y `app/plan_r01.php` con la
> paleta, las tarjetas blancas, los encabezados oscuros de tabla y los badges
> diferenciados que ya usan `app/style.css` y `app/auditor.php`. En el reporte,
> presenta la ficha del caso con una grilla ordenada y conserva un diseño
> adecuado para impresión mediante `@media print`. Mantén las acciones y la
> información de cada pantalla y no cambies el estilo de páginas ajenas a esta
> homologación.

### Prompt 5 — Cierre técnico, sanitización de seguridad y validación

> Completa el cierre técnico del Día 5. Sustituye por `REDACTED` cualquier
> credencial incluida en `n8n/flujo_auditoria.json`; revisa `.gitignore` y
> confirma que `.env` no se expone ni queda rastreado. Ejecuta las pruebas
> automatizadas disponibles `day5_test.php` y `test_mcp_solo_lectura.py`,
> usando el intérprete compatible del entorno si hace falta. Comprueba que
> `.vscode/mcp.json` use el puerto 3307 y `MCP_DB_USER`, y actualiza la
> documentación del Día 5 y `README.md` con los resultados verificados.

### Prompt 6 — Ajuste visual de Prueba A2 y clasificación de cargo

> Deja lista visualmente la Prueba A2. Verifica que `DEMO-CRG-07`, «Gerente de
> Contratos Mineros», esté clasificado en `Contratos · Gerencia` y que la
> afirmación vigente confirmada por el cliente asociada al cargo cubra esa
> celda. En `app/auditor.php` y `app/mapa.php`, agrega un botón visible
> «Simular cobertura completa» que active `?simular_completo=1`. Mientras la
> simulación esté activa, muestra literalmente «Sin vacíos detectados en las
> fuentes registradas; esto no prueba que no existan otros cargos» y ofrece
> «Volver a auditoría real» para regresar al estado no simulado.

**Punto 5 solicitado para el cierre de A2:** Se documenta el botón visual de
simulación completa en `app/auditor.php` y `app/mapa.php`, junto con la
clasificación de `DEMO-CRG-07` en `Contratos · Gerencia`. El desarrollo
completo de esas instrucciones está en el Prompt 6.