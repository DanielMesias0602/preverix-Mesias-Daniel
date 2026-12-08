CREATE DATABASE IF NOT EXISTS preverix_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE preverix_db;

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
