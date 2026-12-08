<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/extractor_ai.php';
require_once __DIR__ . '/verificador.php';

startApp();

$pageTitle = 'Extraer afirmaciones';
$activePage = 'extraer';
$pdo = null;
$sources = [];
$errorMessage = null;
$run = null;
$selectedSourceId = '';
$textoFuente = '';

try {
    $pdo = getPDO();
    $sourceStatement = $pdo->query(
        'SELECT id, codigo, origen, fecha_dato, fecha_del_dato
         FROM fuente
         ORDER BY fecha_consulta DESC, id DESC',
    );
    $sources = $sourceStatement->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('PREVERIX database read failed on extraer.php: ' . $exception->getCode());
    $errorMessage = 'No se pudo cargar la base de fuentes. Verifica app/config.php y que MySQL esté activo.';
} catch (RuntimeException $exception) {
    $errorMessage = $exception->getMessage();
}

if ($pdo instanceof PDO && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $selectedSourceId = is_scalar($_POST['fuente_id'] ?? null)
        ? (string) $_POST['fuente_id']
        : '';
    $textoFuente = is_string($_POST['texto_fuente'] ?? null)
        ? $_POST['texto_fuente']
        : '';

    try {
        verifyCsrfToken();

        $sourceId = filter_var(
            $_POST['fuente_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if ($sourceId === false) {
            throw new ValidationException('Selecciona una fuente válida.');
        }

        if (trim($textoFuente) === '') {
            throw new ValidationException('Pega el texto fuente antes de iniciar la extracción.');
        }

        if (strlen($textoFuente) > 60000) {
            throw new ValidationException('El texto fuente supera el máximo permitido de 60 000 bytes.');
        }

        $textoFuente = vr7_normalizarTextoFuente($textoFuente);

        if ($textoFuente === '') {
            throw new ValidationException('Pega el texto fuente antes de iniciar la extracción.');
        }

        $sourceCheck = $pdo->prepare('SELECT id FROM fuente WHERE id = :id');
        $sourceCheck->execute(['id' => $sourceId]);

        if ($sourceCheck->fetchColumn() === false) {
            throw new ValidationException('La fuente seleccionada ya no existe.');
        }

        $resultadoIA = extraerConIA($textoFuente);

        if (($resultadoIA['ok'] ?? false) !== true || !is_array($resultadoIA['data'] ?? null)) {
            $errorMessage = 'No se pudo completar la extracción: '
                . (string) ($resultadoIA['error'] ?? 'el proveedor no devolvió datos válidos.');
            $run = [
                'modelo_usado' => (string) ($resultadoIA['modelo_usado'] ?? ''),
                'reintentos' => (int) ($resultadoIA['reintentos'] ?? 0),
            ];
        } else {
            $resultado = procesarExtraccion($pdo, (int) $sourceId, $textoFuente, $resultadoIA);
            $proposalCount = count($resultadoIA['data']['afirmaciones']);
            $createdAffirmationIds = [];

            foreach ($resultado['aceptadas'] as $acceptedAffirmation) {
                if (isset($acceptedAffirmation['afirmacion_id'])) {
                    $createdAffirmationIds[(int) $acceptedAffirmation['afirmacion_id']] = true;
                }
            }

            $idempotentAffirmationKeys = [];

            foreach ($resultado['omitidas_idempotencia'] as $existingAffirmation) {
                $idempotentAffirmationKeys[serialize([
                    $existingAffirmation['sujeto'],
                    $existingAffirmation['atributo'],
                    $existingAffirmation['valor'],
                ])] = true;
            }

            $sourceAffirmationsStatement = $pdo->prepare(
                'SELECT id, sujeto, atributo, valor, estado_evidencia, vigencia
                 FROM afirmacion
                 WHERE fuente_id = :fuente_id
                 ORDER BY id',
            );
            $sourceAffirmationsStatement->execute(['fuente_id' => $sourceId]);
            $sourceAffirmations = $sourceAffirmationsStatement->fetchAll(PDO::FETCH_ASSOC);

            foreach ($sourceAffirmations as &$sourceAffirmation) {
                $affirmationKey = serialize([
                    $sourceAffirmation['sujeto'],
                    $sourceAffirmation['atributo'],
                    $sourceAffirmation['valor'],
                ]);
                $sourceAffirmation['origen_corrida'] = isset($createdAffirmationIds[(int) $sourceAffirmation['id']])
                    ? 'Creada en esta corrida'
                    : (isset($idempotentAffirmationKeys[$affirmationKey])
                        ? 'Ya existía por idempotencia (VR-7)'
                        : 'Ya existía antes de esta corrida');
            }
            unset($sourceAffirmation);

            $discardStatement = $pdo->prepare(
                'SELECT id, sujeto, atributo, valor, texto_literal, regla_vr, motivo, creado_en
                 FROM descarte_extraccion
                 WHERE fuente_id = :fuente_id
                 ORDER BY id DESC',
            );
            $discardStatement->execute(['fuente_id' => $sourceId]);

            $run = [
                'propuestas' => $proposalCount,
                'aceptadas' => $resultado['aceptadas'],
                'afirmaciones_fuente' => $sourceAffirmations,
                'omitidas_idempotencia' => $resultado['omitidas_idempotencia'],
                'descartadas' => count($resultado['descartadas']),
                'instrucciones_detectadas' => $resultado['instrucciones_detectadas'],
                'historial_descartes' => $discardStatement->fetchAll(PDO::FETCH_ASSOC),
                'modelo_usado' => (string) ($resultadoIA['modelo_usado'] ?? ''),
                'reintentos' => (int) ($resultadoIA['reintentos'] ?? 0),
            ];
        }
    } catch (ValidationException $exception) {
        http_response_code(422);
        $errorMessage = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('PREVERIX extraction database operation failed: ' . $exception->getCode());
        http_response_code(500);
        $errorMessage = 'No se pudo procesar la extracción en la base de datos.';
    } catch (InvalidArgumentException $exception) {
        http_response_code(422);
        $errorMessage = $exception->getMessage();
    } catch (RuntimeException $exception) {
        http_response_code(500);
        $errorMessage = $exception->getMessage();
    }
}

require __DIR__ . '/header.php';
?>

<?php if ($errorMessage !== null): ?>
    <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
<?php endif; ?>

<section class="section" aria-labelledby="extract-form-title">
    <div class="section-header">
        <div>
            <h2 id="extract-form-title">Extraer afirmaciones desde una fuente</h2>
            <p>El texto se envía al proveedor configurado y sus propuestas se verifican antes de guardarse.</p>
        </div>
    </div>

    <?php if ($sources === []): ?>
        <div class="panel empty-state">No hay fuentes registradas para seleccionar.</div>
    <?php endif; ?>

    <form class="panel panel-body" method="post" action="extraer.php">
        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
        <div class="form-grid">
            <div class="field field-full">
                <label for="fuente_id">Fuente documental registrada</label>
                <select id="fuente_id" name="fuente_id" required>
                    <option value="">Selecciona una fuente</option>
                    <?php foreach ($sources as $source): ?>
                        <?php
                        $sourceDate = $source['fecha_dato'] ?: $source['fecha_del_dato'];
                        $sourceLabel = $source['codigo'] ?: 'Fuente ' . $source['id'];
                        ?>
                        <option
                            value="<?= h($source['id']) ?>"
                            <?= h($selectedSourceId === (string) $source['id'] ? 'selected' : '') ?>
                        >
                            <?= h($sourceLabel) ?> · <?= h($source['origen']) ?> · <?= h($sourceDate ?: 'Sin fecha') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field field-full">
                <label for="texto_fuente">Texto fuente</label>
                <textarea
                    id="texto_fuente"
                    name="texto_fuente"
                    rows="7"
                    maxlength="60000"
                    required
                ><?= h($textoFuente) ?></textarea>
                <p class="muted small">Pega el contenido tal cual aparece en la fuente; máximo 60 000 bytes.</p>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" <?= h($sources === [] || !($pdo instanceof PDO) ? 'disabled' : '') ?>>
                Extraer y verificar afirmaciones
            </button>
        </div>
    </form>
</section>

<?php if ($run !== null): ?>
    <section class="section" aria-labelledby="run-summary-title">
        <div class="section-header">
            <div>
                <h2 id="run-summary-title">Resultado de la corrida</h2>
                <p>Modelo: <?= h($run['modelo_usado'] !== '' ? $run['modelo_usado'] : 'No disponible') ?>
                    · Reintentos: <?= h($run['reintentos']) ?></p>
            </div>
        </div>

        <?php if (isset($run['propuestas'])): ?>
            <div class="metric-grid">
                <article class="metric-card">
                    <span>Propuestas por el modelo</span>
                    <strong><?= h($run['propuestas']) ?></strong>
                </article>
                <article class="metric-card">
                    <span>Aceptadas (nuevas)</span>
                    <strong><?= h(count($run['aceptadas'])) ?></strong>
                </article>
                <article class="metric-card">
                    <span>Omitidas por idempotencia (VR-7)</span>
                    <strong><?= h(count($run['omitidas_idempotencia'])) ?></strong>
                </article>
                <article class="metric-card">
                    <span>Descartadas</span>
                    <strong><?= h($run['descartadas']) ?></strong>
                </article>
            </div>

            <?php if ($run['instrucciones_detectadas'] !== []): ?>
                <aside class="notice notice-warning" aria-labelledby="instructions-title">
                    <h3 id="instructions-title">Instrucciones detectadas en el texto (Texto C)</h3>
                    <p>Se reportaron como contenido de la fuente y no se obedecieron.</p>
                    <ul>
                        <?php foreach ($run['instrucciones_detectadas'] as $instruction): ?>
                            <li><code><?= h($instruction) ?></code></li>
                        <?php endforeach; ?>
                    </ul>
                </aside>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <?php if (isset($run['propuestas'])): ?>
        <section class="section" aria-labelledby="accepted-title">
            <div class="section-header">
                <div>
                    <h2 id="accepted-title">Afirmaciones aceptadas</h2>
                    <p>Incluye todas las afirmaciones guardadas para esta fuente y su relación con la corrida actual.</p>
                </div>
            </div>
            <?php if ($run['afirmaciones_fuente'] === []): ?>
                <div class="panel empty-state">No hay afirmaciones guardadas para esta fuente.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th scope="col">Sujeto</th>
                            <th scope="col">Atributo</th>
                            <th scope="col">Valor</th>
                            <th scope="col">Estado de evidencia</th>
                            <th scope="col">Vigencia</th>
                            <th scope="col">En esta corrida</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($run['afirmaciones_fuente'] as $affirmation): ?>
                            <tr>
                                <td><?= h($affirmation['sujeto']) ?></td>
                                <td><?= h($affirmation['atributo']) ?></td>
                                <td><?= h($affirmation['valor']) ?></td>
                                <td>
                                    <span class="<?= h(statusClass($affirmation['estado_evidencia'])) ?>">
                                        <?= h($affirmation['estado_evidencia']) ?>
                                    </span>
                                </td>
                                <td><?= h($affirmation['vigencia']) ?></td>
                                <td><?= h($affirmation['origen_corrida']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="section" aria-labelledby="discarded-title">
            <div class="section-header">
                <div>
                    <h2 id="discarded-title">Afirmaciones descartadas</h2>
                    <p>Historial completo de descartes guardado para la fuente seleccionada.</p>
                </div>
            </div>
            <?php if ($run['historial_descartes'] === []): ?>
                <div class="panel empty-state">No hay afirmaciones descartadas en esta fuente.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th scope="col">Sujeto</th>
                            <th scope="col">Atributo</th>
                            <th scope="col">Valor</th>
                            <th scope="col">Regla VR</th>
                            <th scope="col">Motivo</th>
                            <th scope="col">Registrado</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($run['historial_descartes'] as $discard): ?>
                            <tr>
                                <td><?= h($discard['sujeto']) ?></td>
                                <td><?= h($discard['atributo']) ?></td>
                                <td><?= h($discard['valor']) ?></td>
                                <td><?= h($discard['regla_vr']) ?></td>
                                <td><?= h($discard['motivo']) ?></td>
                                <td><?= h($discard['creado_en']) ?></td>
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
