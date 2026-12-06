<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

startApp();

$pageTitle = 'P1 · Ficha de expediente';
$activePage = 'index';
$errorMessage = null;
$pdo = null;

try {
    $pdo = getPDO();
} catch (PDOException $exception) {
    error_log('PREVERIX database connection failed on index.php: ' . $exception->getCode());
    $errorMessage = 'No se pudo conectar con MySQL. Verifica app/config.php y que el servicio esté activo.';
} catch (RuntimeException $exception) {
    $errorMessage = $exception->getMessage();
}

if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrfToken();
        $action = (string) ($_POST['form_action'] ?? '');

        if ($action === 'save_expediente') {
            saveExpedition($pdo, $_POST);
            setFlash('success', 'La ficha del expediente quedó guardada.');
            redirectTo('index.php');
        }

        if ($action === 'update_action') {
            $actionId = filter_var($_POST['accion_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($actionId === false) {
                throw new ValidationException('Selecciona una acción válida.');
            }

            updateActionStatus($pdo, (int) $actionId, (string) ($_POST['estado'] ?? ''));
            setFlash('success', 'El estado de la acción fue actualizado.');
            redirectTo('index.php#plan');
        }

        if ($action === 'create_action') {
            $expedition = getActiveExpedition($pdo);

            if ($expedition === null) {
                throw new ValidationException('Primero crea la ficha del expediente.');
            }

            createAction($pdo, [
                'expediente_id' => $expedition['id'],
                'descripcion' => $_POST['descripcion'] ?? '',
                'responsable' => $_POST['responsable'] ?? '',
                'fecha_programada' => $_POST['fecha_programada'] ?? '',
                'canal' => $_POST['canal'] ?? '',
            ]);
            setFlash('success', 'La acción fue agregada al plan.');
            redirectTo('index.php#plan');
        }

        throw new ValidationException('La acción solicitada no es válida.');
    } catch (ConflictException $exception) {
        http_response_code(409);
        $errorMessage = $exception->getMessage();
    } catch (ValidationException $exception) {
        http_response_code(422);
        $errorMessage = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('PREVERIX database write failed on index.php: ' . $exception->getCode());
        http_response_code(500);
        $errorMessage = 'No se pudo guardar el cambio. Revisa los datos e inténtalo otra vez.';
    }
}

$expedition = null;
$cells = [];
$actions = [];

if ($pdo instanceof PDO) {
    $expedition = getActiveExpedition($pdo);

    if ($expedition !== null) {
        $cellStatement = $pdo->prepare(
            'SELECT * FROM celda_matriz WHERE expediente_id = :expediente_id ORDER BY id',
        );
        $cellStatement->execute(['expediente_id' => $expedition['id']]);
        $cells = $cellStatement->fetchAll();

        $cargoStatement = $pdo->prepare(
            'SELECT c.id, c.codigo, c.titulo_original, c.titulo_traduccion,
                    c.familia_funcional, c.nivel,
                    c.estado_evidencia AS cargo_evidencia, c.estado_vigencia AS cargo_vigencia,
                    p.identificador, v.tipo_autoridad,
                    a.estado_evidencia AS afirmacion_evidencia,
                    a.estado_vigencia AS afirmacion_vigencia,
                    f.fecha_consulta, f.fecha_del_dato
             FROM cargo c
             LEFT JOIN vinculo v ON v.cargo_id = c.id
             LEFT JOIN persona p ON p.id = v.persona_id
             LEFT JOIN afirmacion a ON a.cargo_id = c.id AND a.es_historico = 0
             LEFT JOIN fuente f ON f.id = a.fuente_id
             WHERE c.organizacion_id = :organizacion_id
             ORDER BY c.familia_funcional, c.nivel, c.id, p.id, a.id',
        );
        $cargoStatement->execute(['organizacion_id' => $expedition['organizacion_id']]);
        $cargoRows = $cargoStatement->fetchAll();

        foreach ($cells as &$cell) {
            $cell['items'] = [];

            foreach ($cargoRows as $cargoRow) {
                if (
                    $cargoRow['familia_funcional'] === $cell['familia_funcional']
                    && $cargoRow['nivel'] === $cell['nivel']
                ) {
                    $key = implode(':', [
                        $cargoRow['id'],
                        $cargoRow['identificador'] ?? 'sin-persona',
                    ]);
                    $cell['items'][$key] = $cargoRow;
                }
            }
        }
        unset($cell);

        $actionStatement = $pdo->prepare(
            'SELECT * FROM accion WHERE expediente_id = :expediente_id ORDER BY orden, id',
        );
        $actionStatement->execute(['expediente_id' => $expedition['id']]);
        $actions = $actionStatement->fetchAll();
    }
}

require __DIR__ . '/header.php';
?>

<?php if ($errorMessage !== null): ?>
    <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
<?php endif; ?>

<?php if ($expedition !== null): ?>
    <section class="overview-band" aria-label="Resumen del expediente activo">
        <div class="overview-main">
            <p class="section-kicker">Ficha en curso</p>
            <h2><?= h($expedition['cliente']) ?></h2>
            <p><?= h($expedition['objetivo']) ?></p>
        </div>
        <div class="overview-value">
            <span>Ruta</span>
            <strong><?= h($expedition['ruta_activa']) ?></strong>
        </div>
        <div class="overview-value">
            <span>País</span>
            <strong><?= h($expedition['pais']) ?></strong>
        </div>
        <div class="overview-value">
            <span>Modo</span>
            <strong><?= h($expedition['modo']) ?></strong>
        </div>
    </section>

    <section class="section" aria-labelledby="ficha-title">
        <div class="section-header">
            <div>
                <h2 id="ficha-title">Ficha inicial</h2>
                <p>Un expediente activo a la vez. Puedes actualizar sus datos sin abrir uno paralelo.</p>
            </div>
        </div>
        <form class="panel panel-body" method="post" action="index.php">
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="form_action" value="save_expediente">
            <input type="hidden" name="expediente_id" value="<?= h($expedition['id']) ?>">
            <div class="form-grid">
                <div class="field">
                    <label for="cliente">Cliente</label>
                    <input id="cliente" name="cliente" maxlength="255" required value="<?= h($_POST['cliente'] ?? $expedition['cliente']) ?>">
                </div>
                <div class="field">
                    <label for="pais">País</label>
                    <input id="pais" name="pais" maxlength="100" required value="<?= h($_POST['pais'] ?? $expedition['pais']) ?>">
                </div>
                <div class="field field-full">
                    <label for="oferta">Oferta</label>
                    <textarea id="oferta" name="oferta" required><?= h($_POST['oferta'] ?? $expedition['oferta']) ?></textarea>
                </div>
                <div class="field field-full">
                    <label for="objetivo">Objetivo del expediente</label>
                    <textarea id="objetivo" name="objetivo" required><?= h($_POST['objetivo'] ?? $expedition['objetivo']) ?></textarea>
                </div>
                <div class="field">
                    <label for="ruta_activa">Ruta activa</label>
                    <select id="ruta_activa" name="ruta_activa">
                        <?php foreach (['R00', 'R01'] as $route): ?>
                            <option value="<?= h($route) ?>" <?= h($expedition['ruta_activa'] === $route ? 'selected' : '') ?>>
                                <?= h($route) ?><?= h($route === 'R01' ? ' · Primera cotización' : ' · Conocer la organización') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small>R01 requiere un cargo con evidencia oficial vigente.</small>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit">Guardar ficha</button>
                <span class="muted small">Profundidad estándar · reporte web</span>
            </div>
        </form>
    </section>

    <section class="section" aria-labelledby="matrix-title">
        <div class="section-header">
            <div>
                <h2 id="matrix-title">Matriz de investigación</h2>
                <p>Nueve celdas para orientar la búsqueda; cobertura no significa que la evidencia sea oficial.</p>
            </div>
            <a class="button secondary" href="cargos.php">Ver mapa de cargos</a>
        </div>
        <div class="matrix-wrap">
            <table class="matrix">
                <thead>
                <tr>
                    <th scope="col">Nivel</th>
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
                            foreach ($cells as $candidate) {
                                if ($candidate['familia_funcional'] === $family && $candidate['nivel'] === $level) {
                                    $cell = $candidate;
                                    break;
                                }
                            }
                            ?>
                            <td>
                                <?php if ($cell === null): ?>
                                    <div class="matrix-cell is-empty">Celda pendiente de inicialización.</div>
                                <?php else: ?>
                                    <div class="matrix-cell <?= h((int) $cell['cubierta'] === 1 ? 'is-covered' : 'is-empty') ?>">
                                        <div class="matrix-cell-head">
                                            <span class="cell-priority">Prioridad <?= h($cell['prioridad']) ?></span>
                                            <span class="cell-state <?= h((int) $cell['cubierta'] === 1 ? 'is-covered' : '') ?>">
                                                <?= h((int) $cell['cubierta'] === 1 ? 'Con registros' : 'Sin cobertura') ?>
                                            </span>
                                        </div>
                                        <?php if ($cell['items'] === []): ?>
                                            <span class="muted small">Sin cargos registrados.</span>
                                        <?php else: ?>
                                            <?php foreach ($cell['items'] as $item): ?>
                                                <div class="matrix-item">
                                                    <strong><?= h($item['titulo_traduccion'] ?: $item['titulo_original']) ?></strong>
                                                    <span>
                                                        <?= h($item['identificador'] ?: 'Sin persona vinculada') ?>
                                                        <?= $item['tipo_autoridad'] ? ' · ' . h($item['tipo_autoridad']) : '' ?>
                                                    </span>
                                                    <?php if ($item['afirmacion_evidencia'] !== null): ?>
                                                        <span>
                                                            <?= h($item['afirmacion_evidencia']) ?> · <?= h($item['afirmacion_vigencia']) ?>
                                                            · consulta <?= h(formattedDate($item['fecha_consulta'])) ?>
                                                            · dato <?= h(formattedDate($item['fecha_del_dato'])) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="section" id="plan" aria-labelledby="plan-title">
        <div class="section-header">
            <div>
                <h2 id="plan-title">Plan de acción</h2>
                <p>Acciones de prospección y validación manual; no se envían mensajes automáticamente.</p>
            </div>
        </div>
        <?php if ($actions === []): ?>
            <div class="panel empty-state">Aún no hay acciones. Agrega el primer paso del plan.</div>
        <?php else: ?>
            <ol class="action-list">
                <?php foreach ($actions as $action): ?>
                    <li class="action-row">
                        <span class="action-order"><?= h($action['orden']) ?></span>
                        <div>
                            <div class="action-description"><?= h($action['descripcion']) ?></div>
                            <span class="action-meta">
                                <?= h($action['responsable'] ?: 'Responsable pendiente') ?>
                                · <?= h(formattedDate($action['fecha_programada'])) ?>
                                <?= $action['canal'] ? ' · ' . h($action['canal']) : '' ?>
                            </span>
                        </div>
                        <form class="status-form" method="post" action="index.php#plan">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="form_action" value="update_action">
                            <input type="hidden" name="accion_id" value="<?= h($action['id']) ?>">
                            <label class="sr-only" for="estado-<?= h($action['id']) ?>">Estado de acción <?= h($action['orden']) ?></label>
                            <select id="estado-<?= h($action['id']) ?>" name="estado">
                                <?php foreach (['pendiente', 'en_progreso', 'completada'] as $status): ?>
                                    <option value="<?= h($status) ?>" <?= h($action['estado'] === $status ? 'selected' : '') ?>>
                                        <?= h(str_replace('_', ' ', $status)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="secondary">Actualizar</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <section class="section" aria-labelledby="new-action-title">
        <div class="panel panel-body">
            <div class="section-header">
                <div>
                    <h2 id="new-action-title">Agregar una acción</h2>
                    <p>Las nuevas acciones comienzan en estado pendiente.</p>
                </div>
            </div>
            <form method="post" action="index.php#plan">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="form_action" value="create_action">
                <div class="form-grid">
                    <div class="field field-full">
                        <label for="descripcion">Descripción</label>
                        <textarea id="descripcion" name="descripcion" maxlength="65535" required></textarea>
                    </div>
                    <div class="field">
                        <label for="responsable">Responsable</label>
                        <input id="responsable" name="responsable" maxlength="255">
                    </div>
                    <div class="field">
                        <label for="fecha_programada">Fecha programada</label>
                        <input id="fecha_programada" name="fecha_programada" type="date">
                    </div>
                    <div class="field field-full">
                        <label for="canal">Canal de trabajo</label>
                        <input id="canal" name="canal" maxlength="255" placeholder="Portal oficial, revisión interna…">
                    </div>
                </div>
                <div class="form-actions"><button type="submit">Agregar al plan</button></div>
            </form>
        </div>
    </section>
<?php else: ?>
    <section class="panel panel-body">
        <h2>Crear ficha del expediente</h2>
        <p>Completa cliente, país, oferta y objetivo. Al guardar se crearán las nueve celdas de investigación.</p>
        <form method="post" action="index.php">
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="form_action" value="save_expediente">
            <div class="form-grid">
                <div class="field">
                    <label for="cliente">Cliente</label>
                    <input id="cliente" name="cliente" maxlength="255" required value="<?= h($_POST['cliente'] ?? 'Minera Las Bambas') ?>">
                </div>
                <div class="field">
                    <label for="pais">País</label>
                    <input id="pais" name="pais" maxlength="100" required value="<?= h($_POST['pais'] ?? 'Perú') ?>">
                </div>
                <div class="field field-full">
                    <label for="oferta">Oferta</label>
                    <textarea id="oferta" name="oferta" required><?= h($_POST['oferta'] ?? '') ?></textarea>
                </div>
                <div class="field field-full">
                    <label for="objetivo">Objetivo del expediente</label>
                    <textarea id="objetivo" name="objetivo" required><?= h($_POST['objetivo'] ?? '') ?></textarea>
                </div>
            </div>
            <div class="form-actions"><button type="submit">Crear expediente</button></div>
        </form>
    </section>
<?php endif; ?>

<?php
require __DIR__ . '/footer.php';
