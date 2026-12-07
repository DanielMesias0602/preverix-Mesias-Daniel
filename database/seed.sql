USE preverix_db;

SET NAMES utf8mb4;

START TRANSACTION;

INSERT INTO organizacion (
    id,
    nombre,
    alias_es,
    alias_en,
    dominio_oficial,
    tipo,
    pais,
    sector
) VALUES (
    1,
    'Minera Las Bambas',
    'Minera Las Bambas',
    'Las Bambas',
    'lasbambas.com',
    'Operación minera de gran minería',
    'Perú',
    'Minería (Cobre y Molibdeno)'
);

INSERT INTO fuente (
    id,
    codigo,
    enlace_o_documento,
    origen,
    fecha_consulta,
    fecha_del_dato
) VALUES
    (1, NULL, 'https://www.mmg.com/operations/las-bambas/', 'oficial_empresa', '2026-12-06 12:20:00', NULL),
    (2, NULL, 'https://www.lasbambas.com/accesos-directos-suppliers-supplier-registration', 'oficial_empresa', '2026-12-06 12:20:00', NULL),
    (3, NULL, 'https://www.mmg.com/content/uploads/2025/10/LAS-BAMBAS-SUSTAINABILITY-REPORT-2024.pdf', 'reporte_corporativo', '2026-12-06 12:20:00', NULL),
    (4, 'DEMO-FNT-01', 'DEMO-FNT-01 | Organigrama funcional simulado de Planta Concentradora y Mantenimiento Mecánico/Piping', 'simulada', '2026-12-06 12:20:00', '2026-11-20'),
    (5, 'DEMO-FNT-02', 'DEMO-FNT-02 | Directorio simulado de Abastecimiento, Licitaciones y Contratos Mineros', 'simulada', '2026-12-06 12:20:00', '2026-11-25'),
    (6, 'DEMO-FNT-03', 'DEMO-FNT-03 | Matriz simulada de responsables técnicos de Relaves, Espesadores e Hidrometalurgia', 'simulada', '2026-12-06 12:20:00', '2026-12-01');

UPDATE fuente SET fecha_dato = fecha_del_dato;

INSERT INTO cargo (
    id,
    codigo,
    es_simulado,
    organizacion_id,
    titulo_original,
    idioma_titulo,
    titulo_traduccion,
    familia_funcional,
    nivel,
    estado_evidencia,
    estado_vigencia
) VALUES
    (1, 'DEMO-CRG-01', 1, 1, 'Supply Chain Manager', 'en', 'Gerente de Cadena de Suministro', 'Compras', 'Gerencia', 'Sugerido por PREVERIX', 'Vigencia pendiente'),
    (2, 'DEMO-CRG-02', 1, 1, 'Contracts & Procurement Superintendent', 'en', 'Superintendente de Contratos y Adquisiciones', 'Contratos', 'Jefatura/Superintendencia', 'Reportado por tercero', 'Vigente'),
    (3, 'DEMO-CRG-03', 1, 1, 'Concentrator Plant Maintenance Manager', 'en', 'Gerente de Mantenimiento de Planta Concentradora', 'Usuario técnico', 'Gerencia', 'Pendiente o en conflicto', 'Vigente'),
    (4, 'DEMO-CRG-04', 1, 1, 'Senior Piping & Materials Engineer', 'en', 'Ingeniero Senior de Tuberías y Materiales', 'Usuario técnico', 'Profesional', 'Sugerido por PREVERIX', 'Vigencia pendiente'),
    (5, 'DEMO-CRG-05', 1, 1, 'Jefe de Abastecimiento y Compras', 'es', NULL, 'Compras', 'Jefatura/Superintendencia', 'Reportado por tercero', 'Vigente'),
    (6, 'DEMO-CRG-06', 1, 1, 'Comprador Senior de Materiales', 'es', NULL, 'Compras', 'Profesional', 'Confirmado por fuente oficial', 'Vigente'),
    (7, 'DEMO-CRG-07', 1, 1, 'Gerente de Contratos Mineros', 'es', NULL, 'Contratos', 'Gerencia', 'Pendiente o en conflicto', 'Vigencia pendiente'),
    (8, 'DEMO-CRG-08', 1, 1, 'Superintendente de Licitaciones', 'es', NULL, 'Contratos', 'Jefatura/Superintendencia', 'Sugerido por PREVERIX', 'Vigente'),
    (9, 'DEMO-CRG-09', 1, 1, 'Analista de Contratos y Homologación', 'es', NULL, 'Contratos', 'Profesional', 'Reportado por tercero', 'Vigencia pendiente'),
    (10, 'DEMO-CRG-10', 1, 1, 'Superintendente de Mantenimiento Mecánico y Piping', 'es', NULL, 'Usuario técnico', 'Jefatura/Superintendencia', 'Sugerido por PREVERIX', 'Vigencia pendiente');

INSERT INTO persona (
    id,
    identificador,
    es_simulada,
    fuente_oficial
) VALUES
    (1, 'DEMO-PER-01', 1, 0),
    (2, 'DEMO-PER-02', 1, 0),
    (3, 'DEMO-PER-03', 1, 0),
    (4, 'DEMO-PER-04', 1, 0),
    (5, 'DEMO-PER-05', 1, 0),
    (6, 'DEMO-PER-06', 1, 0),
    (7, 'DEMO-PER-07', 1, 0),
    (8, 'DEMO-PER-08', 1, 0);

INSERT INTO vinculo (
    id,
    persona_id,
    cargo_id,
    tipo_autoridad,
    fecha_inicio,
    fecha_fin
) VALUES
    (1, 1, 1, 'decisor', '2024-02-01', NULL),
    (2, 2, 2, 'evaluador_comercial', '2023-08-15', NULL),
    (3, 3, 3, 'decisor', '2024-05-10', NULL),
    (4, 4, 4, 'usuario_tecnico', '2025-01-20', NULL),
    (5, 5, 5, 'gatekeeper', '2023-11-01', NULL),
    (6, 6, 6, 'influenciador', '2025-03-12', NULL),
    (7, 7, NULL, 'evaluador_comercial', '2024-09-05', NULL),
    (8, 8, NULL, 'usuario_tecnico', '2025-06-18', NULL);

INSERT INTO afirmacion (
    id,
    fuente_id,
    cargo_id,
    persona_id,
    sujeto,
    atributo,
    valor,
    contenido,
    estado_evidencia,
    estado_vigencia,
    es_sugerida_por_preverix,
    version,
    es_historico,
    afirmacion_anterior_id
) VALUES
    (
        1, 1, NULL, NULL, 'Minera Las Bambas', 'estructura_ubicacion_capacidad_y_oficina',
        'Minera Las Bambas pertenece a un consorcio integrado por MMG Limited (62,5 %), Guoxin International Investment Co. Ltd (22,5 %) y CITIC Metal Co. Ltd (15 %), con MMG como operador. La operación está cerca de Challhuahuacho, entre las provincias de Cotabambas y Grau, Apurímac. La planta concentradora tiene capacidad de diseño de 450.000 toneladas de concentrado de cobre al año y produjo 410.834 toneladas en 2025. La oficina corporativa está en Av. El Derby 055, Torre 3, Oficina 902, Surco, Lima.',
        'Resumen de los datos corporativos y operativos publicados en la página oficial de MMG: composición del consorcio y operador, ubicación, capacidad de diseño, producción indicada para 2025 y dirección de la oficina de Lima.',
        'Confirmado por fuente oficial', 'Vigencia pendiente', 0, 1, 0, NULL
    ),
    (
        2, 2, NULL, NULL, 'Minera Las Bambas', 'registro_y_homologacion_de_proveedores',
        'El registro oficial de proveedores se realiza en tres pasos: Datos de la empresa, Datos de contacto comercial e Información adicional. La homologación incluye auditorías en campo para evaluar y retroalimentar el desempeño de los proveedores.',
        'Descripción del canal de registro de proveedores y del proceso de homologación indicado por Minera Las Bambas, incluidos los tres pasos de registro y las auditorías en campo.',
        'Confirmado por fuente oficial', 'Vigencia pendiente', 0, 1, 0, NULL
    ),
    (
        3, 3, NULL, NULL, 'Minera Las Bambas', 'procesamiento_y_debida_diligencia_de_proveedores',
        'La operación procesa roca triturada hasta 0,18 milímetros en la planta concentradora. El capítulo "Responsible supply chain" exige cumplimiento del Supplier Code of Conduct y debida diligencia de proveedores.',
        'Resumen del reporte corporativo de sostenibilidad: reducción de roca triturada hasta 0,18 milímetros y gestión de la cadena de suministro responsable con Supplier Code of Conduct y debida diligencia de proveedores.',
        'Confirmado por fuente oficial', 'Vigencia pendiente', 0, 1, 0, NULL
    ),
    (
        4, 4, 3, 3, 'DEMO-CRG-03 / DEMO-PER-03', 'responsabilidad_de_mantenimiento_version_anterior',
        'Fixture DEMO anterior: el rol ficticio se asociaba únicamente con equipos auxiliares.',
        'Registro ficticio de prueba, sustituido por la versión 2. No representa información verificada ni una persona real.',
        'Reportado por tercero', 'Vencido', 0, 1, 1, NULL
    ),
    (
        5, 6, 3, 3, 'DEMO-CRG-03 / DEMO-PER-03', 'responsabilidad_de_mantenimiento',
        'Fixture DEMO actualizado: el rol ficticio considera mantenimiento de espesadores y líneas de piping.',
        'Registro ficticio de prueba que sucede a la afirmación DEMO anterior y sirve para demostrar el encadenamiento de versiones; no representa información verificada ni una persona real.',
        'Sugerido por PREVERIX', 'Vigente', 1, 2, 0, 4
    ),
    (
        6, 4, 1, 1, 'DEMO-CRG-01 / DEMO-PER-01', 'prioridad_de_categoria',
        'Fixture DEMO: el rol ficticio prioriza categorías de suministro industrial.',
        'Afirmación sintética para probar el estado Sugerido por PREVERIX. No representa información real de Minera Las Bambas.',
        'Sugerido por PREVERIX', 'Vigente', 1, 1, 0, NULL
    ),
    (
        7, 5, 2, 2, 'DEMO-CRG-02 / DEMO-PER-02', 'gestion_de_licitaciones',
        'Fixture DEMO: el rol ficticio participa en la coordinación de licitaciones.',
        'Afirmación sintética para probar el estado Sugerido por PREVERIX. No representa información real de Minera Las Bambas.',
        'Sugerido por PREVERIX', 'Vigente', 1, 1, 0, NULL
    ),
    (
        8, 6, 4, 4, 'DEMO-CRG-04 / DEMO-PER-04', 'materiales_para_tuberias',
        'Fixture DEMO: el rol ficticio revisa materiales y especificaciones de tuberías.',
        'Afirmación sintética para probar el estado Sugerido por PREVERIX. No representa información real de Minera Las Bambas.',
        'Sugerido por PREVERIX', 'Vigente', 1, 1, 0, NULL
    ),
    (
        9, 5, 6, 6, 'DEMO-CRG-06 / DEMO-PER-06', 'evaluacion_de_ofertas',
        'Fixture DEMO: el rol ficticio compara requisitos de ofertas de materiales.',
        'Afirmación sintética para probar el estado Sugerido por PREVERIX. No representa información real de Minera Las Bambas.',
        'Sugerido por PREVERIX', 'Vigencia pendiente', 1, 1, 0, NULL
    ),
    (
        10, 4, 7, 7, 'DEMO-CRG-07 / DEMO-PER-07', 'autoridad_contractual',
        'Fixture DEMO: la responsabilidad contractual del rol ficticio está pendiente de validación.',
        'Afirmación sintética pendiente de validación, incluida para probar el estado correspondiente. No representa información real de Minera Las Bambas.',
        'Pendiente o en conflicto', 'Vigencia pendiente', 0, 1, 0, NULL
    ),
    (
        11, 5, 8, 7, 'DEMO-CRG-08 / DEMO-PER-07', 'participacion_en_licitaciones',
        'Fixture DEMO: existen versiones ficticias no coincidentes sobre la participación del rol en licitaciones.',
        'Afirmación sintética en conflicto, incluida para probar el estado correspondiente. No representa información real de Minera Las Bambas.',
        'Pendiente o en conflicto', 'Vigencia pendiente', 0, 1, 0, NULL
    ),
    (
        12, 4, 5, 5, 'DEMO-CRG-05 / DEMO-PER-05', 'coordinacion_de_abastecimiento',
        'Fixture DEMO: el rol ficticio coordina solicitudes internas de abastecimiento.',
        'Afirmación sintética etiquetada como reporte de tercero para probar el estado del ENUM. No representa información real de Minera Las Bambas.',
        'Reportado por tercero', 'Vigente', 0, 1, 0, NULL
    ),
    (
        13, 5, 9, 8, 'DEMO-CRG-09 / DEMO-PER-08', 'revision_de_homologacion',
        'Fixture DEMO: el rol ficticio revisa documentos de homologación.',
        'Afirmación sintética etiquetada como reporte de tercero para probar el estado del ENUM. No representa información real de Minera Las Bambas.',
        'Reportado por tercero', 'Vigente', 0, 1, 0, NULL
    ),
    (
        14, 4, 1, 1, 'DEMO-CRG-01 / DEMO-PER-01', 'fuentes_de_suministro',
        'Fixture DEMO de cobertura del estado Corroborado por fuentes independientes; la corroboración es simulada y no constituye evidencia real.',
        'Registro de prueba explícitamente ficticio para ejercitar el valor del ENUM. Las fuentes DEMO no constituyen fuentes independientes reales.',
        'Corroborado por fuentes independientes', 'Vigente', 0, 1, 0, NULL
    ),
    (
        15, 6, 10, 8, 'DEMO-CRG-10 / DEMO-PER-08', 'requisitos_tecnicos_de_planta',
        'Fixture DEMO de cobertura del estado Corroborado por fuentes independientes; la corroboración es simulada y no constituye evidencia real.',
        'Registro de prueba explícitamente ficticio para ejercitar el valor del ENUM. Las fuentes DEMO no constituyen fuentes independientes reales.',
        'Corroborado por fuentes independientes', 'Vigente', 0, 1, 0, NULL
    ),
    (
        16, 5, 6, 6, 'DEMO-CRG-06 / DEMO-PER-06', 'canal_de_solicitud_de_cotizacion',
        'Sin evidencia simulada registrada para este atributo.',
        'Registro DEMO sin respaldo afirmativo, incluido para probar el estado Sin evidencia; no representa información real.',
        'Sin evidencia', 'Vigencia pendiente', 0, 1, 0, NULL
    ),
    (
        17, 4, 4, 4, 'DEMO-CRG-04 / DEMO-PER-04', 'especificacion_de_material_anterior',
        'Fixture DEMO descartado: atribución ficticia de una especificación de material al rol.',
        'Registro ficticio descartado para probar el estado del ENUM. No representa información real de Minera Las Bambas.',
        'Descartado', 'Vencido', 0, 1, 0, NULL
    ),
    (
        18, 5, 2, 2, 'DEMO-CRG-02 / DEMO-PER-02', 'revision_de_condiciones_contractuales',
        'Fixture DEMO: el rol ficticio revisa condiciones de contratos de suministro.',
        'Afirmación sintética etiquetada como reporte de tercero para probar el estado del ENUM. No representa información real.',
        'Reportado por tercero', 'Vigente', 0, 1, 0, NULL
    ),
    (
        19, 6, 8, 7, 'DEMO-CRG-08 / DEMO-PER-07', 'criterios_de_evaluacion',
        'Fixture DEMO: posible participación del rol ficticio en criterios de evaluación de proveedores.',
        'Afirmación inferida y explícitamente simulada para probar el estado Sugerido por PREVERIX.',
        'Sugerido por PREVERIX', 'Vigente', 1, 1, 0, NULL
    ),
    (
        20, 6, 9, 8, 'DEMO-CRG-09 / DEMO-PER-08', 'documentos_de_proveedor',
        'Fixture DEMO: posible revisión de documentos del proveedor por el rol ficticio.',
        'Afirmación inferida y explícitamente simulada para probar el estado Sugerido por PREVERIX.',
        'Sugerido por PREVERIX', 'Vigente', 1, 1, 0, NULL
    ),
    (
        21, 4, 10, NULL, 'DEMO-CRG-10', 'mantenimiento_de_tuberias',
        'Fixture DEMO: el cargo ficticio podría revisar necesidades de mantenimiento de tuberías.',
        'Afirmación inferida y explícitamente simulada para probar el estado Sugerido por PREVERIX.',
        'Sugerido por PREVERIX', 'Vigencia pendiente', 1, 1, 0, NULL
    ),
    (
        22, 5, 5, 5, 'DEMO-CRG-05 / DEMO-PER-05', 'responsabilidad_de_compras',
        'Fixture DEMO: la responsabilidad exacta del rol ficticio está pendiente de resolución.',
        'Afirmación sintética en conflicto, incluida para cubrir el estado correspondiente del ENUM. No representa información real.',
        'Pendiente o en conflicto', 'Vigencia pendiente', 0, 1, 0, NULL
    ),
    (
        23, 4, 3, 3, 'DEMO-CRG-03 / DEMO-PER-03', 'prueba_estado_confirmado_por_fuente_oficial',
        'Fixture DEMO para probar el estado Confirmado por fuente oficial; no representa una confirmación real.',
        'Registro ficticio para cubrir este estado del ENUM. La fuente asociada es simulada; no constituye evidencia oficial ni debe usarse para decisiones.',
        'Confirmado por fuente oficial', 'Vigente', 0, 1, 0, NULL
    ),
    (
        24, 5, 1, 1, 'DEMO-CRG-01 / DEMO-PER-01', 'homologacion_de_proveedores',
        'Fixture DEMO: posible supervisión de procesos de homologación por el rol ficticio.',
        'Afirmación inferida y explícitamente simulada para probar el estado Sugerido por PREVERIX.',
        'Sugerido por PREVERIX', 'Vigente', 1, 1, 0, NULL
    ),
    (
        25, 6, 4, 4, 'DEMO-CRG-04 / DEMO-PER-04', 'seleccion_de_tuberias',
        'Fixture DEMO: el rol ficticio podría evaluar materiales para líneas de proceso.',
        'Afirmación inferida y explícitamente simulada para probar el estado Sugerido por PREVERIX.',
        'Sugerido por PREVERIX', 'Vigente', 1, 1, 0, NULL
    );

UPDATE afirmacion
SET vigencia = CASE estado_vigencia
    WHEN 'Vigente' THEN 'vigente'
    WHEN 'Vencido' THEN 'historica'
    ELSE 'pendiente'
END;

INSERT INTO expediente (
    id,
    organizacion_id,
    pais,
    oferta,
    ruta_activa,
    objetivo,
    modo,
    profundidad,
    formato_entrega
) VALUES (
    1,
    1,
    'Perú',
    'Tuberías, accesorios, tanques y revestimientos industriales en FRP/PRFV resistentes a abrasión y corrosión ácida para planta concentradora, espesadores y transporte de relaves',
    'R00',
    'Identificar y validar la estructura de decisión en Compras, Contratos y Usuario técnico junto con los requisitos de homologación para ingresar como proveedor calificado de soluciones FRP/PRFV en Minera Las Bambas',
    'desde_cero',
    'estandar',
    'web'
);

INSERT INTO celda_matriz (
    id,
    expediente_id,
    familia_funcional,
    nivel,
    prioridad,
    cubierta
) VALUES
    (1, 1, 'Compras', 'Gerencia', 'Media', 1),
    (2, 1, 'Compras', 'Jefatura/Superintendencia', 'Alta', 1),
    (3, 1, 'Compras', 'Profesional', 'Alta', 1),
    (4, 1, 'Contratos', 'Gerencia', 'Media', 1),
    (5, 1, 'Contratos', 'Jefatura/Superintendencia', 'Alta', 1),
    (6, 1, 'Contratos', 'Profesional', 'Media', 1),
    (7, 1, 'Usuario técnico', 'Gerencia', 'Baja', 1),
    (8, 1, 'Usuario técnico', 'Jefatura/Superintendencia', 'Alta', 0),
    (9, 1, 'Usuario técnico', 'Profesional', 'Alta', 1);

INSERT INTO accion (
    id,
    expediente_id,
    descripcion,
    orden,
    estado,
    responsable,
    fecha_programada,
    canal
) VALUES
    (1, 1, 'Hito 1 — Completar el registro del proveedor en el portal oficial y conservar la constancia de alta.', 1, 'pendiente', 'Analista B2B', '2026-12-07', 'Portal oficial de proveedores'),
    (2, 1, 'Hito 2 — Identificar y validar la categoría de suministro para tuberías y soluciones FRP/PRFV.', 2, 'pendiente', 'Analista B2B', '2026-12-08', 'Clasificación de categorías y catálogo'),
    (3, 1, 'Hito 3 — Identificar los interlocutores técnicos y de compras mediante evidencia pública oficial.', 3, 'pendiente', 'Analista B2B', '2026-12-09', 'Fuentes oficiales y directorio institucional'),
    (4, 1, 'Hito 4 — Preparar una presentación técnica y comercial FRP/PRFV para la categoría validada.', 4, 'pendiente', 'Especialista técnico interno', '2026-12-10', 'Preparación interna'),
    (5, 1, 'Hito 5 — Completar la evaluación y homologación del proveedor, incluidos documentos y auditorías aplicables.', 5, 'pendiente', 'Responsable interno de homologación', '2026-12-11', 'Portal oficial y proceso de homologación'),
    (6, 1, 'Hito 6 — Preparar y presentar manualmente la solicitud de cotización (RFQ) por el canal oficial tras cumplir los requisitos.', 6, 'pendiente', 'Analista B2B', '2026-12-12', 'Canal oficial de cotización');

COMMIT;