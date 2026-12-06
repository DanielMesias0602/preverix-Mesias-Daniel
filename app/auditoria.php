<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

startApp();

$pageTitle = 'Auditoría';
$activePage = 'auditoria';
$errorMessage = null;
$auditError = false;
$pdo = null;

try {
    $pdo = getPDO();
} catch (PDOException $exception) {
    error_log('PREVERIX database connection failed on auditoria.php: ' . $exception->getCode());
    $errorMessage = 'No se pudo conectar con MySQL. Verifica app/config.php y que el servicio esté activo.';
} catch (RuntimeException $exception) {
    $errorMessage = $exception->getMessage();
}

$expedition = null;
$coverage = [];
$formAction = '';

if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrfToken();
        $formAction = (string) ($_POST['form_action'] ?? '');

        if ($formAction === 'clear_rejections') {
            $deleteStatement = $pdo->prepare('DELETE FROM bitacora_rechazo');
            $deleteStatement->execute();

            setFlash('success', 'Bitácora de rechazos vaciada.');
            redirectTo('auditoria.php');
        }

        if ($formAction !== 'run_audit') {
            throw new ValidationException('La acción solicitada no es válida.');
        }

        $expedition = getActiveExpedition($pdo);

        if ($expedition === null) {
            throw new ValidationException('Crea primero la ficha del expediente.');
        }

        $pdo->beginTransaction();
        $cells = $pdo->prepare(
            'SELECT id, familia_funcional, nivel FROM celda_matriz WHERE expediente_id = :expediente_id',
        );
        $cells->execute(['expediente_id' => $expedition['id']]);
        $cellRows = $cells->fetchAll();
        $check = $pdo->prepare(
            "SELECT COUNT(DISTINCT c.id)
             FROM cargo c
             JOIN afirmacion a ON a.cargo_id = c.id
             JOIN fuente f ON f.id = a.fuente_id
             WHERE c.organizacion_id = :organizacion_id
               AND c.familia_funcional = :familia
               AND c.nivel = :nivel
               AND c.es_simulado = 0
               AND c.estado_evidencia IN ('Confirmado por fuente oficial', 'Corroborado por fuentes independientes')
               AND c.estado_vigencia = 'Vigente'
               AND a.es_historico = 0
               AND a.es_sugerida_por_preverix = 0
               AND a.estado_evidencia IN ('Confirmado por fuente oficial', 'Corroborado por fuentes independientes')
               AND a.estado_vigencia = 'Vigente'
               AND f.origen IN ('oficial', 'oficial_empresa', 'reporte_corporativo')",
        );
        $update = $pdo->prepare('UPDATE celda_matriz SET cubierta = :cubierta WHERE id = :id');

        foreach ($cellRows as $cell) {
            $check->execute([
                'organizacion_id' => $expedition['organizacion_id'],
                'familia' => $cell['familia_funcional'],
                'nivel' => $cell['nivel'],
            ]);
            $isCovered = (int) $check->fetchColumn() > 0;
            $update->execute([
                'cubierta' => $isCovered ? 1 : 0,
                'id' => $cell['id'],
            ]);
        }

        $pdo->commit();
        setFlash('success', 'Auditoría ejecutada. Los indicadores de cobertura reflejan solo evidencia oficial vigente.');
        redirectTo('auditoria.php');
    } catch (ValidationException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(422);
        $errorMessage = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('PREVERIX ' . ($formAction === 'clear_rejections' ? 'rejection log clear' : 'audit') . ' failed: ' . $exception->getCode());
        http_response_code(500);
        $errorMessage = $formAction === 'clear_rejections'
            ? 'No se pudo vaciar la bitácora de rechazos.'
            : 'No se pudo completar la auditoría. No se actualizaron los indicadores.';
    }
}

$expedition = $pdo instanceof PDO ? getActiveExpedition($pdo) : null;
$auditItems = [];
$coverage = [];
$auditCounts = [];

if ($pdo instanceof PDO) {
    $checks = [
        [
            'id' => 'INV-1',
            'title' => 'Afirmación con fuente',
            'description' => 'Cada afirmación apunta a una fuente con documento y fecha de consulta.',
            'query' => "SELECT COUNT(*) FROM afirmacion a
                        LEFT JOIN fuente f ON f.id = a.fuente_id
                        WHERE f.id IS NULL OR f.enlace_o_documento = '' OR f.fecha_consulta IS NULL",
        ],
        [
            'id' => 'INV-2',
            'title' => 'Título separado por idioma',
            'description' => 'Los cargos tienen título original e idioma; la traducción es opcional.',
            'query' => "SELECT COUNT(*) FROM cargo
                        WHERE titulo_original IS NULL OR titulo_original = '' OR idioma_titulo IS NULL OR idioma_titulo = ''",
        ],
        [
            'id' => 'INV-3',
            'title' => 'Cargo, persona y vínculo separados',
            'description' => 'La persona no almacena un cargo; la relación se registra en vínculo.',
            'query' => "SELECT COUNT(*) FROM information_schema.columns
                        WHERE table_schema = DATABASE() AND table_name = 'persona'
                          AND column_name IN ('cargo_id', 'cargo')",
        ],
        [
            'id' => 'INV-4',
            'title' => 'Fechas de fuente',
            'description' => 'La consulta es obligatoria; si la fecha del dato falta, la vigencia queda pendiente.',
            'query' => "SELECT COUNT(*) FROM afirmacion a
                        JOIN fuente f ON f.id = a.fuente_id
                        WHERE f.fecha_consulta IS NULL
                           OR (f.fecha_del_dato IS NULL AND a.estado_vigencia <> 'Vigencia pendiente')
                           OR (f.fecha_del_dato < DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                               AND a.estado_vigencia NOT IN ('Vigencia pendiente', 'Vencido'))",
        ],
        [
            'id' => 'INV-5',
            'title' => 'Estados de evidencia y vigencia',
            'description' => 'Los ENUM limitan los estados y las sugerencias mantienen su indicador.',
            'query' => "SELECT
                          (SELECT COUNT(*) FROM cargo
                           WHERE estado_evidencia NOT IN (
                             'Corroborado por fuentes independientes', 'Confirmado por fuente oficial',
                             'Reportado por tercero', 'Pendiente o en conflicto', 'Sugerido por PREVERIX',
                             'Sin evidencia', 'Descartado'
                           ) OR estado_vigencia NOT IN ('Vigente', 'Vigencia pendiente', 'Vencido'))
                          +
                          (SELECT COUNT(*) FROM afirmacion
                           WHERE estado_evidencia NOT IN (
                             'Corroborado por fuentes independientes', 'Confirmado por fuente oficial',
                             'Reportado por tercero', 'Pendiente o en conflicto', 'Sugerido por PREVERIX',
                             'Sin evidencia', 'Descartado'
                           ) OR estado_vigencia NOT IN ('Vigente', 'Vigencia pendiente', 'Vencido')
                           OR (estado_evidencia = 'Sugerido por PREVERIX' AND es_sugerida_por_preverix <> 1)
                           OR (es_sugerida_por_preverix = 1 AND estado_evidencia <> 'Sugerido por PREVERIX'))",
        ],
        [
            'id' => 'INV-6',
            'title' => 'Versiones encadenadas',
            'description' => 'La versión anterior queda histórica y cada sucesora aumenta el número en uno.',
            'query' => "SELECT COUNT(*) FROM afirmacion a
                        LEFT JOIN afirmacion previa ON previa.id = a.afirmacion_anterior_id
                        WHERE (a.version = 1 AND a.afirmacion_anterior_id IS NOT NULL)
                           OR (a.version > 1 AND (
                               previa.id IS NULL
                               OR a.version <> previa.version + 1
                               OR previa.es_historico <> 1
                           ))
                           OR (a.es_historico = 1 AND NOT EXISTS (
                               SELECT 1 FROM afirmacion siguiente
                               WHERE siguiente.afirmacion_anterior_id = a.id
                           ))",
        ],
        [
            'id' => 'INV-8',
            'title' => 'Datos simulados y privacidad',
            'description' => 'Los registros DEMO usan prefijo y ninguna tabla contiene columnas de contacto personal.',
            'query' => "SELECT
                          (SELECT COUNT(*) FROM persona
                           WHERE (es_simulada = 1 AND identificador NOT LIKE 'DEMO-%')
                              OR identificador LIKE '%@%'
                              OR identificador REGEXP '(^|[^0-9])9[0-9]{8}([^0-9]|$)')
                          +
                          (SELECT COUNT(*) FROM cargo
                           WHERE (es_simulado = 1 AND codigo NOT LIKE 'DEMO-%')
                              OR codigo LIKE '%@%'
                              OR titulo_original LIKE '%@%'
                              OR titulo_traduccion LIKE '%@%'
                              OR codigo REGEXP '(^|[^0-9])9[0-9]{8}([^0-9]|$)')
                          +
                          (SELECT COUNT(*) FROM fuente
                           WHERE (origen = 'simulada' AND codigo NOT LIKE 'DEMO-%')
                              OR codigo LIKE '%@%'
                              OR enlace_o_documento LIKE '%@%'
                              OR codigo REGEXP '(^|[^0-9])9[0-9]{8}([^0-9]|$)')
                          +
                          (SELECT COUNT(*) FROM information_schema.columns
                           WHERE table_schema = DATABASE()
                             AND column_name REGEXP '(^|_)(correo|email|telefono|phone)(_|$)')",
        ],
    ];

    foreach ($checks as $check) {
        $checkStatement = $pdo->prepare($check['query']);
        $checkStatement->execute();
        $count = (int) $checkStatement->fetchColumn();
        $auditItems[] = $check + [
            'count' => $count,
            'status' => $count === 0 ? 'Correcto' : 'Revisar',
        ];
    }

    $auditItems[] = [
        'id' => 'INV-7',
        'title' => 'Texto de origen como dato',
        'description' => 'No hay Extractor de IA en estas vistas; el control de salida del modelo no aplica aquí.',
        'count' => null,
        'status' => 'No verificable en BD',
    ];

    $auditCounts = [
        'correct' => count(array_filter($auditItems, static fn (array $item): bool => $item['status'] === 'Correcto')),
        'attention' => count(array_filter($auditItems, static fn (array $item): bool => $item['status'] === 'Revisar')),
        'manual' => count(array_filter($auditItems, static fn (array $item): bool => $item['status'] === 'No verificable en BD')),
    ];

    if ($expedition !== null) {
        $cellStatement = $pdo->prepare(
            'SELECT id, familia_funcional, nivel, prioridad, cubierta
             FROM celda_matriz WHERE expediente_id = :expediente_id ORDER BY id',
        );
        $cellStatement->execute(['expediente_id' => $expedition['id']]);
        $coverage = $cellStatement->fetchAll();
    }
}

$emptyCells = array_values(array_filter(
    $coverage,
    static fn (array $cell): bool => (int) $cell['cubierta'] === 0,
));

$correctiveTasks = [
    'Compras' => 'Consultar manualmente el portal oficial de proveedores y buscar requisitos de abastecimiento.',
    'Contratos' => 'Revisar licitaciones y documentos oficiales de contratación y homologación.',
    'Usuario técnico' => 'Buscar documentación técnica pública de planta, mantenimiento y materiales.',
];

require __DIR__ . '/header.php';
?>

<?php if ($errorMessage !== null): ?>
    <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
<?php endif; ?>

<section class="section">
    <div class="section-header">
        <div>
            <h2>Estado de invariantes</h2>
            <p>La verificación consulta la base actual. INV-7 se señala como no verificable porque esta entrega no incluye el Extractor.</p>
        </div>
        <?php if ($pdo instanceof PDO): ?>
            <form method="post" action="auditoria.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="form_action" value="run_audit">
                <button type="submit">Ejecutar auditoría de matriz</button>
            </form>
        <?php endif; ?>
    </div>
    <?php if ($auditItems !== []): ?>
        <div class="audit-grid">
            <?php foreach ($auditItems as $item): ?>
                <?php
                $stateClass = $item['status'] === 'Correcto'
                    ? 'is-ok'
                    : ($item['status'] === 'Revisar' ? 'is-error' : 'is-warning');
                ?>
                <article class="audit-item">
                    <strong><?= h($item['id']) ?> · <?= h($item['title']) ?></strong>
                    <p><?= h($item['description']) ?></p>
                    <span class="audit-state <?= h($stateClass) ?>">
                        <?= h($item['status']) ?><?= $item['count'] === null ? '' : ' · ' . h($item['count']) . ' incidencias' ?>
                    </span>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="notice <?= h($auditCounts['attention'] > 0 ? 'notice-warning' : 'notice-success') ?>">
            <?= h($auditCounts['correct']) ?> invariantes correctos,
            <?= h($auditCounts['attention']) ?> por revisar,
            <?= h($auditCounts['manual']) ?> no verificables en la base.
        </div>
    <?php endif; ?>
</section>

<section class="section">
    <div class="section-header">
        <div>
            <h2>Auditoría de vacíos</h2>
            <p>Una celda se cubre solo con un cargo no simulado y evidencia oficial vigente.</p>
        </div>
    </div>
    <?php if ($expedition === null): ?>
        <div class="panel empty-state">No hay un expediente activo que auditar.</div>
    <?php elseif ($coverage === []): ?>
        <div class="panel empty-state">El expediente todavía no tiene sus nueve celdas de matriz.</div>
    <?php else: ?>
        <div class="notice notice-warning">
            Resultado parcial: la ausencia de registros no demuestra inexistencia. No se marca ninguna celda como vacante.
        </div>
        <?php if ($emptyCells === []): ?>
            <div class="panel empty-state">Las celdas tienen evidencia oficial vigente según los criterios de esta auditoría.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                    <tr>
                        <th scope="col">Familia</th>
                        <th scope="col">Nivel</th>
                        <th scope="col">Prioridad</th>
                        <th scope="col">Motivo del vacío</th>
                        <th scope="col">Tarea correctiva sugerida</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($emptyCells as $cell): ?>
                        <tr>
                            <td><?= h($cell['familia_funcional']) ?></td>
                            <td><?= h($cell['nivel']) ?></td>
                            <td><?= h($cell['prioridad']) ?></td>
                            <td>Pendiente o en conflicto vigente con fuente oficial.</td>
                            <td><?= h($correctiveTasks[$cell['familia_funcional']] ?? 'Revisar fuentes oficiales del cliente.') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section class="section">
    <div class="section-header">
        <div>
            <h2>Bitácora de rechazos</h2>
            <p>Se guardan el motivo y los nombres de campos recibidos, no los valores que pudieran contener datos personales.</p>
        </div>
        <?php if ($pdo instanceof PDO): ?>
            <form method="post" action="auditoria.php" onsubmit="return confirm('¿Vaciar la bitácora de rechazos?');">
                <input type="hidden" name="form_action" value="clear_rejections">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <button type="submit" class="secondary">Borrar rechazos</button>
            </form>
        <?php endif; ?>
    </div>
    <?php
    $rejections = [];
    if ($pdo instanceof PDO) {
        $rejectionStatement = $pdo->prepare(
            'SELECT id, tabla_destino, payload_rechazado, motivo, creado_en
             FROM bitacora_rechazo ORDER BY creado_en DESC, id DESC',
        );
        $rejectionStatement->execute();
        $rejections = $rejectionStatement->fetchAll();
    }
    ?>
    <?php if ($rejections === []): ?>
        <div class="panel empty-state">No hay rechazos registrados.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th scope="col">Fecha</th>
                    <th scope="col">Tabla</th>
                    <th scope="col">Campos recibidos</th>
                    <th scope="col">Motivo</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rejections as $rejection): ?>
                    <tr>
                        <td><?= h($rejection['creado_en']) ?></td>
                        <td><?= h($rejection['tabla_destino']) ?></td>
                        <td><?= h($rejection['payload_rechazado'] ?: 'Sin payload') ?></td>
                        <td><?= h($rejection['motivo']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php
require __DIR__ . '/footer.php';
