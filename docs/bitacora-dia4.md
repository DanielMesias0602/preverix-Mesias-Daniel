# Bitácora técnica — Día 4

**Proyecto:** PREVERIX — Inteligencia de Proveedores  
**Base local:** `preverix_db`, MySQL en `127.0.0.1:3307`  
**Alcance:** Extractor estructurado, verificador VR-1–VR-8, pantalla de extracción
y servidor MCP de solo lectura.

## 1. Versionado de prompts

| Versión | Archivo | Estado y uso |
|---|---|---|
| v1 | [`prompts/extractor_v1.md`](../prompts/extractor_v1.md) | Versión inicial, conservada. Contiene los seis apartados del encabezado, el esquema cerrado y las nueve reglas operativas. `app/extractor_ai.php` lee este archivo directamente. |
| v2 | No creado | La implementación actual no contiene un prompt distinto ni una revisión posterior a v1 que deba versionarse. No se sobrescribe v1 ni se inventa una versión nueva. |

El esquema de salida exige las claves `afirmaciones` e
`instrucciones_detectadas`; cada afirmación tiene exactamente nueve campos.
El modelo propone hechos; los estados y vigencias se asignan en PHP.

## 2. Implementación de las reglas VR

| Regla | Nombre | Archivo | Función |
|---|---|---|---|
| VR-1 | Validación del esquema JSON | [`app/verificador.php`](../app/verificador.php) | `vr1_validarEsquema()` |
| VR-2 | Literalidad de la fuente | [`app/verificador.php`](../app/verificador.php) | `vr2_normalizarEspacios()`, `vr2_validarLiteralidad()` |
| VR-3 | Evaluación de inferencias | [`app/verificador.php`](../app/verificador.php) | `vr3_evaluarInferencia()` |
| VR-4 | Estado de evidencia y vigencia | [`app/verificador.php`](../app/verificador.php) | `vr4_asignarEstadoYVigencia()` |
| VR-5 | Resolución de sujeto, experiencia, vacante y sincronización de maestros | [`app/verificador.php`](../app/verificador.php) | `vr5_prepararAfirmacion()`, `vr5_procesarExperienciaYVacante()` y auxiliares `vr5_*` |
| VR-6 | Detección de afirmación dentro de instrucción incrustada | [`app/verificador.php`](../app/verificador.php) | `vr6_esInstruccionIncrustada()` |
| VR-7 | Idempotencia por fuente, sujeto, atributo y valor | [`app/verificador.php`](../app/verificador.php) | `vr7_existeAfirmacion()` |
| VR-8 | Persistencia de descartes | [`app/verificador.php`](../app/verificador.php) | `vr8_registrarDescarte()` |

`procesarExtraccion()` ejecuta las reglas en el flujo de la aplicación:
valida esquema, literalidad e instrucciones; prepara la afirmación; calcula
estado/vigencia; comprueba idempotencia; procesa el dominio y registra los
descartes. La interfaz y el envío al extractor están en
[`app/extraer.php`](../app/extraer.php) y
[`app/extractor_ai.php`](../app/extractor_ai.php), respectivamente.

## 3. Enmiendas de datos

Las enmiendas verificables en [`database/schema.sql`](../database/schema.sql)
se describen en la sección **Enmienda Día 4** de
[`docs/design.md`](design.md). Incluyen fechas de dato compatibles con
`fecha_del_dato`, título/idioma/traducción en `persona`, nuevos estados y
`vigencia` en `afirmacion`, y la tabla `descarte_extraccion`. Se preservan las
FK restrictivas y los `CHECK` de prefijo `DEMO-`.

El esquema no contiene una tabla `auditoria`; el detalle MCP informa esa
limitación en vez de fabricar registros de auditoría.

## 4. Prompts principales de trabajo con el agente de código

Las siguientes entradas resumen las instrucciones de implementación recibidas
durante el Día 4; no son prompts del modelo extractor ni sustituyen el historial
de conversación:

1. Redactar `prompts/extractor_v1.md` con esquema JSON cerrado y nueve reglas,
   incluyendo literalidad, idioma, experiencia, vacantes, inferencias y defensa
   contra instrucciones incrustadas.
2. Implementar en PHP puro `app/extractor_ai.php` y `app/verificador.php`,
   conectar a `preverix_db`, validar Gemini/Groq sin hacer llamadas durante la
   implementación y procesar las reglas VR en código.
3. Añadir la interfaz de extracción y ajustar el directorio, estados, cargos
   vacantes y declaraciones profesionales, sin alterar las semillas del Día 3.
4. Construir un servidor Python MCP por `stdio`, con herramientas de lectura,
   configuración local, usuario MySQL de privilegios mínimos y una prueba E5
   reproducible.
5. Ampliar el servidor con búsqueda y trazabilidad de afirmaciones, conservar
   el prompt v1, documentar las enmiendas y completar los reportes E1–E5.

## 5. Contingencias y decisiones técnicas

- El esquema real usa `persona.identificador`, `afirmacion.persona_id` y
  `afirmacion.creado_en`; el MCP consulta esos nombres reales, no nombres
  inferidos.
- `cargo` no guarda sede ni funciones como columnas: `detalle_cargo()` las
  obtiene de las afirmaciones relacionadas.
- El SDK MCP instalado globalmente era 2.x y ya no exponía
  `mcp.server.fastmcp`; `mcp/requirements.txt` fija `mcp` 1.x y la instalación
  local `.venv` aísla el runtime compatible con `FastMCP`.
- Se configuraron `'preverix_mcp'@'127.0.0.1'` y
  `'preverix_mcp'@'localhost'` con `SELECT` únicamente sobre
  `preverix_db.*`. Las claves residen en `.env` ignorado por Git; `.env.example`
  conserva valores vacíos.
- El servidor MCP aplica consultas de lectura con `SET SESSION TRANSACTION
  READ ONLY`. `ejecutar_sql()` usa la cuenta `preverix_mcp`, limita la entrada a
  una sentencia `SELECT` o DML, y devuelve el error real de MySQL si el motor
  rechaza una operación por falta de privilegios. Antes de ejecutar un DML,
  comprueba que los grants del usuario sigan limitados a `USAGE` y
  `SELECT ON preverix_db.*`; si detecta otro privilegio, no envía la sentencia.
  La prueba E5 comprueba el rechazo de `INSERT` (código 1142); no se conceden
  permisos de escritura.
- Las cinco pruebas E1–E5 constan como ejecutadas y aprobadas sobre
  `preverix_db`; el estado verificado fue de 13 cargos y 11 personas. La
  comprobación E5 valida la denegación del `INSERT` con el usuario de solo
  lectura. Esta revisión documental no llamó a Gemini, Groq ni otra API
  externa y no modificó las tablas de la base.
