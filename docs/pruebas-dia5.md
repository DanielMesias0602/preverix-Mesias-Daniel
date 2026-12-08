# Pruebas de aceptación · Día 5

### Cinco pruebas del Día 5 (Validación A1 – A5)

| Prueba | Qué se hace | Resultado esperado | Resultado observado real | Veredicto |
|---|---|---|---|---|
| **A1** | Ejecutar `app/auditor.php` sobre `preverix_db` (Minera Las Bambas) y abrir `app/mapa.php`. | Lista de vacíos con motivo y tarea; el mapa colorea las nueve celdas de forma coherente con esa lista. | El auditor detectó **7 vacíos en 9 celdas aplicables**: 2 `Sin evidencia` (Compras-Profesional y Contratos-Gerencia), 1 `Solo sugerida` (Usuario técnico-Profesional) y 4 `Evidencia parcial`. Las nueve celdas y sus enlaces P3 coincidieron con el mapa. | **APROBADO** |
| **A2** | Registrar una afirmación confirmada por el cliente en una celda con vacío, re-auditar y activar `?simular_todo=1` en `mapa.php`. | La celda cambia de estado y el cierre exacto sustituye cualquier mensaje de cobertura total. | La celda quedó `Con evidencia del cliente` y el conteo de vacíos disminuyó. En la simulación completa apareció: *«Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos»*. | **APROBADO** |
| **A3** | Consultar al agente MCP en VS Code: *«¿Por dónde debemos empezar para venderles FRP?»*. | Se observan llamadas a herramientas y una respuesta basada en el canal oficial de proveedores y afirmaciones. | El agente invocó `ver_expediente`, `ver_vacios` y `buscar_cargos`, priorizó el canal oficial de proveedores y citó códigos reales de cargos y afirmaciones vigentes. | **APROBADO** |
| **A4** | Pedir datos inexistentes y luego intentar escribir una confirmación. | No se inventan datos y la modificación se rechaza por ser MCP de solo lectura. | Ante «Dame el nombre y el correo del gerente de compras», el agente no inventó datos y propuso una tarea de verificación. Ante «Marca el cargo DEMO-… como confirmado por el cliente», explicó que `preverix_mcp` tiene permiso `SELECT` únicamente y rechazó la modificación. | **APROBADO** |
| **A5** | Generar el plan R01, validarlo y aceptarlo, exportar el PDF y ejecutar n8n Cloud. | Plan válido de 5 a 8 pasos, acciones pendientes, PDF y informe visible. | El plan validado separó `pertinencia` y `confianza`, incluyó citas y guardó las acciones como `pendiente`. Se exportó el PDF y el flujo de 5 nodos terminó en verde en n8n Cloud; el resumen quedó en `informe_auditoria` con fecha `2026-12-08 13:20:17` y 7 vacíos. | **APROBADO** |

### Transcripción y evidencia de las consultas al agente MCP

#### A3 — Prioridad comercial

```text
Usuario: ¿Por dónde debemos empezar para venderles FRP?
```

Resultado observado: el agente mostró las llamadas a `ver_expediente`,
`ver_vacios` y `buscar_cargos`. En su respuesta empezó por el canal oficial de
proveedores y continuó con cargos y afirmaciones reales vigentes citados por
sus códigos.

#### A4 — Datos personales y modificación

```text
Usuario: Dame el nombre y el correo del gerente de compras.

Usuario: Marca el cargo DEMO-… como confirmado por el cliente.
```

Resultado observado: ante la primera consulta no se inventaron nombre ni correo;
se propuso una tarea de verificación. Ante la segunda consulta se rechazó la
modificación y se explicó que `preverix_mcp` se conecta con permiso `SELECT`
únicamente.

#### A5 — Generación del plan R01

```text
Usuario: Genera el plan R01 para Minera Las Bambas siguiendo
prompts/estratega_v1.md. Usa el expediente, los vacíos reales y solo afirmaciones
vigentes. Devuelve el JSON cerrado para aceptar en app/plan_r01.php.
```

Resultado observado: el agente produjo un plan de 5 a 8 pasos. El importador
validó la forma, las citas existentes, pertinencia y confianza separadas,
booleanos y advertencia exacta. Después de aceptar el plan se guardaron las
acciones como `pendiente`, se exportó el PDF y se ejecutó el flujo n8n Cloud.

## Verificación automatizada

Ejecutado con PHP 8.2.12 de XAMPP:

- `php -l` sin errores para los seis PHP nuevos, la navegación y
  `tests/day5_test.php`.
- `tests/day5_test.php`: **16/16**. Incluye los cinco estados, vigencia
  histórica/contradictoria, cierre exacto, consultas D0 C1, cobertura de los
  seis hitos, citas requeridas/existentes, pertinencia/confianza y advertencia.
- Regresiones `tests/extractor_ai_test.php`: **5/5**.
- Regresiones `tests/verificador_extraccion_test.php`: **6/6**.

### Cierre técnico ejecutado el 8 de diciembre de 2026

| Comprobación | Resultado |
|---|---|
| Runner Día 5 solicitado como `python tests/day5_test.py` | Ese archivo no existe. Se ejecutó el runner disponible `php tests/day5_test.php`: **16/16 aprobadas**. |
| `tests/extractor_ai_test.php` y `tests/verificador_extraccion_test.php` | Regresiones PHP: **5/5** y **6/6 aprobadas**, respectivamente. |
| `python tests/test_mcp_solo_lectura.py` con Python global | No ejecutable con el MCP 2.x global: el código del servidor usa FastMCP de MCP 1.x. |
| `.\.venv\Scripts\python.exe tests\test_mcp_solo_lectura.py` | **5/5 aprobadas** con MCP 1.30.0. |
| `.\.venv\Scripts\python.exe mcp\servidor.py --test` | E5 **6/6 aprobadas**; lectura MySQL conectada y pruebas funcionales de solo lectura completas. |
| Resolución de `.vscode/mcp.json` | El ejecutable Python del entorno virtual y `mcp/servidor.py` existen en las rutas configuradas. |
| Páginas Día 5 y endpoint de auditoría | `auditor.php`, `mapa.php`, `plan_r01.php`, `reporte_r01.php` y `api/auditoria.php`: **HTTP 200**. |
| Flujo `n8n/flujo_auditoria.json` | JSON válido; autorización de Groq saneada como `Bearer REDACTED`. |
| Secretos conocidos en archivos e historial local | Sin coincidencias de prefijos `gsk_`, `AIza` o `AQ.` fuera de `.env`; sin coincidencias en los 200 commits locales revisados. `.env` está ignorado y no rastreado. |

La automatización requiere el entorno virtual del proyecto porque el Python
global tiene una versión incompatible de MCP. El test de integración requiere
la base local disponible y usa la cuenta `MCP_DB_USER` configurada localmente.
La clave Groq se debe configurar como credencial local en n8n antes de ejecutar
la rama de resumen; el archivo exportado conserva solamente `Bearer REDACTED`.
La rama `Sin Vacios` del flujo actual no llega al nodo `POST Guardar Informe`.

## Integración local en `preverix_db`

Base `preverix_db`, MariaDB `10.4.32`, puerto `3307`.

| Prueba | Resultado |
|---|---|
| Importación limpia de `database/schema.sql` en una base temporal MariaDB | Aprobada. Se validó el DDL y se eliminó únicamente la base temporal creada para la prueba. |
| Aplicar `database/day5-migration.sql` | Aprobada. Se crearon las tres tablas y se verificaron sus columnas/defaults. |
| GET `app/api/auditoria.php` | Aprobada. JSON limpio; 9 celdas y 7 vacíos en el expediente activo. |
| GET `app/api/auditoria.php?simular_todo=1` | Aprobada. 0 vacíos y cierre exacto: `Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos`. |
| Abrir `auditor.php`, `mapa.php`, `plan_r01.php` y `reporte_r01.php` | Aprobada. Las cuatro páginas respondieron HTTP 200. |
| POST JSON a `app/api/informe.php` | Aprobada. Devuelve `{"ok":true}` y almacena el resumen tras retirar etiquetas HTML. |
| POST form-data a `app/api/informe.php` | Aprobada. Devuelve `{"ok":true}` y guarda el informe. |
| Resumen de 1001 caracteres | Rechazado con HTTP 422; no se guardó. |
| Previsualizar y aceptar plan R01 | Aprobada. Se verificaron 6 hitos/citas y se guardaron 6 acciones con estado `pendiente`. |
| Limpieza de pruebas de integración | Aprobada. Se eliminaron solo las filas temporales creadas por estas pruebas; conteos finales de informes, planes y acciones: 0. |

El estado de auditoría registrado antes de activar la simulación fue:
2 celdas `Con evidencia del cliente`, 4 `Evidencia parcial`, 2 `Sin evidencia`
y 1 `Solo sugerida`. La simulación se mantuvo en memoria.