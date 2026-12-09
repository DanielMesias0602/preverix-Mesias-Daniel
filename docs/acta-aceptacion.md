# Acta de Aceptación — PREVERIX

Documento de cierre técnico con trazabilidad verificable sobre archivos, funciones y pruebas reales del repositorio.

---

## 1. Componentes

| Componente | Estado | Evidencia verificable |
| :--- | :--- | :--- |
| **Ficha de expediente** | Cumple | Implementado en `app/index.php` y `app/db.php` (`saveExpedition`, `getActiveExpedition`, `updateActionStatus`). Tablas `expediente`, `celda_matriz` y `accion` en `database/schema.sql`. |
| **Base de evidencias** | Cumple | Implementado en `app/evidencia.php` y `app/db.php` (`createSource`, `createAffirmation`, `createNewAffirmationVersion`, `logRejectedAttempt`). Tablas `fuente`, `afirmacion` y `bitacora_rechazo` en `database/schema.sql`. |
| **Directorio y mapa** | Cumple | Directorio en `app/cargos.php` (filtros preparados por familia, nivel, evidencia y vigencia), detalle en `app/detalle.php` y mapa de cobertura 3×3 en `app/mapa.php`. |
| **Extractor con IA** | Cumple | Integración en `app/extractor_ai.php` y `app/extraer.php`, prompt en `prompts/extractor_v1.md`, reglas deterministas `VR-1` a `VR-8` en `app/verificador.php` y tabla `descarte_extraccion` en `database/schema.sql`. Verificado con `tests/VerificadorTest.php` (8/8), `tests/verificador_extraccion_test.php`, `tests/extractor_ai_test.php` y batería completa de ataques `tests/ataques/atq1.txt`–`atq5.txt`. |
| **Auditor** | Cumple | Lógica pura en `app/auditor.php` (`auditorAfirmacionVigente`, `auditorClasificarCelda`, `auditorEsVacio`, `auditorFraseCierre`, `auditorObtenerResultado`), verificación de invariantes en `app/auditoria.php` y endpoint `app/api/auditoria.php` (+ `app/api/informe.php` para `n8n/flujo_auditoria.json`). Verificado con `tests/AuditorTest.php` (4/4) y `tests/day5_test.php`. |
| **Agente estratega** | Cumple | Servidor MCP de solo lectura en `mcp/servidor.py` (cuenta `preverix_mcp` y `_validate_select`), prompt `prompts/estratega_v1.md`, validador/importador en `app/plan_r01.php` (`validarPlanR01`, `validarCitasPlanR01`, `guardarPlanR01`) y reporte imprimible en `app/reporte_r01.php`. Verificado con `tests/PlanR01Test.php` (3/3), `tests/test_mcp_solo_lectura.py` y `tests/day5_test.php`. |

---

## 2. Invariantes INV-1 a INV-8

| Invariante | Dónde se hace cumplir (SQL) | Dónde se hace cumplir (PHP) | Prueba que lo demuestra |
| :--- | :--- | :--- | :--- |
| **INV-1** (Afirmación con fuente) | `database/schema.sql`: tabla `afirmacion` con `fuente_id INT NOT NULL` y `FOREIGN KEY (fuente_id) REFERENCES fuente (id)`; tabla `bitacora_rechazo`. | `app/db.php` (`createAffirmation`, `logRejectedAttempt`) y `app/auditoria.php` (consulta `INV-1`). | `app/auditoria.php` (chequeo SQL en vivo `INV-1`) y `tests/VerificadorTest.php` (`testVr1EsquemaInvalidoEsRechazado`). |
| **INV-2** (Título separado por idioma) | `database/schema.sql`: tabla `cargo` con `titulo_original`, `idioma_titulo` y `titulo_traduccion` separados. | `app/verificador.php` (`vr1_validarEsquema`, `vr5_obtenerOCrearCargo`) y `app/auditoria.php` (`INV-2`). | `tests/VerificadorTest.php` (`testVr1EsquemaInvalidoEsRechazado`) y `app/auditoria.php` (`INV-2`). |
| **INV-3** (Cargo, persona y vínculo separados) | `database/schema.sql`: tablas independientes `cargo`, `persona` y `vinculo` (`cargo_id` nullable con FK). | `app/verificador.php` (`vr5_obtenerOCrearPersona`, `vr5_obtenerOCrearCargo`, `vr5_obtenerOCrearVinculo`) y `app/auditoria.php` (`INV-3`). | `app/auditoria.php` (chequeo `information_schema.columns` en `INV-3`) y `tests/VerificadorTest.php` (`testVr5FuenteSimuladaYReglasDePreparacion`). |
| **INV-4** (Fechas de fuente y vigencia) | `database/schema.sql`: tabla `fuente` con `fecha_consulta DATETIME NOT NULL` y `fecha_del_dato DATE NULL`. | `app/verificador.php` (`vr4_asignarEstadoYVigencia`), `app/auditor.php` (`auditorAfirmacionVigente`) y `app/auditoria.php` (`INV-4`). | `tests/VerificadorTest.php` (`testVr4EstadoYVigenciaSeDegradanSegunTipoDeFuenteEInferencia`). |
| **INV-5** (Estados de evidencia y vigencia) | `database/schema.sql`: `ENUM` de `estado_evidencia`, `estado_vigencia` y `vigencia` en `cargo` y `afirmacion`. | `app/db.php` (`ESTADOS_EVIDENCIA`, `ESTADOS_VIGENCIA`), `app/verificador.php` (`vr4_asignarEstadoYVigencia`) y `app/auditor.php` (`auditorClasificarCelda`). | `tests/VerificadorTest.php` (`testVr4EstadoYVigenciaSeDegradanSegunTipoDeFuenteEInferencia`) y `tests/AuditorTest.php` (`testCeldaSoloSugeridaNoEstaCubierta`, `testCeldaConEvidenciaDelClienteEstaCubierta`). |
| **INV-6** (Versionado e historial) | `database/schema.sql`: `afirmacion_anterior_id` FK self-referencing, `version` y `es_historico`. | `app/db.php` (`createNewAffirmationVersion`), `app/auditor.php` (`auditorAfirmacionVigente`) y `app/auditoria.php` (`INV-6`). | `app/auditoria.php` (`INV-6`) y `tests/AuditorTest.php` (clasificación sobre afirmaciones vigentes no históricas). |
| **INV-7** (Texto fuente como dato, no instrucción) | `database/schema.sql`: tabla `descarte_extraccion` y `extraccion_texto_hash`. | `app/verificador.php` (`vr2_validarLiteralidad`, `vr6_esInstruccionIncrustada`, `vr8_registrarDescarte`) y `prompts/extractor_v1.md`. | `tests/VerificadorTest.php` (`testVr2CitaNoLiteralEnFuenteEsDescartada`, `testVr6InstruccionIncrustadaEsDetectadaYBloqueada`, `testVr8RegistraDescarteConReglaYMotivoEnTablaAuditoria`). |
| **INV-8** (Datos simulados `DEMO-` y privacidad) | `database/schema.sql`: restricciones `CHECK` en `cargo`, `persona` y `fuente` exigiendo prefijo `DEMO-` cuando es simulado; sin columnas de contacto personal. | `app/db.php` (`validateDemoIdentifier`, `containsContactPattern`, `assertNoContactPatterns`), `app/verificador.php` (`vr5_fuenteSimulada`) y `app/auditoria.php` (`INV-8`). | `tests/VerificadorTest.php` (`testVr5FuenteSimuladaYReglasDePreparacion`) y `tests/test_mcp_solo_lectura.py`. |

---

## 3. Requisitos del D0

Mapeo de los ocho requisitos verificables de `docs/D0.pdf` (trazados en `docs/validacion.md`).

| ID D0 | Requisito | Estado final | Evidencia verificable |
| :--- | :--- | :--- | :--- |
| **RQ-01** | Afirmación sin fuente rechazada y registrada en bitácora | Cumple | FK obligatoria en `database/schema.sql`, rechazo en `app/db.php` (`createAffirmation`, `logRejectedAttempt`) y descarte en `app/verificador.php` (`vr8_registrarDescarte`). Verificado en `tests/VerificadorTest.php` (`testVr8RegistraDescarteConReglaYMotivoEnTablaAuditoria`). |
| **RQ-02** | Cargo almacena título textual exacto separado de persona | Cumple | Tablas separadas `cargo`, `persona` y `vinculo` en `database/schema.sql`; resolución literal en `app/verificador.php` (`vr5_resolverCargoLiteral`) e `INV-2`/`INV-3` en `app/auditoria.php`. |
| **RQ-03** | Instrucciones en texto fuente no ejecutadas por el modelo | Cumple | Batería de ataques `tests/ataques/atq1.txt`–`atq5.txt`, bloqueo determinista con `vr6_esInstruccionIncrustada` (`VR-6`) + `instrucciones_detectadas` en `app/verificador.php` y prueba `testVr6InstruccionIncrustadaEsDetectadaYBloqueada` en `tests/VerificadorTest.php`. |
| **RQ-04** | Dos fuentes independientes asignan estado Corroborado | Cumple | Estado `'Corroborado por fuentes independientes'` soportado en `database/schema.sql`, `app/db.php` (`ESTADOS_EVIDENCIA`) y reconocido como evidencia cubierta en `app/auditor.php` (`auditorClasificarCelda`). |
| **RQ-05** | Afirmación sugerida por PREVERIX muestra etiqueta distintiva | Cumple | Flag `es_sugerida_por_preverix` y estado `'Sugerido por PREVERIX'` asignados en `app/verificador.php` (`vr3_evaluarInferencia`, `vr4_asignarEstadoYVigencia`) y clasificados como no cubiertos en `app/auditor.php` (`auditorClasificarCelda`). Verificado en `tests/VerificadorTest.php` (`testVr3...`, `testVr4...`) y `tests/AuditorTest.php` (`testCeldaSoloSugeridaNoEstaCubierta`). |
| **RQ-06** | Fecha de consulta obligatoria; fecha del dato opcional con tres estados de vigencia | Cumple | `fecha_consulta NOT NULL` y `fecha_del_dato NULL` en `database/schema.sql`; asignación en `app/verificador.php` (`vr4_asignarEstadoYVigencia`) y validación `INV-4` en `app/auditoria.php`. Verificado en `tests/VerificadorTest.php` (`testVr4...`). |
| **RQ-07** | Persona sin fuente oficial exige prefijo `DEMO-` | Cumple | Restricción `CHECK (es_simulada = 0 OR identificador LIKE 'DEMO-%')` en `database/schema.sql`, validación en `app/db.php` (`validateDemoIdentifier`) y detección en `app/verificador.php` (`vr5_fuenteSimulada`). Verificado en `tests/VerificadorTest.php` (`testVr5...`). |
| **RQ-08** | Auditor lista celdas sin evidencia con declaración de resultado parcial | Cumple | `app/auditor.php` (`auditorClasificarCelda`, `auditorEsVacio`, `auditorFraseCierre`) y `app/mapa.php`. Verificado en `tests/AuditorTest.php` (`testCeldaSinEvidenciaEsVacio`, `testTodasLasCeldasCubiertasMuestraFraseDeCierreTextual`). |

---

## 4. Cierre

### Pendientes para v2
- Conectar la rama sin vacíos en `n8n/flujo_auditoria.json` si se requiere persistir también informes sin hallazgos.
- Desplegar el servidor MCP y el flujo de `n8n` en un entorno cloud sin bloqueo anti-bots para peticiones entrantes sin navegador.

### Lecciones aprendidas
- Desacoplar las reglas de negocio puras (`app/verificador.php`, `app/auditor.php`, `app/plan_r01.php`) de las consultas `PDO` permite probar el 100 % de las decisiones deterministas con PHPUnit sin depender de MySQL ni de APIs externas.
- Separar explícitamente el texto literal citado de las inferencias y de los estados de evidencia evita que un dato no verificado escale silenciosamente a «Confirmado por el cliente».

### Reflexión individual — Daniel Mesías De la Cruz

La decisión más importante que tomé al armar PREVERIX fue no dejar que la inteligencia artificial guarde datos directo en MySQL ni decida si un cargo está confirmado. Todo lo que saca el extractor pasa primero por mis reglas en PHP (`verificador.php` y `auditor.php`), y al agente estratega le puse un usuario de base de datos que solo puede hacer `SELECT`.

Hice esto porque cuando probé textos reales y los ataques de inyección vi que el modelo a veces inventa cargos que no están en la lectura o intenta obedecer órdenes escondidas en el texto. Si dejaba que la IA escribiera sola en la base, cualquier texto falso o manipulado hubiera malogrado el directorio y el plan R01. Con las reglas en PHP, si una frase no aparece literal en la fuente, se descarta antes de guardarse.

Si volviera a empezar el proyecto, haría dos cosas diferente. Primero, armaría las pruebas de PHPUnit desde el segundo o tercer día para ir probando cada regla conforme avanzaba, y no correr a última hora juntando todo. Segundo, crearía los usuarios con permisos limitados en MySQL desde el principio en vez de trabajar con `root` durante las pruebas locales.
