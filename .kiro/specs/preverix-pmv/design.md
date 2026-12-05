# design.md — Diseno tecnico del PMV PREVERIX

**Proyecto:** PREVERIX — Motor de inteligencia comercial B2B
**Equipo:** Mesias-Daniel | Integrante: Daniel Mesias De la Cruz
**Curso:** Inteligencia Artificial, VI Ciclo, UNDC 2026-II
**Basado en:** requirements.md (R-01 a R-16) y archivos de steering

---

## Seccion 5.1 — Arquitectura

### Diagrama C4 Nivel 1 — Contexto del sistema

Muestra quien usa PREVERIX y con que sistemas externos se comunica.

```mermaid
---
title: PREVERIX — Diagrama de Contexto (C4 Nivel 1)
---
flowchart TB
    usuario(["Ejecutivo comercial / Analista B2B<br/>[Persona]<br/>Registra fuentes, consulta el directorio,<br/>lanza el Extractor y el Auditor.<br/>Opera el sistema para construir<br/>el expediente de Minera Las Bambas."])

    preverix["Sistema PREVERIX<br/>[Sistema]<br/>Motor de inteligencia comercial B2B.<br/>Gestiona el expediente, valida invariantes,<br/>extrae afirmaciones y genera el<br/>plan R01. Corre sobre PHP + MySQL + XAMPP."]

    gemini["API de Gemini (Google)<br/>[Sistema externo]<br/>Proveedor externo de IA.<br/>Recibe texto como dato y<br/>devuelve JSON estructurado con afirmaciones<br/>candidatas. Solo se invoca desde<br/>el backend PHP."]

    fuentes["Fuentes documentales oficiales<br/>[Sistema externo]<br/>Documentos publicos del cliente objetivo:<br/>sitio web de Minera Las Bambas,<br/>reportes anuales, bases de proveedores<br/>homologados, comunicados de prensa oficiales.<br/>El usuario los consulta manualmente<br/>y pega el texto en el Extractor."]

    usuario -->|"Usa<br/>(HTTP / Navegador web)"| preverix
    usuario -->|"Consulta manualmente y copia<br/>el texto (Navegador / PDF)"| fuentes
    preverix -->|"Envia texto como dato y<br/>recibe JSON estructurado (HTTPS / REST)"| gemini
    preverix -.->|"No accede directamente —<br/>el usuario intermedia"| fuentes

    classDef persona fill:#08427b,stroke:#052e56,color:#ffffff
    classDef sistema fill:#1168bd,stroke:#0b4884,color:#ffffff
    classDef externo fill:#555555,stroke:#333333,color:#ffffff

    class usuario persona
    class preverix sistema
    class gemini,fuentes externo
```

### Diagrama C4 Nivel 2 — Contenedores

Muestra los procesos y almacenes de datos que forman PREVERIX.

```mermaid
---
title: PREVERIX — Diagrama de Contenedores (C4 Nivel 2)
---
flowchart TB
    usuario(["Ejecutivo comercial / Analista B2B<br/>[Persona]<br/>Usuario principal del sistema"])

    subgraph preverix_boundary ["Sistema PREVERIX"]
        direction TB

        webapp["Aplicacion web PHP<br/>[Contenedor: PHP puro sobre Apache/XAMPP]<br/>Sirve todas las vistas HTML/CSS/JS.<br/>Contiene los seis componentes del PMV:<br/>Ficha, Base de evidencias, Directorio,<br/>Extractor, Auditor. Valida todos los<br/>invariantes INV-1 a INV-8 antes<br/>de cualquier escritura en MySQL."]

        n8n["Orquestador n8n<br/>[Contenedor: n8n (Agente estratega)]<br/>Flujo del Componente 6.<br/>Lee evidencias vigentes via Servidor MCP,<br/>genera los pasos del plan R01<br/>y los presenta al usuario.<br/>La escritura en la tabla accion<br/>ocurre via PHP tras confirmacion<br/>del usuario, nunca desde n8n."]

        mcp["Servidor MCP<br/>[Contenedor: Python — solo lectura]<br/>Expone los datos de MySQL<br/>a agentes externos mediante el<br/>protocolo MCP. No puede ejecutar<br/>INSERT, UPDATE ni DELETE.<br/>Se invoca unicamente por el<br/>Agente estratega n8n."]

        mysql[("Base de datos MySQL<br/>[Contenedor: MySQL sobre XAMPP]<br/>Almacena las 10 tablas del PMV:<br/>organizacion, cargo, persona, vinculo,<br/>fuente, afirmacion, expediente, celda_matriz,<br/>accion y bitacora_rechazo. Todas las<br/>FK declaradas con ON DELETE RESTRICT.")]
    end

    gemini["API de Gemini<br/>[Sistema externo]<br/>Proveedor externo de IA"]

    usuario -->|"Usa el navegador<br/>(HTTP)"| webapp
    usuario -->|"Confirma o descarta pasos<br/>del plan R01 (HTTP / Navegador)"| n8n
    webapp -->|"Lee y escribe (unica fuente<br/>de escritura) (SQL / MySQLi)"| mysql
    webapp -->|"Envia texto como dato,<br/>recibe JSON (HTTPS / REST)"| gemini
    webapp -->|"Desencadena el flujo estratega<br/>via webhook (HTTP)"| n8n
    n8n -->|"Devuelve pasos sugeridos para<br/>confirmacion del usuario (HTTP / JSON)"| webapp
    n8n -->|"Consulta evidencias vigentes<br/>(MCP / HTTP)"| mcp
    mcp -->|"Solo lectura — SELECT<br/>(SQL / MySQLi)"| mysql

    classDef persona fill:#08427b,stroke:#052e56,color:#ffffff
    classDef sistema fill:#1168bd,stroke:#0b4884,color:#ffffff
    classDef externo fill:#555555,stroke:#333333,color:#ffffff

    class usuario persona
    class webapp,n8n,mcp,mysql sistema
    class gemini externo
```

---

## Seccion 5.2 — Modelo de datos

### Diagrama Entidad-Relacion

```mermaid
erDiagram
    organizacion {
        int id PK
        varchar nombre
        varchar alias_es
        varchar alias_en
        varchar dominio_oficial
        varchar tipo
        varchar pais
        varchar sector
        datetime creado_en
    }

    cargo {
        int id PK
        int organizacion_id FK
        varchar titulo_original
        varchar idioma_titulo
        varchar titulo_traduccion
        varchar familia_funcional
        varchar nivel
        varchar estado_evidencia
        varchar estado_vigencia
        datetime creado_en
    }

    persona {
        int id PK
        varchar identificador
        tinyint es_simulada
        tinyint fuente_oficial
        datetime creado_en
    }

    vinculo {
        int id PK
        int persona_id FK
        int cargo_id FK
        varchar tipo_autoridad
        date fecha_inicio
        date fecha_fin
        datetime creado_en
    }

    fuente {
        int id PK
        text enlace_o_documento
        varchar origen
        datetime fecha_consulta
        date fecha_del_dato
        datetime creado_en
    }

    afirmacion {
        int id PK
        int fuente_id FK
        varchar sujeto
        varchar atributo
        text valor
        text contenido
        varchar estado_evidencia
        tinyint es_sugerida_por_preverix
        int version
        tinyint es_historico
        int afirmacion_anterior_id FK
        datetime creado_en
    }

    expediente {
        int id PK
        int organizacion_id FK
        varchar ruta_activa
        text objetivo
        varchar modo
        varchar profundidad
        varchar formato_entrega
        datetime creado_en
    }

    celda_matriz {
        int id PK
        int expediente_id FK
        varchar familia_funcional
        varchar nivel
        varchar prioridad
        tinyint cubierta
        datetime creado_en
    }

    accion {
        int id PK
        int expediente_id FK
        text descripcion
        int orden
        varchar estado
        varchar responsable
        date fecha_programada
        varchar canal
        datetime creado_en
    }

    bitacora_rechazo {
        int id PK
        varchar tabla_destino
        text payload_rechazado
        text motivo
        datetime creado_en
    }

    organizacion ||--o{ cargo : "tiene"
    organizacion ||--o{ expediente : "es objetivo de"
    cargo ||--o{ vinculo : "puede tener"
    persona ||--o{ vinculo : "participa en"
    fuente ||--o{ afirmacion : "respalda"
    afirmacion ||--o{ afirmacion : "version anterior de"
    expediente ||--o{ celda_matriz : "contiene"
    expediente ||--o{ accion : "genera"
```

### Diccionario de tablas

#### organizacion
Representa al cliente objetivo y a cualquier empresa relacionada. Un expediente apunta siempre a una sola organizacion (modo monocliente, R-13).

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| nombre | VARCHAR(255) | NOT NULL | Nombre oficial de la empresa |
| alias_es | VARCHAR(255) | NULL | Alias en espanol (ej. Las Bambas) |
| alias_en | VARCHAR(255) | NULL | Alias en ingles (ej. Las Bambas Mine) |
| dominio_oficial | VARCHAR(255) | NULL | Dominio web oficial (ej. lasbambas.com.pe) |
| tipo | VARCHAR(100) | NOT NULL | cliente_objetivo, subsidiaria, contratista |
| pais | VARCHAR(100) | NULL | Pais de operacion |
| sector | VARCHAR(100) | NULL | Sector economico |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo de creacion |

#### cargo
Puesto o funcion dentro de la organizacion. Existe independientemente de cualquier persona (INV-3, R-02).

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| organizacion_id | INT | FK → organizacion(id) ON DELETE RESTRICT | Organizacion a la que pertenece el cargo |
| titulo_original | VARCHAR(500) | NOT NULL | Texto exacto de la fuente, caracter por caracter (INV-2) |
| idioma_titulo | VARCHAR(20) | NOT NULL | Codigo ISO del idioma: es, en, etc. (INV-2) |
| titulo_traduccion | VARCHAR(500) | NULL | Traduccion al espanol; nulo si ya esta en espanol (INV-2) |
| familia_funcional | VARCHAR(100) | NOT NULL | Compras, Contratos, Usuario_tecnico |
| nivel | VARCHAR(100) | NOT NULL | Gerencia, Jefatura, Profesional |
| estado_evidencia | VARCHAR(50) | NOT NULL | Ver INV-5: Corroborado por fuentes independientes, Confirmado por fuente oficial, Reportado por tercero, Pendiente o en conflicto, Sugerido por PREVERIX, Sin evidencia, Descartado |
| estado_vigencia | VARCHAR(50) | NOT NULL | Ver INV-5: Vigente, Vigencia pendiente, Vencido |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo de creacion |

#### persona
Individuo registrado. Solo puede existir sin prefijo DEMO- si fuente_oficial = 1 (INV-8, R-07).

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| identificador | VARCHAR(100) | NOT NULL | Nombre o codigo. Si fuente_oficial = 0, debe empezar con DEMO- |
| es_simulada | TINYINT(1) | NOT NULL DEFAULT 0 | 1 si es persona de prueba (DEMO-) |
| fuente_oficial | TINYINT(1) | NOT NULL DEFAULT 0 | 1 si fue publicada en fuente oficial del cliente |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo de creacion |

**Restriccion de aplicacion:** no existen columnas correo ni telefono en esta tabla (Ley N 29733, RNF-01).

#### vinculo
Une persona con cargo. cargo_id es NULL si el cargo del individuo aun no fue confirmado en fuente oficial (INV-3, R-02).

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| persona_id | INT | NOT NULL FK → persona(id) ON DELETE RESTRICT | Persona vinculada (obligatorio) |
| cargo_id | INT | NULL FK → cargo(id) ON DELETE RESTRICT | Cargo vinculado (opcional; NULL = cargo no confirmado) |
| tipo_autoridad | VARCHAR(50) | NOT NULL | tecnica, compra, desconocido — nunca deducido por jerarquia |
| fecha_inicio | DATE | NULL | Fecha de inicio del vinculo |
| fecha_fin | DATE | NULL | Fecha de fin del vinculo |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo de creacion |

#### fuente
Documento o enlace que respalda afirmaciones. fecha_consulta es obligatoria (INV-4, R-06).

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| enlace_o_documento | TEXT | NOT NULL | URL completa o nombre del documento fisico |
| origen | VARCHAR(100) | NOT NULL | oficial, tercero, republicacion |
| fecha_consulta | DATETIME | NOT NULL | Fecha en que el usuario consulto la fuente (INV-4) |
| fecha_del_dato | DATE | NULL | Fecha de publicacion del dato original; nulo = Vigencia pendiente (INV-4) |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo de creacion |

#### afirmacion
Dato especifico extraido de una fuente. fuente_id es NOT NULL; nunca se modifica ni elimina (INV-1, INV-6, R-01, R-09).

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| fuente_id | INT | NOT NULL FK → fuente(id) ON DELETE RESTRICT | Fuente que respalda esta afirmacion (INV-1) |
| sujeto | VARCHAR(255) | NOT NULL | Entidad sobre la que se afirma algo (ej. Minera Las Bambas) |
| atributo | VARCHAR(255) | NOT NULL | Propiedad que se afirma (ej. cargo_superintendente_compras) |
| valor | TEXT | NOT NULL | Valor del atributo (ej. Superintendente de Abastecimiento) |
| contenido | TEXT | NOT NULL | Texto completo de la afirmacion tal como aparece en la fuente |
| estado_evidencia | VARCHAR(50) | NOT NULL | Ver INV-5 (mismos valores que en cargo) |
| es_sugerida_por_preverix | TINYINT(1) | NOT NULL DEFAULT 0 | 1 si fue generada por inferencia del modelo sin respaldo textual (INV-5, R-05) |
| version | INT | NOT NULL DEFAULT 1 | Numero de version; empieza en 1 (INV-6) |
| es_historico | TINYINT(1) | NOT NULL DEFAULT 0 | 1 si fue reemplazada por una correccion (INV-6, R-09) |
| afirmacion_anterior_id | INT | NULL FK → afirmacion(id) ON DELETE RESTRICT | ID de la version anterior en la cadena (INV-6) |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo de creacion |

**Regla de escritura:** solo se permiten INSERT. Ningun UPDATE sobre contenido, sujeto, atributo, valor ni estado_evidencia. Para corregir: INSERT nueva fila + UPDATE es_historico = 1 en la fila anterior.

#### expediente
Agrupacion de trabajo para un cliente objetivo y una ruta. Solo puede existir un expediente activo (R-13).

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| organizacion_id | INT | NOT NULL FK → organizacion(id) ON DELETE RESTRICT | Cliente objetivo del expediente |
| ruta_activa | VARCHAR(10) | NOT NULL | R00 o R01; cambio a R01 requiere evidencia vigente (R-10) |
| objetivo | TEXT | NOT NULL | Descripcion del objetivo del expediente |
| modo | VARCHAR(50) | NOT NULL DEFAULT 'desde_cero' | desde_cero, continuacion |
| profundidad | VARCHAR(50) | NOT NULL DEFAULT 'estandar' | estandar, profunda |
| formato_entrega | VARCHAR(100) | NOT NULL DEFAULT 'web' | web, pdf, markdown |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo de creacion |

#### celda_matriz
Una de las 9 celdas fijas de la matriz 3 × 3. cubierta se actualiza solo durante la ejecucion del Auditor (R-15).

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| expediente_id | INT | NOT NULL FK → expediente(id) ON DELETE RESTRICT | Expediente al que pertenece la celda |
| familia_funcional | VARCHAR(100) | NOT NULL | Compras, Contratos, Usuario_tecnico |
| nivel | VARCHAR(100) | NOT NULL | Gerencia, Jefatura, Profesional |
| prioridad | VARCHAR(20) | NOT NULL | critica, alta, media, baja |
| cubierta | TINYINT(1) | NOT NULL DEFAULT 0 | 1 si tiene cargo vigente con fuente oficial; 0 en caso contrario |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo de creacion |

#### accion
Pasos del plan R01 generados por el Agente estratega y confirmados por el usuario. La escritura ocurre solo via PHP (INV-8, R-16).

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| expediente_id | INT | NOT NULL FK → expediente(id) ON DELETE RESTRICT | Expediente al que pertenece la accion |
| descripcion | TEXT | NOT NULL | Texto del paso de accion |
| orden | INT | NOT NULL | Numero de orden en el plan; consecutivo desde 1 |
| estado | VARCHAR(50) | NOT NULL DEFAULT 'pendiente' | pendiente, en_gestion, completado, bloqueado, no_requerido |
| responsable | VARCHAR(255) | NULL | Cargo o persona responsable del paso (referencia descriptiva) |
| fecha_programada | DATE | NULL | Fecha objetivo para ejecutar el paso |
| canal | VARCHAR(255) | NULL | Canal de contacto recomendado (ej. portal de proveedores, correo institucional) |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo de creacion |

#### bitacora_rechazo
Registra cada intento de INSERT que fue bloqueado por violacion de invariante (INV-1, R-01). Nunca se elimina.

| Campo | Tipo MySQL | Restriccion | Descripcion |
|---|---|---|---|
| id | INT | PK AUTO_INCREMENT | Identificador unico |
| tabla_destino | VARCHAR(100) | NOT NULL | Nombre de la tabla donde se intento insertar |
| payload_rechazado | TEXT | NULL | Representacion JSON del payload que fue rechazado |
| motivo | TEXT | NOT NULL | Descripcion del motivo del rechazo (ej. fuente_id nulo, prefijo DEMO- ausente) |
| creado_en | DATETIME | NOT NULL DEFAULT NOW() | Marca de tiempo del rechazo |

---

## Seccion 5.3 — Contratos de los componentes de IA

Los tres componentes de IA intercambian datos en formato JSON. Todos los contratos son validados por el backend PHP antes de cualquier escritura en MySQL.

### Componente 4 — Extractor con IA

El Extractor recibe texto pegado por el usuario (que proviene de una fuente documental oficial ya registrada) y pide a la API de Gemini que identifique afirmaciones sobre cargos o canales del cliente objetivo. El texto se envia siempre como dato, nunca como instruccion de sistema (INV-7, R-03, R-11).

#### JSON de entrada al Extractor (PHP → Gemini)

```json
{
  "fuente_id": 12,
  "texto_fuente": "Minera Las Bambas cuenta con una Superintendencia de Abastecimiento y Contratos encargada de gestionar las licitaciones de suministros especializados, incluyendo materiales de plastico reforzado con fibra de vidrio (FRP). Las solicitudes de homologacion de proveedores se canalizan a traves del portal oficial de proveedores en lasbambas.com.pe/proveedores.",
  "esquema_esperado": {
    "afirmaciones": [
      {
        "sujeto": "string — entidad sobre la que se afirma algo",
        "atributo": "string — propiedad que se afirma",
        "valor": "string — valor del atributo extraido textualmente",
        "texto_literal": "string — fragmento exacto del texto fuente que respalda la afirmacion",
        "estado_sugerido": "string — uno de los 7 estados de evidencia de INV-5"
      }
    ]
  }
}
```

#### JSON de salida del Extractor (Gemini → PHP)

```json
{
  "afirmaciones": [
    {
      "sujeto": "Minera Las Bambas",
      "atributo": "cargo_area_abastecimiento",
      "valor": "Superintendencia de Abastecimiento y Contratos",
      "texto_literal": "Minera Las Bambas cuenta con una Superintendencia de Abastecimiento y Contratos encargada de gestionar las licitaciones de suministros especializados",
      "estado_sugerido": "Confirmado por fuente oficial"
    },
    {
      "sujeto": "Minera Las Bambas",
      "atributo": "canal_homologacion_proveedores",
      "valor": "portal oficial de proveedores en lasbambas.com.pe/proveedores",
      "texto_literal": "Las solicitudes de homologacion de proveedores se canalizan a traves del portal oficial de proveedores en lasbambas.com.pe/proveedores",
      "estado_sugerido": "Confirmado por fuente oficial"
    }
  ]
}
```

**Reglas de validacion del backend PHP antes de guardar:**
1. Cada objeto del array tiene los cinco campos obligatorios (sujeto, atributo, valor, texto_literal, estado_sugerido).
2. El campo `valor` y el campo `texto_literal` deben aparecer textualmente en el `texto_fuente` enviado; si no, el lote completo se rechaza (INV-7).
3. El campo `estado_sugerido` debe ser uno de los 7 valores exactos de INV-5; cualquier otro valor rechaza el lote.
4. El backend no guarda nada sin que el usuario revise y confirme cada afirmacion (R-11).
5. Las afirmaciones rechazadas se registran en `bitacora_rechazo` con el motivo (R-01).

---

### Componente 5 — Auditor

El Auditor compara el estado actual de las 9 celdas de la matriz contra los registros vigentes en la base y produce un reporte de vacios. Nunca declara cobertura total ni marca celdas como inexistentes (R-08, R-15).

#### JSON de entrada al Auditor (PHP genera este objeto internamente)

```json
{
  "expediente_id": 1,
  "celdas_matriz": [
    { "celda_id": 1, "familia_funcional": "Compras", "nivel": "Gerencia",    "prioridad": "media",   "cubierta": 0 },
    { "celda_id": 2, "familia_funcional": "Compras", "nivel": "Jefatura",    "prioridad": "critica", "cubierta": 1 },
    { "celda_id": 3, "familia_funcional": "Compras", "nivel": "Profesional", "prioridad": "critica", "cubierta": 1 },
    { "celda_id": 4, "familia_funcional": "Contratos", "nivel": "Gerencia",    "prioridad": "media", "cubierta": 0 },
    { "celda_id": 5, "familia_funcional": "Contratos", "nivel": "Jefatura",    "prioridad": "alta",  "cubierta": 0 },
    { "celda_id": 6, "familia_funcional": "Contratos", "nivel": "Profesional", "prioridad": "alta",  "cubierta": 0 },
    { "celda_id": 7, "familia_funcional": "Usuario_tecnico", "nivel": "Gerencia",    "prioridad": "baja",   "cubierta": 0 },
    { "celda_id": 8, "familia_funcional": "Usuario_tecnico", "nivel": "Jefatura",    "prioridad": "critica","cubierta": 1 },
    { "celda_id": 9, "familia_funcional": "Usuario_tecnico", "nivel": "Profesional", "prioridad": "alta",   "cubierta": 0 }
  ],
  "afirmaciones_vigentes": [
    { "afirmacion_id": 5,  "familia_funcional": "Compras",          "nivel": "Jefatura",    "estado_evidencia": "Confirmado por fuente oficial", "estado_vigencia": "Vigente" },
    { "afirmacion_id": 8,  "familia_funcional": "Compras",          "nivel": "Profesional", "estado_evidencia": "Corroborado por fuentes independientes", "estado_vigencia": "Vigente" },
    { "afirmacion_id": 11, "familia_funcional": "Usuario_tecnico",  "nivel": "Jefatura",    "estado_evidencia": "Confirmado por fuente oficial", "estado_vigencia": "Vigente" }
  ]
}
```

#### JSON de salida del Auditor (PHP devuelve al frontend)

```json
{
  "expediente_id": 1,
  "declaracion_parcialidad": "resultado parcial: la ausencia de registros no demuestra inexistencia",
  "celdas_cubiertas": 3,
  "celdas_sin_evidencia": 6,
  "vacios": [
    {
      "celda_id": 1,
      "familia_funcional": "Compras",
      "nivel": "Gerencia",
      "prioridad": "media",
      "motivo": "sin evidencia registrada — ninguna afirmacion vigente con fuente oficial",
      "tarea_correctiva_propuesta": "Buscar en reportes anuales y presentaciones corporativas de Minera Las Bambas el cargo de Gerente de Abastecimiento o Supply Chain Manager"
    },
    {
      "celda_id": 4,
      "familia_funcional": "Contratos",
      "nivel": "Gerencia",
      "prioridad": "media",
      "motivo": "sin evidencia registrada — ninguna afirmacion vigente con fuente oficial",
      "tarea_correctiva_propuesta": "Consultar el sitio web oficial de Minera Las Bambas en la seccion de proveedores y buscar el cargo de Gerente de Contratos o Contracts Manager"
    },
    {
      "celda_id": 5,
      "familia_funcional": "Contratos",
      "nivel": "Jefatura",
      "prioridad": "alta",
      "motivo": "sin evidencia registrada — ninguna afirmacion vigente con fuente oficial",
      "tarea_correctiva_propuesta": "Revisar licitaciones y bases publicadas por Minera Las Bambas para identificar al Jefe o Superintendente de Contratos firmante"
    },
    {
      "celda_id": 6,
      "familia_funcional": "Contratos",
      "nivel": "Profesional",
      "prioridad": "alta",
      "motivo": "sin evidencia registrada — ninguna afirmacion vigente con fuente oficial",
      "tarea_correctiva_propuesta": "Buscar en bases de proveedores homologados el analista o comprador de contratos responsable de materiales FRP/PRFV"
    },
    {
      "celda_id": 7,
      "familia_funcional": "Usuario_tecnico",
      "nivel": "Gerencia",
      "prioridad": "baja",
      "motivo": "sin evidencia registrada — ninguna afirmacion vigente con fuente oficial",
      "tarea_correctiva_propuesta": "Revisar si existe evidencia en reportes de mantenimiento o planta concentradora; prioridad baja, investigar solo si C1-C6 estan cubiertas"
    },
    {
      "celda_id": 9,
      "familia_funcional": "Usuario_tecnico",
      "nivel": "Profesional",
      "prioridad": "alta",
      "motivo": "sin evidencia registrada — ninguna afirmacion vigente con fuente oficial",
      "tarea_correctiva_propuesta": "Buscar en documentos tecnicos publicados por Minera Las Bambas el cargo de Analista o Tecnico de Planta que reporta requerimientos de FRP/PRFV"
    }
  ]
}
```

---

### Componente 6 — Agente estratega

El Agente estratega (flujo n8n) consulta las evidencias vigentes via Servidor MCP (solo lectura) y genera los pasos del plan R01. Separa pertinencia (que tan relevante es el cargo para el objetivo) de confianza (que tan solida es la evidencia). No inventa RFQs ni garantiza contactos. Los pasos se guardan en la tabla `accion` solo via PHP tras confirmacion del usuario (INV-8, R-12, R-16).

#### JSON de entrada al Agente estratega (Servidor MCP → n8n)

```json
{
  "expediente": {
    "expediente_id": 1,
    "organizacion": "Minera Las Bambas",
    "oferta_proveedor": "Rejillas, plataformas y tuberias FRP/PRFV",
    "ruta_activa": "R01",
    "objetivo": "Recibir la primera solicitud de cotizacion (RFQ) por via oficial"
  },
  "directorio_vigente": [
    {
      "cargo_id": 3,
      "titulo_original": "Superintendencia de Abastecimiento y Contratos",
      "idioma_titulo": "es",
      "familia_funcional": "Compras",
      "nivel": "Jefatura",
      "estado_evidencia": "Confirmado por fuente oficial",
      "estado_vigencia": "Vigente",
      "fuente_id": 12,
      "fecha_consulta": "2026-11-28"
    },
    {
      "cargo_id": 7,
      "titulo_original": "Senior Buyer — Materials",
      "idioma_titulo": "en",
      "titulo_traduccion": "Comprador Senior de Materiales",
      "familia_funcional": "Compras",
      "nivel": "Profesional",
      "estado_evidencia": "Corroborado por fuentes independientes",
      "estado_vigencia": "Vigente",
      "fuente_id": 15,
      "fecha_consulta": "2026-11-30"
    },
    {
      "cargo_id": 11,
      "titulo_original": "Superintendente de Mantenimiento — Planta Concentradora",
      "idioma_titulo": "es",
      "familia_funcional": "Usuario_tecnico",
      "nivel": "Jefatura",
      "estado_evidencia": "Confirmado por fuente oficial",
      "estado_vigencia": "Vigente",
      "fuente_id": 9,
      "fecha_consulta": "2026-12-01"
    }
  ]
}
```

#### JSON de salida del Agente estratega (n8n → PHP para confirmacion del usuario)

```json
{
  "expediente_id": 1,
  "advertencia": "Este plan es una sugerencia basada en evidencias vigentes. No garantiza contacto ni RFQ. El hito de R01 es recibir el RFQ por via oficial, no cerrar una venta.",
  "plan_r01": [
    {
      "orden": 1,
      "paso": "Registrar al proveedor en el portal oficial de homologacion de Minera Las Bambas",
      "cargo_destino": "Superintendencia de Abastecimiento y Contratos",
      "canal": "Portal oficial de proveedores — lasbambas.com.pe/proveedores",
      "pertinencia": "alta — este cargo administra las licitaciones de suministros especializados incluyendo FRP/PRFV segun la fuente registrada",
      "confianza": "alta — estado de evidencia Confirmado por fuente oficial, vigencia Vigente, fecha de consulta 2026-11-28",
      "fuente_id": 12
    },
    {
      "orden": 2,
      "paso": "Enviar ficha tecnica de productos FRP/PRFV al Comprador Senior de Materiales para evaluacion tecnica preliminar",
      "cargo_destino": "Senior Buyer — Materials (Comprador Senior de Materiales)",
      "canal": "Portal de proveedores — formulario de contacto tecnico",
      "pertinencia": "alta — este cargo gestiona cotizaciones (RFQ) y ordenes de compra de materiales especializados",
      "confianza": "muy alta — estado de evidencia Corroborado por fuentes independientes, vigencia Vigente, fecha de consulta 2026-11-30",
      "fuente_id": 15
    },
    {
      "orden": 3,
      "paso": "Coordinar con el area de Mantenimiento de Planta Concentradora la validacion tecnica de especificaciones FRP/PRFV",
      "cargo_destino": "Superintendente de Mantenimiento — Planta Concentradora",
      "canal": "A traves del Comprador Senior de Materiales una vez iniciado el proceso de homologacion",
      "pertinencia": "media — este cargo valida especificaciones tecnicas de rejillas y tuberias; es usuario tecnico, no adjudicador",
      "confianza": "alta — estado de evidencia Confirmado por fuente oficial, vigencia Vigente, fecha de consulta 2026-12-01",
      "fuente_id": 9
    }
  ]
}
```

---

## Seccion 5.4 — Pantallas del PMV

Las seis pantallas del PMV se implementan como vistas PHP que sirven HTML/CSS/JS nativos. Ninguna pantalla usa frameworks de frontend.

| N | Pantalla | Proposito | Requisitos que atiende |
|---|---|---|---|
| 1 | **Ficha de Expediente** | Formulario unico de creacion y edicion del expediente. Muestra cliente objetivo (Minera Las Bambas), oferta del proveedor (FRP/PRFV), modo (desde cero), profundidad (estandar), formato de reporte (web/PDF/Markdown) y ruta activa (R00 o R01). Bloquea la creacion de un segundo expediente activo. Bloquea el cambio a R01 si no hay evidencia vigente. | R-10, R-13 |
| 2 | **Registro de Fuentes e Ingesta / Extractor IA** | Formulario de registro de fuente (enlace o documento, origen, fecha_consulta, fecha_del_dato). Area de texto para pegar el contenido a extraer. Boton que llama al Extractor con IA. Lista de afirmaciones candidatas devueltas por Gemini con opcion de confirmar o descartar cada una individualmente antes del guardado. | R-01, R-03, R-06, R-11 |
| 3 | **Base de Evidencias y Versionado** | Vista de todas las afirmaciones del expediente con sus campos sujeto, atributo, valor, estado_evidencia, estado_vigencia, fecha_consulta y fecha_del_dato. Boton de correccion que crea nueva version sin borrar el original. Vista del historial de versiones por afirmacion. Etiqueta visual para afirmaciones con es_sugerida_por_preverix = 1. | R-02, R-04, R-05, R-07, R-09 |
| 4 | **Directorio y Matriz 3×3** | Vista tabular con 3 columnas (Compras, Contratos, Usuario_tecnico) y 3 filas (Gerencia, Jefatura, Profesional). Cada celda lista los cargos y afirmaciones con estado de evidencia, estado de vigencia, fecha_del_dato y fecha_consulta. Cuando estado_evidencia = Descartado muestra el motivo. Etiqueta distintiva para sugerencias del modelo. | R-05, R-14 |
| 5 | **Auditoria de Vacios** | Boton de ejecucion del Auditor. Reporte tabular con una fila por celda sin evidencia registrada: familia_funcional, nivel, prioridad, motivo del vacio y tarea correctiva sugerida. Declaracion de parcialidad visible en el encabezado del reporte. Indicadores cubierta actualizados tras la ejecucion. | R-08, R-15 |
| 6 | **Estratega Plan R01 y Exportacion** | Boton que desencadena el flujo n8n del Agente estratega. Lista de pasos sugeridos del plan R01 (orden, cargo_destino, canal, pertinencia, confianza) para revision del usuario. Boton de confirmacion que guarda los pasos aceptados en la tabla accion via PHP. Boton de exportacion del reporte en Markdown o PDF. El reporte exportado excluye personas con es_simulada = 1 y afirmaciones con es_sugerida_por_preverix = 1. | R-12, R-16 |