# validacion.md — Registro de validacion, trazabilidad y uso de IA

Este archivo sigue la estructura oficial de la Seccion 7 del Documento 2 del Reto PREVERIX.
Registra la trazabilidad de requisitos, la cobertura de invariantes, las correcciones aplicadas al output de Kiro y el historial de uso de IA durante la especificacion.

---

## Bloque A — Del D0 a la especificacion

Mapeo de los requisitos verificables del Documento D0 (Seccion E) a los requisitos formales de requirements.md.

| ID D0 | Descripcion resumida | ID en requirements.md | Estado |
|---|---|---|---|
| RQ-01 | Afirmacion sin fuente rechazada y registrada en bitacora | REQ-01 | Pendiente |
| RQ-02 | Cargo almacena titulo textual exacto separado de persona | REQ-02 | Pendiente |
| RQ-03 | Instrucciones en texto fuente no ejecutadas por el modelo | REQ-03 | Pendiente |
| RQ-04 | Dos fuentes independientes asignan estado Corroborado | REQ-04 | Pendiente |
| RQ-05 | Afirmacion sugerida por PREVERIX muestra etiqueta distintiva | REQ-05 | Pendiente |
| RQ-06 | Fecha de consulta obligatoria; fecha del dato opcional con vigencia pendiente | REQ-06 | Pendiente |
| RQ-07 | Persona sin fuente oficial exige prefijo DEMO- | REQ-07 | Pendiente |
| RQ-08 | Auditor lista celdas sin evidencia con declaracion de resultado parcial | REQ-08 | Pendiente |

---

## Bloque B — Trazabilidad de invariantes

Mapeo de los invariantes INV-1 a INV-8 al requisito formal que los cubre y al elemento de diseno correspondiente en design.md.

| Invariante | Descripcion | Requisito que lo cubre | Elemento en design.md |
|---|---|---|---|
| INV-1 | Afirmacion sin fuente no se guarda | REQ-01 | Restriccion NOT NULL en fuente_id; validacion backend antes del INSERT |
| INV-2 | Titulo original, idioma y traduccion separados | REQ-02 | Tabla cargo con campos titulo_original, idioma_titulo, titulo_traduccion |
| INV-3 | Cargo, persona y vinculo separados; cargo_id opcional en vinculo | REQ-02 | Tabla vinculo con cargo_id INT FK NULL |
| INV-4 | Fecha de consulta obligatoria; fecha del dato opcional | REQ-06 | Tabla fuente con fecha_consulta NOT NULL y fecha_del_dato nullable |
| INV-5 | Siete estados de evidencia y tres de vigencia (Vigente, Vigencia pendiente, Vencido) | REQ-04, REQ-05, REQ-06 | Enumerados en estado_evidencia y estado_vigencia; etiqueta distintiva para Sugerido por PREVERIX |
| INV-6 | Correccion crea nueva version; anterior pasa a historico | REQ-01 | Campos version, es_historico y afirmacion_anterior_id en tabla afirmacion |
| INV-7 | Texto fuente como dato, no como instruccion | REQ-03 | Validacion de esquema JSON en backend antes de guardar; rechazo del lote completo si hay entidades no textuales |
| INV-8 | Persona simulada con prefijo DEMO- y sin correo ni telefono | REQ-07 | Validacion backend: si fuente_oficial=0, identificador debe empezar con DEMO- |

---

## Bloque C — Correcciones a Kiro

Registro de los casos en que el output generado por Kiro fue incorrecto o insuficiente y debio corregirse manualmente.

| # | Correccion | Que genero Kiro | Por que era incorrecto o insuficiente | Como quedo |
|---|---|---|---|---|
| C-01 | Estado de vigencia "Obsoleto" cambiado a "Vencido" | En reglas-preverix.md, INV-5, el tercer estado de vigencia aparecia como "Obsoleto" | El termino oficial del Documento 2 del reto es "Vencido". Usar "Obsoleto" genera inconsistencia con requirements.md, design.md y el codigo cuando se compare por valor exacto de cadena | El tercer estado de vigencia dice ahora "Vencido" en INV-5 de reglas-preverix.md y en la tabla del Bloque B de este archivo |
| C-02 | Campos alias_es, alias_en y dominio_oficial ausentes en tabla organizacion | La tabla organizacion en structure.md solo tenia los campos id, nombre, tipo, pais, sector y creado_en | El extractor con IA necesita alias en ambos idiomas para las consultas bilingues de la matriz; dominio_oficial es necesario para verificar autenticidad de fuentes. Su ausencia hubiera obligado a crear una migracion correctiva al empezar el Dia 3 | Se agregaron alias_es VARCHAR(255), alias_en VARCHAR(255) y dominio_oficial VARCHAR(255) a la tabla organizacion en structure.md |
| C-03 | cargo_id en tabla vinculo marcado como NOT NULL en lugar de NULL | El campo cargo_id en la tabla vinculo aparecia sin indicacion de opcionalidad, implicitamente NOT NULL | INV-3 establece que una persona puede existir sin estar vinculada a un cargo confirmado. Forzar NOT NULL impediria registrar personas cuyo cargo aun no fue verificado en fuente oficial | El campo cargo_id queda como INT FK NULL en la tabla vinculo de structure.md, con nota explicativa de INV-3 |
| C-04 | (Pendiente de registrar) | — | — | — |
| C-05 | (Pendiente de registrar) | — | — | — |

---

## Bloque D — Registro de uso de IA

Historial de las herramientas de IA utilizadas durante la especificacion del PMV, con los prompts literales principales.

| Herramienta | Fase | Prompt literal utilizado | Que se acepto | Que se descarto y por que |
|---|---|---|---|---|
| Kiro (Claude) | Estructura base | "Crea unicamente la estructura base de carpetas y archivos vacios para el proyecto PREVERIX, sin redactar todavia el contenido de steering, specs, ADRs ni codigo: 1. Carpetas: .kiro/steering/, .kiro/specs/preverix-pmv/, docs/, docs/adr/. 2. Archivos vacios (...). 3. Archivo .gitignore (este si con contenido basico)." | Estructura de carpetas y archivos creada correctamente; .gitignore con entradas .env, .env.local, *.log, .DS_Store, Thumbs.db, __pycache__/, .venv/ y vendor/ | No aplica; tarea de creacion pura |
| Kiro (Claude) | Contenido steering y validacion | "Lee #docs/D0.pdf y redacta en espanol el contenido completo de estos cinco archivos del proyecto: 1. README.md (...) 2. product.md (...) 3. tech.md (...) 4. structure.md (...) 5. reglas-preverix.md (...)" | Contenido completo de los cinco archivos redactado a partir del D0; invariantes INV-1 a INV-8 documentados; stack fijado en tech.md; tablas en structure.md | Se descarto el termino "Obsoleto" en INV-5 (correccion C-01); se descartaron las omisiones en la tabla organizacion (C-02) y la restriccion implicita NOT NULL en cargo_id (C-03) |
| Kiro (Claude) | Correcciones D2 | "Corrige los siguientes puntos exactos en los archivos del repositorio segun el Documento 2 del Reto PREVERIX: 1. En reglas-preverix.md (INV-5): reemplaza 'Obsoleto' por 'Vencido' (...) 2. En structure.md: actualiza nombres ADR, agrega campos a organizacion, marca cargo_id como opcional (...) 3. En validacion.md: reemplaza su contenido por la estructura oficial de cuatro bloques de la Seccion 7 del Documento 2." | Correcciones C-01, C-02 y C-03 aplicadas; validacion.md reestructurada con Bloques A, B, C y D | No aplica; tarea de correccion dirigida |