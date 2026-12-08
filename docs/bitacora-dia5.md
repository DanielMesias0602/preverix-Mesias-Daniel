# Bitácora técnica · Día 5

## Alcance implementado

- Auditor determinista de la matriz 3×3 en `app/auditor.php`, reutilizado por
  `app/api/auditoria.php`, `app/mapa.php` y `app/reporte_r01.php`. No se invoca
  IA y las consultas no alteran las celdas.
- Mapa navegable por familia/nivel; cada celda muestra cargos y afirmaciones
  vigentes y enlaza el cargo a P3. `?simular_todo=1` fuerza cobertura en memoria,
  conserva los conteos reales y deja la etiqueta `Simulado`.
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

1. **Construcción del Día 5:** se pidió implementar auditor determinista,
   mapa 3×3, migración, importador Ruta B y reporte imprimible sin modificar
   las reglas existentes ni añadir escritura desde el agente.
2. **Conexión con MCP:** se pidió verificar y configurar el servidor
   `preverix_mcp` de solo lectura, usar `ver_expediente`, `ver_vacios`,
   `buscar_cargos` y `ver_afirmaciones`, y rechazar toda operación DML/DDL.
3. **Estilizado y navegación:** se pidió integrar las nuevas páginas en la
   interfaz existente y conservar navegación, estados visuales, enlaces P3,
   impresión a PDF y compatibilidad responsive.
4. **Auditoría y cierre:** se pidió ejecutar A1–A5 sobre Minera Las Bambas,
   generar y validar el plan R01, configurar el túnel hacia n8n Cloud, limpiar
   datos temporales y documentar los resultados observados con el veredicto real.