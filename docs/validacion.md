# validacion.md — Registro de validacion, trazabilidad y uso de IA

Este archivo sigue la estructura oficial de la Seccion 7 del Documento 2 del Reto PREVERIX.
Registra la trazabilidad de requisitos, la cobertura de invariantes, las correcciones aplicadas al output de Kiro y el historial de uso de IA durante la especificacion.

---

## Bloque A — Del D0 a la especificacion

Mapeo de los ocho requisitos verificables del Documento D0 (Seccion E) a los requisitos formales de requirements.md.

| ID D0 | Descripcion resumida | ID en requirements.md | Estado |
|---|---|---|---|
| RQ-01 | Afirmacion sin fuente rechazada y registrada en bitacora | R-01 | Especificado |
| RQ-02 | Cargo almacena titulo textual exacto separado de persona | R-02 | Especificado |
| RQ-03 | Instrucciones en texto fuente no ejecutadas por el modelo | R-03 | Especificado |
| RQ-04 | Dos fuentes independientes asignan estado Corroborado | R-04 | Especificado |
| RQ-05 | Afirmacion sugerida por PREVERIX muestra etiqueta distintiva | R-05 | Especificado |
| RQ-06 | Fecha de consulta obligatoria; fecha del dato opcional con tres estados de vigencia | R-06 | Especificado |
| RQ-07 | Persona sin fuente oficial exige prefijo DEMO- | R-07 | Especificado |
| RQ-08 | Auditor lista celdas sin evidencia con declaracion de resultado parcial | R-08 | Especificado |

---

## Bloque B — Trazabilidad de invariantes

Mapeo de los invariantes INV-1 a INV-8 al requisito formal que los cubre, al elemento concreto de design.md y a las tareas de tasks.md.

| Invariante | Descripcion | Requisito(s) que lo cubren | Elemento en design.md | Tarea(s) en tasks.md |
|---|---|---|---|---|
| INV-1 | Afirmacion sin fuente no se guarda | R-01 | Tabla afirmacion: fuente_id INT FK NOT NULL; tabla bitacora_rechazo; regla de escritura solo INSERT | T-01, T-05, T-11, T-24 |
| INV-2 | Titulo original, idioma y traduccion separados | R-02 | Tabla cargo: campos titulo_original, idioma_titulo, titulo_traduccion separados; diccionario Seccion 5.2 | T-01, T-06, T-25 |
| INV-3 | Cargo, persona y vinculo separados; cargo_id opcional en vinculo | R-02 | Tabla vinculo: cargo_id INT FK NULL con nota explicativa; cargo existe sin persona_id | T-01, T-06, T-08, T-25 |
| INV-4 | Fecha de consulta obligatoria; fecha del dato opcional | R-06 | Tabla fuente: fecha_consulta DATETIME NOT NULL, fecha_del_dato DATE NULL; calculo de vigencia en Seccion 5.2 | T-01, T-04, T-11, T-29 |
| INV-5 | 7 estados de evidencia, 3 de vigencia (Vigente, Vigencia pendiente, Vencido); Sugerido distinto de confirmado | R-04, R-05, R-06, R-08, R-14 | Diccionario Seccion 5.2: estado_evidencia y estado_vigencia con valores exactos; etiqueta es_sugerida_por_preverix; contrato Auditor Seccion 5.3 | T-01, T-05, T-06, T-14, T-19, T-20, T-27, T-28, T-29, T-31 |
| INV-6 | Correccion crea nueva version; anterior pasa a historico | R-09 | Tabla afirmacion: campos version, es_historico, afirmacion_anterior_id; regla solo INSERT mas UPDATE de es_historico | T-01, T-05, T-12, T-18, T-26 |
| INV-7 | Texto fuente como dato, no como instruccion | R-03, R-11 | Contrato Extractor Seccion 5.3: validacion texto_literal presente en texto_fuente; rechazo del lote si falla el esquema; paso de revision humana antes del guardado | T-13, T-17, T-26 |
| INV-8 | Persona simulada con prefijo DEMO- y sin correo ni telefono | R-07, R-12, R-16 | Tabla persona: sin columnas correo ni telefono; filtros en GET directorio del Servidor MCP; filtros en exportacion del Agente estratega | T-01, T-02, T-07, T-21, T-22, T-23, T-30 |

---

## Bloque C — Correcciones a Kiro

Registro de los casos en que el output generado por Kiro fue incorrecto o insuficiente y debio corregirse manualmente.

| # | Correccion | Que genero Kiro | Por que era incorrecto o insuficiente | Como quedo |
|---|---|---|---|---|
| C-01 | Estado de vigencia 'Obsoleto' cambiado a 'Vencido' en reglas-preverix.md (INV-5) | En reglas-preverix.md, INV-5, el tercer estado de vigencia aparecia como 'Obsoleto' | El termino oficial del Documento 2 del reto es 'Vencido'. Usar 'Obsoleto' genera inconsistencia con requirements.md, design.md y el codigo cuando se compare por valor exacto de cadena | El tercer estado de vigencia dice ahora 'Vencido' en INV-5 de reglas-preverix.md, en la tabla del Bloque B de este archivo y en todos los artefactos posteriores |
| C-02 | Campos alias_es, alias_en y dominio_oficial agregados a la tabla organizacion en structure.md | La tabla organizacion en structure.md solo tenia los campos id, nombre, tipo, pais, sector y creado_en | El extractor con IA necesita alias en ambos idiomas para las consultas bilingues de la matriz; dominio_oficial es necesario para verificar autenticidad de fuentes. Su ausencia hubiera obligado a crear una migracion correctiva al empezar el Dia 3 | Se agregaron alias_es VARCHAR(255), alias_en VARCHAR(255) y dominio_oficial VARCHAR(255) a la tabla organizacion en structure.md y en el diccionario de design.md |
| C-03 | Campo cargo_id marcado como INT FK NULL en la tabla vinculo en structure.md y reglas-preverix.md (INV-3) | El campo cargo_id en la tabla vinculo aparecia sin indicacion de opcionalidad, implicitamente NOT NULL en structure.md; en reglas-preverix.md INV-3 no mencionaba que una persona puede registrarse sin cargo confirmado | INV-3 establece que una persona puede existir sin estar vinculada a un cargo confirmado. Forzar NOT NULL impediria registrar personas cuyo cargo aun no fue verificado en fuente oficial | El campo cargo_id queda como INT FK NULL en la tabla vinculo de structure.md, con nota explicativa de INV-3; reglas-preverix.md INV-3 incluye ahora el caso de cargo_id opcional; design.md Seccion 5.2 documenta la restriccion |
| C-04 | Requisitos R-13 a R-16 ausentes y regla de vigencia >12 meses incorrecta en R-06 de requirements.md | Kiro genero requirements.md con solo 12 requisitos (R-01 a R-12); ademas, R-06 describia 'Vigencia pendiente' unicamente para fecha_del_dato nula y usaba 'Vencido' para el caso de mas de 12 meses sin caducidad explicita | Dos problemas: (1) los componentes C1, C3, C5 y C6 tenian menos de 2 requisitos propios, incumpliendo la instruccion del reto de minimo 2 por componente; (2) la logica de vigencia de R-06 contradecia el D0 y reglas-preverix.md, donde 'Vigencia pendiente' cubre tanto fecha nula como el caso de mas de 12 meses sin caducidad explicita, y 'Vencido' se reserva para reemplazos y caducidades explicitas confirmadas | Se agregaron R-13 (C1 ficha monocliente), R-14 (C3 directorio tabular 3x3), R-15 (C5 lista de vacios y actualizacion de cubierta) y R-16 (C6 registro de acciones solo via PHP). Se corrigio la logica de vigencia en R-06 para que coincida exactamente con el D0 y reglas-preverix.md |

---

## Bloque D — Registro de uso de IA

Historial completo de las interacciones con Kiro durante la especificacion del PMV, con los prompts literales principales.

| # | Herramienta | Fase | Prompt literal principal | Que se acepto | Que se descarto y por que |
|---|---|---|---|---|---|
| D-01 | Kiro (Claude) | Estructura base del repositorio | 'Crea unicamente la estructura base de carpetas y archivos vacios para el proyecto PREVERIX: .kiro/steering/, .kiro/specs/preverix-pmv/, docs/, docs/adr/, README.md, .gitignore y los archivos de steering.' | Estructura base de carpetas y .gitignore con exclusiones de entorno y credenciales | No aplica; inicializacion limpia del repositorio |
| D-02 | Kiro (Claude) | Steering inicial y reglas de dominio | 'Lee #docs/D0.pdf y redacta en espanol el contenido completo de README.md, product.md, tech.md, structure.md y reglas-preverix.md con el stack obligatorio y los invariantes INV-1 a INV-8.' | Definicion del producto, stack fijado (PHP/MySQL/XAMPP, Gemini, MCP Python, n8n), esquema de tablas e invariantes INV-1 a INV-8 | Se descarto el termino Obsoleto en INV-5 (C-01), los campos faltantes en organizacion (C-02) y la obligatoriedad de cargo_id en vinculo (C-03) |
| D-03 | Kiro (Claude) | Correccion de invariantes y modelo de datos | 'Corrige en reglas-preverix.md y structure.md: reemplaza Obsoleto por Vencido en INV-5, agrega alias_es, alias_en y dominio_oficial en organizacion, y declara cargo_id como INT FK NULL en vinculo.' | Correcciones C-01, C-02 y C-03 aplicadas sobre steering y modelo relacional | Se descarto el estado Obsoleto y el acoplamiento estricto entre persona y cargo |
| D-04 | Kiro (Claude) | Especificacion de requisitos (requirements.md) | 'Crea la especificacion preverix-pmv en espanol siguiendo steering y D0.pdf: requisitos R-01 a R-16 en notacion EARS cubriendo los 8 invariantes (INV-1 a INV-8) y los 6 componentes del PMV (minimo 2 requisitos por componente).' | 16 requisitos funcionales en notacion EARS con criterios de aceptacion verificables, RNF-01 a RNF-05 y exclusiones explicitas | Se descarto la regla inicial de caducidad >12 meses que marcaba como vencido sin fecha explicita (corregida en C-04) |
| D-05 | Kiro (Claude) | Diseno tecnico (design.md) | 'Genera design.md en espanol con diagramas C4 Nivel 1 y Nivel 2 en Mermaid, diagrama ER y diccionario de las 10 tablas (incluyendo bitacora_rechazo), contratos JSON de Extractor, Auditor y Agente estratega para Las Bambas (FRP/PRFV), y tabla de las 6 pantallas.' | Arquitectura C4, modelo ER completo, contratos JSON validados contra INV-1/INV-5/INV-7/INV-8 y trazabilidad de pantallas con R-01..R-16 | Se descarto cualquier framework externo o logica de escritura desde MCP/n8n |
| D-06 | Kiro (Claude) | Plan de tareas y ADRs (tasks.md, ADR-001, ADR-002) | 'Genera tasks.md ordenado por capas tecnicas (DDL MySQL, Modelos PHP, API y Extractor, Auditor, Vistas nativas, MCP Python y n8n, Pruebas RQ-01 a RQ-08), junto con ADR-001-motor-bd.md y ADR-002-proveedor-ia.md.' | 31 tareas (T-01 a T-31) en 7 capas tecnicas con verificacion explicita, y dos ADRs con contexto, alternativas evaluadas, decision y consecuencias | Se descartaron motores alternativos (PostgreSQL, SQLite, MongoDB) y proveedores de IA fuera del stack fijado |
| D-07 | Kiro (Claude) | Validacion y trazabilidad (validacion.md) | 'Actualiza docs/validacion.md completando la matriz RQ-01..RQ-08 hacia R-01..R-08, la trazabilidad de INV-1..INV-8 hacia requirements.md, design.md y tasks.md, el registro de correcciones C-01..C-04 y el historial de uso de IA.' | Trazabilidad integral de punta a punta entre D0, especificacion, diseno, tareas y registro de correcciones aplicadas | No aplica; consolidacion de trazabilidad |
| D-08 | Kiro (Claude) | Auditoria integral de solo lectura del repositorio | 'Realiza una auditoria integral de solo lectura sobre todos los archivos del repositorio verificando idioma, snake_case en espanol, invariantes INV-1 a INV-8, cobertura EARS, diagramas Mermaid, tareas por capas, ADRs, bloques de validacion.md e integridad Markdown.' | Se valido la conformidad de los 42 items principales en los 12 archivos del repositorio (estructura, steering, requisitos, diseno, tareas, ADRs y trazabilidad) | Se descartaron OBS-01 (falso positivo sobre enlaces ADR en README.md que ya apuntaban a ADR-001-motor-bd.md y ADR-002-proveedor-ia.md) y OBS-02 (anadir NULL entre comillas en erDiagram de Mermaid, lo que rompe la sintaxis estandar en GitHub) |