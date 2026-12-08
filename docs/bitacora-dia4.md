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
| VR-7 | Idempotencia por fuente con sujeto/valor normalizados y hash del texto | [`app/verificador.php`](../app/verificador.php) | `vr7_existeAfirmacion()`, `vr7_hashTextoFuente()` |
| VR-8 | Persistencia de descartes | [`app/verificador.php`](../app/verificador.php) | `vr8_registrarDescarte()` |

`procesarExtraccion()` ejecuta las reglas en el flujo de la aplicación:
valida esquema, literalidad e instrucciones; prepara la afirmación; calcula
estado/vigencia; comprueba idempotencia; procesa el dominio y registra los
descartes. La interfaz y el envío al extractor están en
[`app/extraer.php`](../app/extraer.php) y
[`app/extractor_ai.php`](../app/extractor_ai.php), respectivamente.
VR-7 compara sujeto y valor ignorando mayúsculas, espacios y prefijos
organizativos habituales. Tras una corrida con afirmaciones aceptadas, persiste
el SHA-256 normalizado del texto en `extraccion_texto_hash`; reenviar ese mismo
texto para una fuente que ya tiene afirmaciones omite todas las propuestas.

## 3. Enmiendas de datos

Las enmiendas verificables en [`database/schema.sql`](../database/schema.sql)
se describen en la sección **Enmienda Día 4** de
[`docs/design.md`](design.md). Incluyen fechas de dato compatibles con
`fecha_del_dato`, título/idioma/traducción en `persona`, nuevos estados y
`vigencia` en `afirmacion`, y las tablas `descarte_extraccion` y
`extraccion_texto_hash`. Se preservan las
FK restrictivas y los `CHECK` de prefijo `DEMO-`.

El esquema no contiene una tabla `auditoria`; el detalle MCP informa esa
limitación en vez de fabricar registros de auditoría.

## 4. Prompts principales de trabajo con el agente de código

1. **Esqueleto inicial y seguridad:** Crear las carpetas `prompts/` y `mcp/`,
   los archivos base (`extractor_v1.md`, `extraer.php`, `extractor_ai.php`,
   `verificador.php`, `servidor.py`, `mcp/README.md`, `pruebas-dia4.md`,
   `bitacora-dia4.md`), `.env.example` sin claves reales y reglas de exclusión
   en `.gitignore` (`.env`, `.venv/`, `__pycache__/`, `*.pyc`).
2. **Enmiendas del modelo de datos y fuentes de prueba:** Actualizar
   `database/schema.sql` y agregar `## Enmiendas Día 4` en `docs/design.md` con
   soporte para orígenes (`oficial_cliente`, `declaracion_profesional`,
   `tercero`, `simulada`), columnas bilingües en `persona`, estados/vigencia en
   `afirmacion`, la tabla `descarte_extraccion`, usuario de solo lectura y
   carga idempotente de `DEMO-F-A`, `DEMO-F-B` y `DEMO-F-C`.
3. **Unificación en `preverix_db` (puerto 3307):** Consolidar esquema, semillas
   y permisos `GRANT SELECT ON preverix_db.*` para
   `'preverix_mcp'@'localhost'` sobre `preverix_db` (`127.0.0.1:3307`),
   eliminando bases duplicadas y actualizando `DB_NAME=preverix_db` en `.env` y
   `.env.example`.
4. **Redacción de `prompts/extractor_v1.md`:** Crear el prompt con encabezado
   obligatorio de 6 apartados (*Propósito, Versión, Entradas, Salida, Reglas,
   Cambios respecto de la versión anterior*), esquema JSON cerrado de 9 campos
   más `instrucciones_detectadas` y 9 reglas operativas (literalidad,
   prohibición de estados, defensa contra prompt injection, preservación de
   `DEMO-`, idioma/traducción, experiencia vs. cargo, vacantes sin vínculo,
   inferencias y dominios cerrados).
5. **Implementación de `app/extractor_ai.php` y `app/verificador.php`:**
   Implementar `extraerConIA()` con salida estructurada en Gemini, máximo 1
   reintento ante fallo de esquema y contingencia Groq; programar las 8 reglas
   en código PHP sin IA (`vr1_validarEsquema` a `vr8_registrarDescarte`) y la
   función orquestadora `procesarExtraccion()`.
6. **Interfaz `app/extraer.php` y resolución de vínculos:** Ajustar
   `vr5_procesarExperienciaYVacante()` para resolver vínculos persona-cargo sin
   degradar cargos confirmados, añadir «Extraer afirmaciones» en
   `app/header.php`, construir el formulario y reporte dual (aceptadas,
   descartadas e instrucciones detectadas) en `app/extraer.php` y validar
   compatibilidad en `cargos.php`, `evidencia.php` y `detalle.php`.
7. **Compatibilidad de `responseSchema` en Gemini:** Eliminar
   `'additionalProperties' => false` en `extractorGeminiSchema()` de
   `app/extractor_ai.php` por incompatibilidad con la API de Gemini y configurar
   `GEMINI_MODEL=gemini-3.5-flash-lite` en `.env` y `.env.example`.
8. **Aislamiento de título en `declaracion_profesional` (VR-5):** Ajustar
   `app/verificador.php` para descartar frases organizacionales genéricas y
   evitar que declaraciones profesionales (`DEMO-F-B`) creen cargos nuevos,
   asociando `titulo_original`, `idioma_titulo` y `traduccion_es` directamente
   a `persona` (`DEMO Carla Mendoza Ríos`).
9. **Servidor MCP de solo lectura (`mcp/servidor.py`):** Crear
   `mcp/requirements.txt`, `mcp/README.md` y `mcp/servidor.py` usando `FastMCP`
   (`stdio`), transacciones `READ ONLY`, herramientas de lectura
   (`resumen_expediente`, `listar_cargos`, `detalle_cargo`, `listar_personas`,
   `consultar_afirmaciones`) y suite `python mcp/servidor.py --test`.
10. **Usuario `preverix_mcp`, `buscar_cargos` y cliente VS Code:** Configurar
    `'preverix_mcp'@'127.0.0.1'` y `'preverix_mcp'@'localhost'` con contraseña
    `<MCP_DB_PASS>` y `GRANT SELECT ON preverix_db.*`, exponer
    `buscar_cargos(..., solo_sin_titular=False)` y `ver_afirmaciones` en
    `mcp/servidor.py` y registrar `.vscode/mcp.json` apuntando a
    `.venv\Scripts\python.exe`.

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
