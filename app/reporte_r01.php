<?php

declare(strict_types=1);

require_once __DIR__ . '/auditor.php';
require_once __DIR__ . '/plan_r01.php';

startApp();

$pageTitle = 'Reporte R01';
$activePage = 'reporte_r01';
$errorMessage = null;
$pdo = null;
$expedition = null;
$audit = null;
$acceptedPlan = null;
$acceptedActions = [];

try {
    $pdo = getPDO();
    $expedition = getActiveExpedition($pdo);

    if ($expedition !== null) {
        $audit = auditorObtenerResultado($pdo, $expedition);
        $planStatement = $pdo->prepare(
            'SELECT id, vacios_que_limitan_el_plan, advertencia, creado_en
             FROM plan_r01
             WHERE expediente_id = :expediente_id
             ORDER BY creado_en DESC, id DESC
             LIMIT 1',
        );
        $planStatement->execute(['expediente_id' => $expedition['id']]);
        $acceptedPlan = $planStatement->fetch() ?: null;

        if ($acceptedPlan !== null) {
            $actionsStatement = $pdo->prepare(
                'SELECT paso, hito, accion, cargo_o_canal, pertinencia, confianza,
                        afirmaciones_citadas, es_verificacion, simulado, estado
                 FROM plan_r01_accion
                 WHERE plan_r01_id = :plan_id
                 ORDER BY paso',
            );
            $actionsStatement->execute(['plan_id' => $acceptedPlan['id']]);
            $acceptedActions = $actionsStatement->fetchAll();
        }
    }
} catch (PDOException $exception) {
    error_log('PREVERIX R01 report failed: ' . $exception->getCode());
    $errorMessage = 'No se pudo generar el reporte. Verifica la conexión y el esquema de MySQL.';
} catch (RuntimeException $exception) {
    $errorMessage = $exception->getMessage();
}

$matrixCells = [];
foreach ($audit['celdas'] ?? [] as $cell) {
    $matrixCells[$cell['familia'] . '|' . $cell['nivel']] = $cell;
}

require __DIR__ . '/header.php';
?>

<?php if ($errorMessage !== null): ?>
    <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
<?php elseif ($expedition === null || $audit === null): ?>
    <div class="panel empty-state">No hay un expediente activo para generar el reporte.</div>
<?php else: ?>
    <div class="report-toolbar no-print">
        <p>Reporte imprimible del expediente activo. Usa el botón para guardar una copia PDF.</p>
        <button id="print-report" type="button">Guardar como PDF</button>
    </div>

    <article class="print-report">
        <header class="report-header">
            <div>
                <p class="section-kicker">PREVERIX · RUTA R01</p>
                <h2>Plan hacia la primera cotización</h2>
            </div>
            <p><?= h($expedition['cliente']) ?> · <?= h($expedition['pais']) ?></p>
        </header>

        <section class="report-section report-card">
            <h3>Ficha del caso</h3>
            <dl class="report-facts">
                <div><dt>Oferta</dt><dd><?= h($expedition['oferta']) ?></dd></div>
                <div><dt>Objetivo</dt><dd><?= h($expedition['objetivo']) ?></dd></div>
                <div><dt>Ruta activa</dt><dd><?= h($expedition['ruta_activa']) ?></dd></div>
                <div><dt>Generado</dt><dd><?= h(date('Y-m-d H:i:s')) ?></dd></div>
            </dl>
        </section>

        <section class="report-section report-card">
            <h3>Mapa familia × nivel</h3>
            <table class="report-matrix">
                <thead>
                <tr>
                    <th scope="col">Nivel / Familia</th>
                    <?php foreach (FAMILIAS_FUNCIONALES as $family): ?>
                        <th scope="col"><?= h($family) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach (NIVELES_CARGO as $level): ?>
                    <tr>
                        <th scope="row"><?= h($level) ?></th>
                        <?php foreach (FAMILIAS_FUNCIONALES as $family): ?>
                            <?php $cell = $matrixCells[$family . '|' . $level] ?? null; ?>
                            <td class="<?= $cell === null ? '' : h(auditorEstadoClaseCss($cell['estado'])) ?>">
                                <?php if ($cell !== null): ?>
                                    <span class="report-state badge <?= h(auditorEstadoClaseCss($cell['estado'])) ?>">
                                        <?= h($cell['estado']) ?>
                                    </span>
                                    <strong class="report-counts"><?= h($cell['total_cargos']) ?> cargos · <?= h($cell['total_afirmaciones']) ?> afirmaciones</strong>
                                    <?php if ($cell['simulado'] || $cell['hay_cargos_simulados']): ?>
                                        <span class="badge badge-demo">Simulado</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <section class="report-section report-card">
            <h3>Vacíos detectados</h3>
            <?php if ($audit['frase_cierre'] !== null): ?>
                <p class="report-closing"><?= h($audit['frase_cierre']) ?></p>
            <?php elseif ($audit['vacios'] !== []): ?>
                <table class="report-table">
                    <thead>
                    <tr>
                        <th scope="col">Celda / estado</th>
                        <th scope="col">Motivo y tarea correctiva</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($audit['vacios'] as $cell): ?>
                        <tr>
                            <td>
                                <?= h($cell['familia']) ?> · <?= h($cell['nivel']) ?>
                                <br>
                                <span class="report-state badge <?= h(auditorEstadoClaseCss($cell['estado'])) ?>">
                                    <?= h($cell['estado']) ?>
                                </span>
                            </td>
                            <td><?= h($cell['motivo']) ?><br><?= h($cell['tarea_correctiva']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No se detectaron vacíos aplicables.</p>
            <?php endif; ?>
        </section>

        <section class="report-section report-card">
            <h3>Plan R01 aceptado</h3>
            <?php if ($acceptedPlan === null): ?>
                <p>No hay un plan R01 aceptado para este expediente.</p>
                <p class="report-warning"><?= h(PLAN_R01_ADVERTENCIA) ?></p>
            <?php else: ?>
                <p class="report-meta">Aceptado <?= h($acceptedPlan['creado_en']) ?></p>
                <table class="report-table">
                    <thead>
                    <tr>
                        <th scope="col">Paso / hito</th>
                        <th scope="col">Acción y cargo o canal</th>
                        <th scope="col">Pertinencia / confianza</th>
                        <th scope="col">Afirmaciones citadas</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($acceptedActions as $action): ?>
                        <?php $citations = json_decode($action['afirmaciones_citadas'], true) ?: []; ?>
                        <tr>
                            <td><?= h($action['paso']) ?> · <?= h($action['hito']) ?></td>
                            <td>
                                <?= h($action['accion']) ?><br>
                                <span><?= h($action['cargo_o_canal']) ?></span>
                                <?php if ((int) $action['es_verificacion'] === 1): ?> · Verificación<?php endif; ?>
                                <?php if ((int) $action['simulado'] === 1): ?>
                                    <br><strong>Simulado</strong>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-suggested"><?= h($action['pertinencia']) ?></span>
                                <span class="badge badge-pending"><?= h($action['confianza']) ?></span>
                            </td>
                            <td><?= h(implode(', ', array_map(static fn (int $id): string => '#' . $id, $citations))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p><strong>Vacíos que limitan el plan:</strong>
                    <?= h(implode('; ', json_decode($acceptedPlan['vacios_que_limitan_el_plan'], true) ?: [])) ?>
                </p>
                <p class="report-warning"><?= h($acceptedPlan['advertencia']) ?></p>
            <?php endif; ?>
        </section>
    </article>
    <script src="print-report.js" defer></script>
<?php endif; ?>

<?php
require __DIR__ . '/footer.php';