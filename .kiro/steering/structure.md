---
inclusion: always
---

# structure.md — Estructura del repositorio y convenciones de nombres

## Arbol de carpetas

Las carpetas src/, sql/, mcp_server/ y n8n/ corresponden a la construccion del Dia 3 y no existen todavia en el repositorio. Se listan aqui como referencia del diseno definitivo.

```
preverix-MesiasDaniel/
|-- README.md
|-- .gitignore
|-- docs/
|   |-- D0.pdf                          # Documento base del reto (Dia 1)
|   |-- validacion.md                   # Registro de validacion y pruebas de aceptacion
|   |-- adr/
|       |-- ADR-001-motor-bd.md         # Decision: motor de base de datos (MySQL)
|       |-- ADR-002-proveedor-ia.md     # Decision: proveedor de IA (Gemini)
|-- .kiro/
|   |-- steering/
|   |   |-- product.md                  # Contexto de producto
|   |   |-- tech.md                     # Stack tecnologico
|   |   |-- structure.md                # Este archivo
|   |   |-- reglas-preverix.md          # Reglas e invariantes del reto
|   |-- specs/
|       |-- preverix-pmv/
|           |-- requirements.md         # Requisitos del PMV
|           |-- design.md               # Diseno tecnico
|           |-- tasks.md                # Tareas de implementacion
|
|-- [DIA 3] src/                        # Codigo fuente PHP (construccion Dia 3)
|   |-- index.php
|   |-- config/
|   |   |-- db.php
|   |-- models/
|   |-- views/
|   |-- controllers/
|   |-- api/
|-- [DIA 3] sql/                        # Scripts SQL (construccion Dia 3)
|   |-- schema.sql
|   |-- datos_prueba.sql
|-- [DIA 3] mcp_server/                 # Servidor MCP Python (construccion Dia 3)
|   |-- server.py
|   |-- requirements.txt
|-- [DIA 3] n8n/                        # Flujos n8n (construccion Dia 3)
|   |-- flujo_agente_estratega.json
```

## Las 9 tablas minimas (snake_case en espanol)

Todas las tablas usan minusculas con guion bajo. Ningun nombre de tabla ni columna en ingles.

### organizacion
Representa al cliente objetivo (Minera Las Bambas) y a cualquier empresa relacionada.

| Campo | Tipo | Descripcion |
|---|---|---|
| id | INT PK AUTO | Identificador unico |
| nombre | VARCHAR(255) | Nombre oficial de la empresa |
| alias_es | VARCHAR(255) | Nombre corto o alias en espanol (ej. Las Bambas) |
| alias_en | VARCHAR(255) | Nombre corto o alias en ingles (ej. Las Bambas Mine) |
| dominio_oficial | VARCHAR(255) | Dominio web oficial (ej. lasbambas.com.pe) |
| tipo | VARCHAR(100) | Tipo: cliente_objetivo, subsidiaria, contratista |
| pais | VARCHAR(100) | Pais de operacion |
| sector | VARCHAR(100) | Sector: mineria, etc. |
| creado_en | DATETIME | Fecha de creacion del registro |

### cargo
Representa un puesto o funcion dentro de la organizacion. Se almacena separado de la persona.

| Campo | Tipo | Descripcion |
|---|---|---|
| id | INT PK AUTO | Identificador unico |
| organizacion_id | INT FK | Referencia a organizacion |
| titulo_original | VARCHAR(500) | Titulo textual exacto en idioma de la fuente |
| idioma_titulo | VARCHAR(20) | Idioma del titulo: es, en, etc. |
| titulo_traduccion | VARCHAR(500) | Traduccion al espanol (puede ser nulo) |
| familia_funcional | VARCHAR(100) | Compras, Contratos, Usuario_tecnico |
| nivel | VARCHAR(100) | Gerencia, Jefatura, Profesional |
| estado_evidencia | VARCHAR(50) | Ver INV-5 |
| estado_vigencia | VARCHAR(50) | Ver INV-5 |
| creado_en | DATETIME | Fecha de creacion del registro |

### persona
Representa un individuo. Solo se registra si aparece en fuente oficial del cliente.

| Campo | Tipo | Descripcion |
|---|---|---|
| id | INT PK AUTO | Identificador unico |
| identificador | VARCHAR(100) | Nombre o codigo; prefijo DEMO- si es simulada |
| es_simulada | TINYINT(1) | 1 si es persona de prueba (DEMO-) |
| fuente_oficial | TINYINT(1) | 1 si fue publicada en fuente oficial del cliente |
| creado_en | DATETIME | Fecha de creacion del registro |

### vinculo
Une una persona con un cargo. El campo cargo_id es opcional (NULL) para cubrir el caso de una persona conocida cuyo cargo aun no fue confirmado (INV-3). Almacena el tipo de autoridad como atributo explicito.

| Campo | Tipo | Descripcion |
|---|---|---|
| id | INT PK AUTO | Identificador unico |
| persona_id | INT FK | Referencia a persona (obligatorio) |
| cargo_id | INT FK NULL | Referencia a cargo (opcional; NULL si el cargo no fue confirmado) |
| tipo_autoridad | VARCHAR(50) | tecnica, compra, desconocido |
| fecha_inicio | DATE | Fecha de inicio del vinculo (puede ser nulo) |
| fecha_fin | DATE | Fecha de fin del vinculo (puede ser nulo) |
| creado_en | DATETIME | Fecha de creacion del registro |

### fuente
Representa el documento o enlace que respalda una afirmacion. Nunca puede estar vacia.

| Campo | Tipo | Descripcion |
|---|---|---|
| id | INT PK AUTO | Identificador unico |
| enlace_o_documento | TEXT | URL o nombre del documento |
| origen | VARCHAR(100) | oficial, tercero, republicacion |
| fecha_consulta | DATETIME NOT NULL | Fecha en que se consulto la fuente (obligatoria) |
| fecha_del_dato | DATE | Fecha de publicacion del dato (puede ser nulo) |
| creado_en | DATETIME | Fecha de creacion del registro |

### afirmacion
Un dato especifico extraido de una fuente. No se puede guardar sin fuente.

| Campo | Tipo | Descripcion |
|---|---|---|
| id | INT PK AUTO | Identificador unico |
| fuente_id | INT FK NOT NULL | Referencia a fuente (obligatoria) |
| contenido | TEXT | Texto del dato afirmado |
| estado_evidencia | VARCHAR(50) | Ver INV-5 |
| es_sugerida_por_preverix | TINYINT(1) | 1 si fue generada por inferencia del modelo |
| version | INT | Numero de version (empieza en 1) |
| es_historico | TINYINT(1) | 1 si fue reemplazada por una correccion |
| afirmacion_anterior_id | INT FK | Referencia a la version anterior (puede ser nulo) |
| creado_en | DATETIME | Fecha de creacion del registro |

### expediente
Agrupa el conjunto de trabajo para un cliente objetivo y una ruta.

| Campo | Tipo | Descripcion |
|---|---|---|
| id | INT PK AUTO | Identificador unico |
| organizacion_id | INT FK | Referencia al cliente objetivo |
| ruta_activa | VARCHAR(10) | R00 o R01 |
| objetivo | TEXT | Descripcion del objetivo del expediente |
| modo | VARCHAR(50) | desde_cero, continuacion |
| profundidad | VARCHAR(50) | estandar, profunda |
| formato_entrega | VARCHAR(100) | web, pdf, markdown |
| creado_en | DATETIME | Fecha de creacion del registro |

### celda_matriz
Representa una de las 9 celdas de la matriz de investigacion (3 familias x 3 niveles).

| Campo | Tipo | Descripcion |
|---|---|---|
| id | INT PK AUTO | Identificador unico |
| expediente_id | INT FK | Referencia al expediente |
| familia_funcional | VARCHAR(100) | Compras, Contratos, Usuario_tecnico |
| nivel | VARCHAR(100) | Gerencia, Jefatura, Profesional |
| prioridad | VARCHAR(20) | critica, alta, media, baja |
| cubierta | TINYINT(1) | 1 si tiene al menos un cargo vigente con fuente oficial |
| creado_en | DATETIME | Fecha de creacion del registro |

### accion
Pasos del plan de accion R01 generados por el Agente estratega.

| Campo | Tipo | Descripcion |
|---|---|---|
| id | INT PK AUTO | Identificador unico |
| expediente_id | INT FK | Referencia al expediente |
| descripcion | TEXT | Descripcion del paso de accion |
| orden | INT | Numero de orden en el plan |
| estado | VARCHAR(50) | pendiente, en_progreso, completado |
| creado_en | DATETIME | Fecha de creacion del registro |

## Convenciones de nombres

- Tablas y columnas: **snake_case en espanol** (ej. fecha_consulta, estado_evidencia).
- Archivos PHP: snake_case (ej. base_evidencias.php).
- Archivos SQL: snake_case (ej. schema.sql).
- Variables PHP: camelCase en espanol (ej. estadoVigencia).
- Constantes PHP: MAYUSCULAS con guion bajo (ej. ESTADO_CONFIRMADO).
- Nunca usar nombres de columnas en ingles en la base de datos.
- ADRs: nombre de archivo con formato ADR-NNN-tema-en-kebab.md (ej. ADR-001-motor-bd.md).
