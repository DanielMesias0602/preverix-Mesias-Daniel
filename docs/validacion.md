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
| D-01 | Kiro (Claude) | Estructura base del repositorio | 'Crea unicamente la estructura base de carpetas y archivos vacios para el proyecto PREVERIX, sin redactar todavia el contenido de steering, specs, ADRs ni codigo: 1. Carpetas: .kiro/steering/, .kiro/specs/preverix-pmv/, docs/, docs/adr/. 2. Archivos vacios: README.md, .kiro/steering/product.md, tech.md, structure.md, reglas-preverix.md, docs/validacion.md. 3. Archivo .gitignore (este si con contenido basico) con .env, .env.local, *.log, .DS_Store, Thumbs.db, __pycache__/, .venv/ y vendor/.' | Estructura de carpetas creada correctamente; .gitignore con todas las entradas solicitadas | No aplica; tarea de creacion pura sin contenido |
| D-02 | Kiro (Claude) | Contenido inicial de steering y validacion.md | 'Lee #docs/D0.pdf y redacta en espanol el contenido completo de estos cinco archivos del proyecto: 1. README.md (equipo, descripcion PMV en 5 lineas, tabla de enlaces). 2. product.md (que es PREVERIX, usuario, rutas R00/R01, 6 componentes, fuera de alcance). 3. tech.md (stack obligatorio PHP+MySQL+XAMPP+HTML/CSS/JS+Gemini+MCP Python+n8n+GitHub+Mermaid, prohibiciones). 4. structure.md (arbol de carpetas, 9 tablas minimas con campos). 5. reglas-preverix.md (reglas no negociables, Ley N 29733, invariantes INV-1 a INV-8).' | Contenido completo de los cinco archivos redactado a partir del D0; invariantes INV-1 a INV-8 documentados; stack fijado; tablas en structure.md | Se descarto 'Obsoleto' en INV-5 (C-01); se descartaron los campos faltantes en organizacion (C-02); se descarto la restriccion implicita NOT NULL en cargo_id de vinculo (C-03) |
| D-03 | Kiro (Claude) | Correcciones al steering y estructura de validacion.md | 'Corrige los siguientes puntos exactos: 1. En reglas-preverix.md INV-5: reemplaza Obsoleto por Vencido. 2. En structure.md: actualiza nombres ADR a ADR-NNN-tema.md, agrega alias_es/alias_en/dominio_oficial a organizacion, marca cargo_id como INT FK NULL en vinculo, agrega nota Dia 3 para src/ sql/ mcp_server/ n8n/. 3. En validacion.md: reemplaza su contenido por la estructura oficial de cuatro bloques de la Seccion 7 del Documento 2.' | Correcciones C-01, C-02 y C-03 aplicadas; validacion.md reestructurada con Bloques A, B, C y D | No aplica; tarea de correccion dirigida |
| D-04 | Kiro (Claude) | Generacion de requirements.md | 'Crea la especificacion preverix-pmv siguiendo los archivos de steering. Requisitos de partida R-01 a R-08 (texto literal de cada uno). Agrega al menos 4 requisitos adicionales R-09 a R-12 para cubrir los seis componentes del PMV (minimo 2 por componente) e incorpora explicitamente INV-6. Los ocho invariantes de reglas-preverix.md son obligatorios: cada uno cubierto por al menos un criterio EARS en espanol.' | R-01 a R-12 en notacion EARS con criterios de aceptacion comprobables; tabla de cobertura INV-1 a INV-8; secciones de usuarios, alcance, RNF y exclusiones explicitas | Se descarto la ausencia de R-13 a R-16 (C-04); se descarto la logica incorrecta de R-06 que contradecia el D0 |
| D-05 | Kiro (Claude) | Correccion de requirements.md y structure.md | 'Ajusta requirements.md: 1. En R-06: ajusta la regla de vigencia para que coincida con el D0 (Vigente si fecha_del_dato dentro de 12 meses; Vigencia pendiente si nula o >12 meses sin caducidad explicita; Vencido si reemplazado o supera caducidad explicita). 2. En Seccion 4: agrega R-13 (C1 ficha monocliente), R-14 (C3 directorio tabular 3x3), R-15 (C5 lista de vacios y cubierta), R-16 (C6 acciones via PHP). 3. En structure.md: cierra el bloque del arbol con triple backtick en lugar de backtick simple.' | R-06 corregida con logica alineada al D0; R-13 a R-16 incorporados; Seccion 5b de cobertura por componente agregada; triple backtick en structure.md | No aplica; tarea de correccion dirigida |
| D-06 | Kiro (Claude) | Actualizacion de validacion.md (Bloques A y B con IDs correctos, C-04, Bloque D) | 'Actualiza validacion.md: 1. Bloque A: cambia REQ-01..REQ-08 a R-01..R-08 y marca estado como Especificado en requirements.md. 2. Bloque B: cambia REQ-01..REQ-08 a R-01..R-08 e incluye R-09 en INV-6, R-11 en INV-7 y R-12 en INV-8. 3. Bloque C: registra C-04 (requisitos faltantes para cubrir minimo 2 por componente y regla de vigencia >12 meses en R-06). 4. Bloque D: agrega filas de generacion y correccion de requirements.md.' | Bloques A, B, C y D actualizados con IDs correctos; C-04 registrada; prompts de D-04 y D-05 incluidos | No aplica; tarea de actualizacion dirigida |
| D-07 | Kiro (Claude) | Generacion de design.md | 'Genera design.md en espanol con cuatro bloques: 5.1 Arquitectura (C4 N1 Contexto y C4 N2 Contenedores en Mermaid), 5.2 Modelo de datos (erDiagram Mermaid y diccionario de 10 tablas con bitacora_rechazo; en accion incluir responsable/fecha_programada/canal/estados; en afirmacion incluir sujeto/atributo/valor), 5.3 Contratos de los 3 componentes de IA (Extractor/Auditor/Agente estratega con JSONs realistas del caso Las Bambas FRP/PRFV), 5.4 Pantallas del PMV (tabla de 6 pantallas con proposito y requisitos R-01..R-16).' | Cuatro bloques completos con diagramas Mermaid; JSONs realistas del caso Las Bambas; tabla de pantallas con todos los requisitos cubiertos | No aplica; tarea de creacion completa |
| D-08 | Kiro (Claude) | Generacion de tasks.md, ADR-001, ADR-002 y actualizacion de structure.md (Dia 2) | 'Genera: 1. tasks.md con 7 capas tecnicas (DDL MySQL, Modelos PHP, Endpoints+Extractor, Auditor+Bitacora, Vistas HTML/CSS/JS, Servidor MCP Python+n8n, Pruebas RQ-01..RQ-08); cada tarea con archivos, requisitos, invariantes y verificacion. 2. ADR-001-motor-bd.md (MySQL vs PostgreSQL/SQLite/MongoDB). 3. ADR-002-proveedor-ia.md (Gemini+esquema vs alternativas, respecto a INV-1 e INV-7). 4. En structure.md: elimina nota y lineas [DIA 3] para que el arbol muestre solo la estructura exacta del Dia 2.' | tasks.md con 31 tareas T-01..T-31; ADR-001 y ADR-002 con contexto/alternativas/decision/consecuencias; structure.md con arbol exacto del Dia 2 | No aplica; tarea de creacion dirigida |
| D-09 | Kiro (Claude) | Cierre y consolidacion de validacion.md | 'Actualiza validacion.md dejando completos los cuatro bloques oficiales de la Seccion 7: Bloque A con 8 filas marcadas Especificado; Bloque B con INV-1..INV-8 referenciando IDs de requirements.md, elementos de design.md y tareas de tasks.md; Bloque C con C-01..C-04 reales (sin C-05 vacia); Bloque D con todas las interacciones D-01..D-09 con prompts literales.' | validacion.md final con los cuatro bloques completos, trazabilidad cruzada entre D0/requirements/design/tasks y registro completo de uso de IA | No aplica; tarea de consolidacion final |

