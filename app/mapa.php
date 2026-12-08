<?php

declare(strict_types=1);

require_once __DIR__ . '/auditor.php';

startApp();

$pageTitle = 'Mapa familia × nivel';
$activePage = 'mapa';
$errorMessage = null;
$pdo = null;
$expedition = null;
$audit = null;
$selectedCell = null;
$simulation = auditorSimulacionCompletaSolicitada($_GET);
$selectedFamily = is_string($_GET['familia'] ?? null) ? $_GET['familia'] : '';
$selectedLevel = is_string($_GET['nivel'] ?? null) ? $_GET['nivel'] : '';

if (
    ($selectedFamily !== '' && !in_array($selectedFamily, FAMILIAS_FUNCIONALES, true))
    || ($selectedLevel !== '' && !in_array($selectedLevel, NIVELES_CARGO, true))
    || (($selectedFamily === '') !== ($selectedLevel === ''))
) {
    http_response_code(400);
    $errorMessage = 'Selecciona una celda válida de la matriz.';
}

try {
    $pdo = getPDO();

    if ($errorMessage === null) {
        $expedition = getActiveExpedition($pdo);

        if ($expedition !== null) {
            $audit = auditorObtenerResultado($pdo, $expedition, $simulation);

            if ($selectedFamily !== '' && $selectedLevel !== '') {
                foreach ($audit['celdas'] as $cell) {
                    if ($cell['familia'] === $selectedFamily && $cell['nivel'] === $selectedLevel) {
                        $selectedCell = $cell;
                        break;
                    }
                }
            }
        }
    }
} catch (PDOException $exception) {
    error_log('PREVERIX map page failed: ' . $exception->getCode());
    $errorMessage = 'No se pudo consultar la matriz. Verifica la conexión de MySQL.';
} catch (RuntimeException $exception) {
    $errorMessage = $exception->getMessage();
}

function mapaEnlaceCelda(string $familia, string $nivel, bool $simular): string
{
    $parameters = ['familia' => $familia, 'nivel' => $nivel];

    if ($simular) {
        $parameters['simular_completo'] = '1';
    }

    return 'mapa.php?' . http_build_query($parameters);
}

require __DIR__ . '/header.php';
?>

<?php if ($errorMessage !== null): ?>
    <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
<?php elseif ($expedition === null): ?>
    <div class="panel empty-state">No hay un expediente activo para construir el mapa.</div>
<?php elseif ($audit !== null): ?>
    <section class="section">
        <div class="section-header">
            <div>
                <h2>Cobertura de investigación</h2>
                <p>Selecciona una celda para revisar sus cargos y afirmaciones vigentes.</p>
            </div>
            <div class="map-actions">
                <?php if ($simulation): ?>
                    <a class="button secondary" href="auditor.php">Volver a auditoría real</a>
                <?php else: ?>
                    <a class="button secondary" href="mapa.php?simular_completo=1">Simular cobertura completa</a>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($audit['frase_cierre'] !== null): ?>
            <div class="notice notice-success"><?= h($audit['frase_cierre']) ?></div>
        <?php else: ?>
            <div class="notice notice-warning">
                <?= h($audit['total_vacios']) ?> vacíos detectados en <?= h($audit['total_aplicables']) ?> celdas aplicables.
            </div>
        <?php endif; ?>
        <?php if ($simulation): ?>
            <p class="muted small">Cobertura simulada en memoria; la base de datos no fue modificada.</p>
        <?php endif; ?>

        <div class="table-wrap">
            <table class="matrix-table">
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
                            <?php
                            $cell = null;
                            foreach ($audit['celdas'] as $candidate) {
                                if ($candidate['familia'] === $family && $candidate['nivel'] === $level) {
                                    $cell = $candidate;
                                    break;
                                }
                            }
                            if ($cell === null) {
                                continue;
                            }
                            $isSelected = $selectedFamily === $family && $selectedLevel === $level;
                            ?>
                            <td>
                                <a class="coverage-cell <?= h(auditorEstadoClaseCss($cell['estado'])) ?><?= $isSelected ? ' is-selected' : '' ?>"
                                   href="<?= h(mapaEnlaceCelda($family, $level, $simulation)) ?>"
                                   aria-current="<?= h($isSelected ? 'true' : 'false') ?>">
                                    <span class="coverage-state badge <?= h(auditorEstadoClaseCss($cell['estado'])) ?>">
                                        <?= h($cell['estado']) ?>
                                    </span>
                                    <strong class="coverage-counts"><?= h($cell['total_cargos']) ?> cargos · <?= h($cell['total_afirmaciones']) ?> afirmaciones</strong>
                                    <span class="coverage-priority">Prioridad <strong><?= h($cell['prioridad']) ?></strong></span>
                                    <?php if ($cell['simulado'] || $cell['hay_cargos_simulados']): ?>
                                        <span class="badge badge-demo">Simulado</span>
                                    <?php endif; ?>
                                </a>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="matrix-legend" aria-label="Estados de cobertura">
            <?php foreach (['No aplica', 'Sin evidencia', 'Solo sugerida', 'Evidencia parcial', 'Con evidencia del cliente'] as $state): ?>
                <span class="badge <?= h(auditorEstadoClaseCss($state)) ?>"><?= h($state) ?></span>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($selectedCell !== null): ?>
        <section class="section" aria-labelledby="selected-cell-title">
            <div class="section-header">
                <div>
                    <h2 id="selected-cell-title"><?= h($selectedCell['familia']) ?> · <?= h($selectedCell['nivel']) ?></h2>
                    <p><?= h($selectedCell['motivo']) ?></p>
                </div>
                <?php if ($selectedCell['simulado']): ?>
                    <span class="badge badge-demo">Simulado</span>
                <?php endif; ?>
            </div>
            <?php if ($selectedCell['cargos'] === []): ?>
                <div class="panel empty-state">
                    No hay cargos registrados en esta celda.
                    <?php if ($selectedCell['simulado']): ?>La cobertura se simuló en memoria y no representa evidencia guardada.<?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th scope="col">Cargo</th>
                            <th scope="col">Afirmaciones registradas</th>
                            <th scope="col">Fuente y fechas</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($selectedCell['cargos'] as $cargo): ?>
                            <tr>
                                <td>
                                    <a href="detalle.php?tipo=cargo&amp;id=<?= h($cargo['id']) ?>">
                                        <?= h($cargo['titulo_original']) ?>
                                    </a>
                                    <?php if ($cargo['es_simulado']): ?>
                                        <br><span class="badge badge-demo">Simulado</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($cargo['afirmaciones'] === []): ?>
                                        Sin afirmaciones no históricas.
                                    <?php else: ?>
                                        <?php foreach ($cargo['afirmaciones'] as $affirmation): ?>
                                            <div class="map-affirmation">
                                                <strong>#<?= h($affirmation['id']) ?> · <?= h($affirmation['atributo']) ?></strong>
                                                <p><?= h($affirmation['valor']) ?></p>
                                                <span class="badge <?= h(statusClass($affirmation['estado_evidencia'])) ?>">
                                                    <?= h($affirmation['estado_evidencia']) ?>
                                                </span>
                                                <span class="badge <?= h(statusClass($affirmation['estado_vigencia'])) ?>">
                                                    <?= h($affirmation['vigencia'] ?: $affirmation['estado_vigencia']) ?>
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php foreach ($cargo['afirmaciones'] as $affirmation): ?>
                                        <div><?= h($affirmation['origen'] ?: 'Fuente') ?> · <?= h($affirmation['fecha_consulta'] ?: 'Sin fecha de consulta') ?></div>
                                        <div class="muted small">Fecha del dato: <?= h($affirmation['fecha_del_dato'] ?: 'no publicada') ?></div>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>

<?php
require __DIR__ . '/footer.php';