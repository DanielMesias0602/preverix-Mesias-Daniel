CREATE DATABASE IF NOT EXISTS preverix_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE preverix_db;

CREATE TABLE organizacion (
    id INT NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(255) NOT NULL,
    alias_es VARCHAR(255) NULL,
    alias_en VARCHAR(255) NULL,
    dominio_oficial VARCHAR(255) NULL,
    tipo VARCHAR(100) NOT NULL,
    pais VARCHAR(100) NULL,
    sector VARCHAR(100) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cargo (
    id INT NOT NULL AUTO_INCREMENT,
    codigo VARCHAR(50) NULL,
    es_simulado TINYINT(1) NOT NULL DEFAULT 0,
    organizacion_id INT NOT NULL,
    titulo_original VARCHAR(500) NOT NULL,
    idioma_titulo VARCHAR(20) NOT NULL,
    titulo_traduccion VARCHAR(500) NULL,
    familia_funcional VARCHAR(100) NOT NULL,
    nivel VARCHAR(100) NOT NULL,
    estado_evidencia ENUM(
        'Corroborado por fuentes independientes',
        'Confirmado por fuente oficial',
        'Reportado por tercero',
        'Pendiente o en conflicto',
        'Sugerido por PREVERIX',
        'Sin evidencia',
        'Descartado'
    ) NOT NULL,
    estado_vigencia ENUM(
        'Vigente',
        'Vigencia pendiente',
        'Vencido'
    ) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_cargo_organizacion
        FOREIGN KEY (organizacion_id) REFERENCES organizacion (id)
        ON DELETE RESTRICT,
    CONSTRAINT chk_cargo_codigo_simulado
        CHECK (es_simulado = 0 OR (codigo IS NOT NULL AND codigo LIKE 'DEMO-%'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE persona (
    id INT NOT NULL AUTO_INCREMENT,
    identificador VARCHAR(100) NOT NULL,
    es_simulada TINYINT(1) NOT NULL DEFAULT 0,
    fuente_oficial TINYINT(1) NOT NULL DEFAULT 0,
    titulo_original VARCHAR(500) NULL,
    idioma_titulo VARCHAR(20) NULL,
    traduccion_es VARCHAR(500) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT chk_persona_identificador_simulado
        CHECK (es_simulada = 0 OR identificador LIKE 'DEMO-%')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vinculo (
    id INT NOT NULL AUTO_INCREMENT,
    persona_id INT NOT NULL,
    cargo_id INT NULL,
    tipo_autoridad VARCHAR(50) NOT NULL,
    fecha_inicio DATE NULL,
    fecha_fin DATE NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_vinculo_persona
        FOREIGN KEY (persona_id) REFERENCES persona (id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_vinculo_cargo
        FOREIGN KEY (cargo_id) REFERENCES cargo (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fuente (
    id INT NOT NULL AUTO_INCREMENT,
    codigo VARCHAR(50) NULL,
    enlace_o_documento TEXT NOT NULL,
    origen VARCHAR(100) NOT NULL,
    fecha_consulta DATETIME NOT NULL,
    fecha_dato DATE NULL,
    fecha_del_dato DATE NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fuente_codigo (codigo),
    CONSTRAINT chk_fuente_origen
        CHECK (origen IN (
            'oficial_cliente',
            'declaracion_profesional',
            'tercero',
            'simulada',
            'oficial_empresa',
            'reporte_corporativo'
        )),
    CONSTRAINT chk_fuente_codigo_simulada
        CHECK (origen <> 'simulada' OR (codigo IS NOT NULL AND codigo LIKE 'DEMO-%'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE afirmacion (
    id INT NOT NULL AUTO_INCREMENT,
    fuente_id INT NOT NULL,
    cargo_id INT NULL,
    persona_id INT NULL,
    sujeto VARCHAR(255) NOT NULL,
    atributo VARCHAR(255) NOT NULL,
    valor TEXT NOT NULL,
    contenido TEXT NOT NULL,
    estado_evidencia ENUM(
        'Corroborado por fuentes independientes',
        'Confirmado por fuente oficial',
        'Confirmado por el cliente',
        'Declarado por el profesional',
        'Reportado por tercero',
        'Pendiente o en conflicto',
        'Sugerido por PREVERIX',
        'Sin evidencia',
        'Descartado'
    ) NOT NULL,
    estado_vigencia ENUM(
        'Vigente',
        'Vigencia pendiente',
        'Vencido'
    ) NOT NULL,
    vigencia ENUM('pendiente', 'vigente', 'historica') NOT NULL DEFAULT 'pendiente',
    es_sugerida_por_preverix TINYINT(1) NOT NULL DEFAULT 0,
    version INT NOT NULL DEFAULT 1,
    es_historico TINYINT(1) NOT NULL DEFAULT 0,
    afirmacion_anterior_id INT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_afirmacion_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente (id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_afirmacion_cargo
        FOREIGN KEY (cargo_id) REFERENCES cargo (id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_afirmacion_persona
        FOREIGN KEY (persona_id) REFERENCES persona (id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_afirmacion_anterior
        FOREIGN KEY (afirmacion_anterior_id) REFERENCES afirmacion (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE extraccion_texto_hash (
    fuente_id INT NOT NULL,
    texto_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (fuente_id, texto_hash),
    CONSTRAINT fk_extraccion_texto_hash_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE descarte_extraccion (
    id INT NOT NULL AUTO_INCREMENT,
    fuente_id INT NOT NULL,
    sujeto_tipo VARCHAR(50) NOT NULL,
    sujeto VARCHAR(255) NOT NULL,
    atributo VARCHAR(255) NOT NULL,
    valor TEXT NOT NULL,
    texto_literal TEXT NOT NULL,
    regla_vr VARCHAR(100) NOT NULL,
    motivo TEXT NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_descarte_extraccion_fuente
        FOREIGN KEY (fuente_id) REFERENCES fuente (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE expediente (
    id INT NOT NULL AUTO_INCREMENT,
    organizacion_id INT NOT NULL,
    pais VARCHAR(100) NOT NULL,
    oferta TEXT NOT NULL,
    ruta_activa VARCHAR(10) NOT NULL,
    objetivo TEXT NOT NULL,
    modo VARCHAR(50) NOT NULL DEFAULT 'desde_cero',
    profundidad VARCHAR(50) NOT NULL DEFAULT 'estandar',
    formato_entrega VARCHAR(100) NOT NULL DEFAULT 'web',
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_expediente_organizacion
        FOREIGN KEY (organizacion_id) REFERENCES organizacion (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE celda_matriz (
    id INT NOT NULL AUTO_INCREMENT,
    expediente_id INT NOT NULL,
    familia_funcional VARCHAR(100) NOT NULL,
    nivel VARCHAR(100) NOT NULL,
    prioridad VARCHAR(20) NOT NULL,
    cubierta TINYINT(1) NOT NULL DEFAULT 0,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_celda_matriz_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accion (
    id INT NOT NULL AUTO_INCREMENT,
    expediente_id INT NOT NULL,
    descripcion TEXT NOT NULL,
    orden INT NOT NULL,
    estado VARCHAR(50) NOT NULL DEFAULT 'pendiente',
    responsable VARCHAR(255) NULL,
    fecha_programada DATE NULL,
    canal VARCHAR(255) NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_accion_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bitacora_rechazo (
    id INT NOT NULL AUTO_INCREMENT,
    tabla_destino VARCHAR(100) NOT NULL,
    payload_rechazado TEXT NULL,
    motivo TEXT NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS informe_auditoria (
    id INT NOT NULL AUTO_INCREMENT,
    resumen TEXT NOT NULL,
    total_vacios INT NOT NULL DEFAULT 0,
    creado_en DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plan_r01 (
    id INT NOT NULL AUTO_INCREMENT,
    expediente_id INT NOT NULL,
    vacios_que_limitan_el_plan TEXT NOT NULL,
    advertencia VARCHAR(100) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_plan_r01_expediente
        FOREIGN KEY (expediente_id) REFERENCES expediente (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plan_r01_accion (
    id INT NOT NULL AUTO_INCREMENT,
    plan_r01_id INT NOT NULL,
    paso INT NOT NULL,
    hito ENUM('registro', 'categoria', 'interlocutor', 'presentacion', 'evaluacion', 'cotizacion') NOT NULL,
    accion TEXT NOT NULL,
    cargo_o_canal TEXT NOT NULL,
    pertinencia ENUM('alta', 'media', 'baja') NOT NULL,
    confianza ENUM('alta', 'media', 'baja') NOT NULL,
    afirmaciones_citadas TEXT NOT NULL,
    es_verificacion TINYINT(1) NOT NULL DEFAULT 0,
    simulado TINYINT(1) NOT NULL DEFAULT 0,
    estado VARCHAR(50) NOT NULL DEFAULT 'pendiente',
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_plan_r01_accion_paso (plan_r01_id, paso),
    CONSTRAINT fk_plan_r01_accion_plan
        FOREIGN KEY (plan_r01_id) REFERENCES plan_r01 (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
