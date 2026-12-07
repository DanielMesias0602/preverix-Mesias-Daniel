<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

startApp();

$pageTitle = 'P4 · Registrar o corregir afirmación';
$activePage = 'evidencia';
$errorMessage = null;
$pdo = null;

try {
    $pdo = getPDO();
} catch (PDOException $exception) {
    error_log('PREVERIX database connection failed on evidencia.php: ' . $exception->getCode());
    $errorMessage = 'No se pudo conectar con MySQL. Verifica app/config.php y que el servicio esté activo.';
} catch (RuntimeException $exception) {
    $errorMessage = $exception->getMessage();
}

if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrfToken();
        $action = (string) ($_POST['form_action'] ?? '');

        if ($action === 'create_source') {
            createSource($pdo, [
                'codigo' => $_POST['codigo'] ?? '',
                'enlace_o_documento' => $_POST['enlace_o_documento'] ?? '',
                'origen' => $_POST['origen'] ?? '',
                'fecha_consulta' => $_POST['fecha_consulta'] ?? '',
                'fecha_del_dato' => $_POST['fecha_del_dato'] ?? null,
            ]);
            setFlash('success', 'La fuente quedó registrada.');
            redirectTo('evidencia.php#fuentes');
        }

        if ($action === 'create_affirmation') {
            createAffirmation($pdo, [
                'fuente_id' => $_POST['fuente_id'] ?? null,
                'cargo_id' => $_POST['cargo_id'] ?? null,
                'persona_id' => $_POST['persona_id'] ?? null,
                'sujeto' => $_POST['sujeto'] ?? '',
                'atributo' => $_POST['atributo'] ?? '',
                'valor' => $_POST['valor'] ?? '',
                'contenido' => $_POST['contenido'] ?? '',
                'estado_evidencia' => $_POST['estado_evidencia'] ?? '',
                'estado_vigencia' => $_POST['estado_vigencia'] ?? 'Vigencia pendiente',
            ]);
            setFlash('success', 'La afirmación quedó guardada con su fuente asociada.');
            redirectTo('evidencia.php');
        }

        if ($action === 'new_version') {
            $previousId = filter_var(
                $_POST['afirmacion_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]],
            );

            if ($previousId === false) {
                throw new ValidationException('Selecciona una afirmación vigente para versionar.');
            }

            createNewAffirmationVersion($pdo, (int) $previousId, [
                'fuente_id' => $_POST['fuente_id'] ?? null,
                'cargo_id' => $_POST['cargo_id'] ?? null,
                'persona_id' => $_POST['persona_id'] ?? null,
                'sujeto' => $_POST['sujeto'] ?? '',
                'atributo' => $_POST['atributo'] ?? '',
                'valor' => $_POST['valor'] ?? '',
                'contenido' => $_POST['contenido'] ?? '',
                'estado_evidencia' => $_POST['estado_evidencia'] ?? '',
                'estado_vigencia' => $_POST['estado_vigencia'] ?? 'Vigencia pendiente',
            ]);
            setFlash('success', 'Se creó la nueva versión y la anterior quedó en el historial.');
            redirectTo('evidencia.php');
        }

        throw new ValidationException('La acción solicitada no es válida.');
    } catch (ValidationException $exception) {
        http_response_code(422);
        $errorMessage = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('PREVERIX database write failed on evidencia.php: ' . $exception->getCode());
        http_response_code(500);
        $errorMessage = 'No se pudo guardar el registro. Revisa los datos e inténtalo otra vez.';
    }
}

$sources = [];
$cargoOptions = [];
$personOptions = [];
$affirmations = [];
$correctionId = filter_var(
    $_GET['corregir'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]],
);
if ($correctionId === false) {
    $correctionId = null;
}
$evidenceFilter = (string) ($_GET['estado_evidencia'] ?? '');
$validityFilter = (string) ($_GET['estado_vigencia'] ?? '');

if ($pdo instanceof PDO) {
    $sourceStatement = $pdo->prepare(
        'SELECT id, codigo, enlace_o_documento, origen, fecha_consulta, fecha_del_dato
         FROM fuente ORDER BY fecha_consulta DESC, id DESC',
    );
    $sourceStatement->execute();
    $sources = $sourceStatement->fetchAll();

    $cargoStatement = $pdo->prepare('SELECT id, codigo, titulo_original FROM cargo ORDER BY titulo_original, id');
    $cargoStatement->execute();
    $cargoOptions = $cargoStatement->fetchAll();

    $personStatement = $pdo->prepare(
        "SELECT id, identificador FROM persona
         WHERE es_simulada = 1 AND identificador LIKE 'DEMO-%'
         ORDER BY identificador",
    );
    $personStatement->execute();
    $personOptions = $personStatement->fetchAll();

    $conditions = [];
    $parameters = [];

    if (in_array($evidenceFilter, ESTADOS_EVIDENCIA, true)) {
        $conditions[] = 'a.estado_evidencia = :estado_evidencia';
        $parameters['estado_evidencia'] = $evidenceFilter;
    } else {
        $evidenceFilter = '';
    }

    if (in_array($validityFilter, ESTADOS_VIGENCIA, true)) {
        $conditions[] = 'a.estado_vigencia = :estado_vigencia';
        $parameters['estado_vigencia'] = $validityFilter;
    } else {
        $validityFilter = '';
    }

    $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
    $statement = $pdo->prepare(
        "SELECT a.*, p.titulo_original AS persona_titulo_original,
                p.idioma_titulo AS persona_idioma_titulo,
                p.traduccion_es AS persona_traduccion_es,
                f.codigo AS fuente_codigo, f.enlace_o_documento, f.origen,
                f.fecha_consulta, f.fecha_del_dato,
                anterior.version AS version_anterior
         FROM afirmacion a
         JOIN fuente f ON f.id = a.fuente_id
         LEFT JOIN persona p ON p.id = a.persona_id
         LEFT JOIN afirmacion anterior ON anterior.id = a.afirmacion_anterior_id
         $where
         ORDER BY a.sujeto, a.atributo, a.version DESC, a.id DESC",
    );
    $statement->execute($parameters);
    $affirmations = $statement->fetchAll();
}

$affirmationGroups = groupAffirmationsByAttribute($affirmations);

require __DIR__ . '/header.php';
?>

<?php if ($errorMessage !== null): ?>
    <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
<?php endif; ?>

<section class="section" id="fuentes">
    <div class="section-header">
        <div>
            <h2>Fuentes registradas</h2>
            <p>La fecha de consulta es obligatoria; la fecha del dato solo se guarda cuando está publicada.</p>
        </div>
        <span class="badge badge-pending"><?= h(count($sources)) ?> fuentes</span>
    </div>
    <?php if ($sources === []): ?>
        <div class="panel empty-state">Aún no hay fuentes registradas.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table sources-table">
                <thead>
                <tr>
                    <th scope="col">Código / origen</th>
                    <th scope="col">Enlace o documento</th>
                    <th scope="col">Fecha de consulta</th>
                    <th scope="col">Fecha del dato</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($sources as $source): ?>
                    <?php $sourceUrl = safeExternalUrl($source['enlace_o_documento']); ?>
                    <tr>
                        <td>
                            <?= h($source['codigo'] ?: 'Fuente real') ?><br>
                            <?php if (str_starts_with((string) $source['codigo'], 'DEMO-')): ?>
                                <span class="badge badge-demo">Simulado</span><br>
                            <?php endif; ?>
                            <span class="muted small"><?= h($source['origen']) ?></span>
                        </td>
                        <td class="source-url-cell">
                            <?php if ($sourceUrl !== null): ?>
                                <a href="<?= h($sourceUrl) ?>" target="_blank" rel="noopener noreferrer"><?= h($source['enlace_o_documento']) ?></a>
                            <?php else: ?>
                                <?= h($source['enlace_o_documento']) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= h($source['fecha_consulta']) ?></td>
                        <td><?= h(formattedDate($source['fecha_del_dato'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="section evidence-form-layout">
    <div class="panel panel-body evidence-form-card">
        <div class="section-header">
            <div>
                <h2>Registrar fuente</h2>
                <p>Las fuentes simuladas necesitan código DEMO- y no admiten datos de contacto.</p>
            </div>
        </div>
        <form method="post" action="evidencia.php#fuentes">
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="form_action" value="create_source">
            <div class="evidence-form-fields">
                <div class="field">
                    <label for="origen">Origen</label>
                    <select id="origen" name="origen" required>
                        <?php foreach (ORIGENES_FUENTE as $origin): ?>
                            <option value="<?= h($origin) ?>"><?= h(str_replace('_', ' ', $origin)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="codigo">Código DEMO (solo para fuente simulada)</label>
                    <input id="codigo" name="codigo" maxlength="50" pattern="DEMO-.+" placeholder="DEMO-FNT-04">
                </div>
                <div class="field field-full">
                    <label for="enlace_o_documento">Enlace o nombre del documento</label>
                    <textarea id="enlace_o_documento" name="enlace_o_documento" required></textarea>
                </div>
                <div class="field">
                    <label for="fecha_consulta">Fecha de consulta</label>
                    <input id="fecha_consulta" name="fecha_consulta" type="datetime-local" value="<?= h(date('Y-m-d\TH:i')) ?>" required>
                </div>
                <div class="field">
                    <label for="fecha_del_dato">Fecha de publicación del dato (opcional)</label>
                    <input id="fecha_del_dato" name="fecha_del_dato" type="date">
                </div>
            </div>
            <div class="form-actions"><button type="submit">Guardar fuente</button></div>
        </form>
    </div>

    <div class="panel panel-body evidence-form-card">
        <div class="section-header">
            <div>
                <h2>Nueva afirmación</h2>
                <p>Debe asociarse a una fuente existente. Si la fuente no tiene fecha del dato, la vigencia será pendiente.</p>
            </div>
        </div>
        <form method="post" action="evidencia.php#afirmaciones">
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="form_action" value="create_affirmation">
            <div class="evidence-form-fields">
                <div class="field field-full">
                    <label for="fuente_id">Fuente obligatoria</label>
                    <select id="fuente_id" name="fuente_id" required>
                        <option value="">Selecciona una fuente</option>
                        <?php foreach ($sources as $source): ?>
                            <option value="<?= h($source['id']) ?>">
                                <?= h($source['codigo'] ?: 'Fuente ' . $source['id']) ?> · <?= h($source['origen']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="sujeto">Sujeto</label>
                    <input id="sujeto" name="sujeto" maxlength="255" required>
                </div>
                <div class="field">
                    <label for="atributo">Atributo</label>
                    <input id="atributo" name="atributo" maxlength="255" required>
                </div>
                <div class="field field-full">
                    <label for="valor">Valor</label>
                    <textarea id="valor" name="valor" required></textarea>
                </div>
                <div class="field field-full">
                    <label for="contenido">Contenido literal o detalle</label>
                    <textarea id="contenido" name="contenido" required></textarea>
                </div>
                <div class="field">
                    <label for="cargo_id">Cargo relacionado (opcional)</label>
                    <select id="cargo_id" name="cargo_id">
                        <option value="">Sin cargo directo</option>
                        <?php foreach ($cargoOptions as $cargo): ?>
                            <option value="<?= h($cargo['id']) ?>"><?= h($cargo['codigo'] ?: 'Cargo ' . $cargo['id']) ?> · <?= h($cargo['titulo_original']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="persona_id">Persona DEMO relacionada (opcional)</label>
                    <select id="persona_id" name="persona_id">
                        <option value="">Sin persona</option>
                        <?php foreach ($personOptions as $person): ?>
                            <option value="<?= h($person['id']) ?>"><?= h($person['identificador']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="estado_evidencia">Estado de evidencia</label>
                    <select id="estado_evidencia" name="estado_evidencia" required>
                        <?php foreach (ESTADOS_EVIDENCIA as $state): ?>
                            <option value="<?= h($state) ?>"><?= h($state) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="estado_vigencia">Estado de vigencia</label>
                    <select id="estado_vigencia" name="estado_vigencia" required>
                        <?php foreach (ESTADOS_VIGENCIA as $state): ?>
                            <option value="<?= h($state) ?>"><?= h($state) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" <?= h($sources === [] ? 'disabled' : '') ?>>Guardar afirmación</button>
            </div>
        </form>
    </div>
</section>

<section class="section" id="afirmaciones">
    <div class="section-header">
        <div>
            <h2>Base de evidencia</h2>
            <p>Las sugerencias se distinguen de los datos confirmados; las correcciones agregan una versión nueva.</p>
        </div>
        <span class="badge badge-pending"><?= h(count($affirmationGroups)) ?> atributos</span>
    </div>
    <form class="filter-bar" method="get" action="evidencia.php#afirmaciones">
        <div class="field">
            <label for="filtro-evidencia">Estado de evidencia</label>
            <select id="filtro-evidencia" name="estado_evidencia">
                <option value="">Todos</option>
                <?php foreach (ESTADOS_EVIDENCIA as $state): ?>
                    <option value="<?= h($state) ?>" <?= h($evidenceFilter === $state ? 'selected' : '') ?>><?= h($state) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="filtro-vigencia">Estado de vigencia</label>
            <select id="filtro-vigencia" name="estado_vigencia">
                <option value="">Todos</option>
                <?php foreach (ESTADOS_VIGENCIA as $state): ?>
                    <option value="<?= h($state) ?>" <?= h($validityFilter === $state ? 'selected' : '') ?>><?= h($state) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit">Filtrar</button>
        <a class="button secondary" href="evidencia.php#afirmaciones">Limpiar</a>
    </form>

    <div class="evidence-claim-list">
        <?php if ($affirmationGroups === []): ?>
            <div class="empty-state">No hay afirmaciones que coincidan con los filtros.</div>
        <?php else: ?>
            <?php foreach ($affirmationGroups as $versions): ?>
                <?php
                $affirmation = $versions[0];
                $historicalAffirmations = array_slice($versions, 1);
                $suggested = (int) $affirmation['es_sugerida_por_preverix'] === 1;
                ?>
                <article class="panel claim-card evidence-claim-card <?= h($suggested ? 'is-suggested' : '') ?>" id="afirmacion-<?= h($affirmation['id']) ?>">
                    <div class="claim-topline evidence-claim-topline">
                        <div class="evidence-claim-heading">
                            <h3><?= h($affirmation['sujeto']) ?> · <?= h($affirmation['atributo']) ?></h3>
                            <div class="claim-version-meta">
                                <span>
                                    Versión <?= h($affirmation['version']) ?> ·
                                    <?= h((int) $affirmation['es_historico'] === 1 ? 'Histórica' : 'Vigente en el historial') ?>
                                </span>
                                <?php if ($affirmation['afirmacion_anterior_id'] !== null): ?>
                                    <a href="#afirmacion-<?= h($affirmation['afirmacion_anterior_id']) ?>">
                                        Anterior: versión <?= h($affirmation['version_anterior'] ?? '—') ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="claim-statuses">
                            <span class="<?= h(statusClass($affirmation['estado_evidencia'])) ?>"><?= h($affirmation['estado_evidencia']) ?></span>
                            <span class="<?= h(statusClass($affirmation['estado_vigencia'])) ?>"><?= h($affirmation['estado_vigencia']) ?></span>
                        </div>
                    </div>
                    <p class="claim-value"><?= h($affirmation['valor']) ?></p>
                    <?php if ($affirmation['atributo'] === 'titulo' && $affirmation['persona_titulo_original'] !== null): ?>
                        <p class="muted small">
                            Título original: <?= h($affirmation['persona_titulo_original']) ?>
                            (<?= h($affirmation['persona_idioma_titulo']) ?>) ·
                            Traducción al español: <?= h($affirmation['persona_traduccion_es'] ?: 'Sin traducción') ?>
                        </p>
                    <?php endif; ?>
                    <div class="evidence-traceability">
                        <span class="evidence-traceability-item">Consulta: <?= h($affirmation['fecha_consulta']) ?></span>
                        <span class="evidence-traceability-item">Dato: <?= h(formattedDate($affirmation['fecha_del_dato'])) ?></span>
                        <span class="evidence-traceability-item">Cargo: <?= h($affirmation['cargo_id'] ?? '—') ?></span>
                        <span class="evidence-traceability-item">Persona: <?= h($affirmation['persona_id'] ?? '—') ?></span>
                        <span class="evidence-traceability-item evidence-source-item">Fuente: <?= h($affirmation['origen']) ?> ·
                        <?php $claimUrl = safeExternalUrl($affirmation['enlace_o_documento']); ?>
                        <?php if ($claimUrl !== null): ?>
                            <a href="<?= h($claimUrl) ?>" target="_blank" rel="noopener noreferrer"><?= h($affirmation['enlace_o_documento']) ?></a>
                        <?php else: ?>
                            <?= h($affirmation['enlace_o_documento']) ?>
                        <?php endif; ?>
                        </span>
                    </div>
                    <div class="claim-actions">
                        <?php if ($affirmation['estado_evidencia'] === 'Descartado'): ?>
                            <p class="notice notice-warning"><strong>Motivo / detalle:</strong> <?= h($affirmation['contenido'] ?: 'Sin motivo registrado') ?></p>
                        <?php else: ?>
                            <details class="claim-evidence-action">
                                <summary>Ver contenido de respaldo</summary>
                                <p><?= h($affirmation['contenido']) ?></p>
                            </details>
                        <?php endif; ?>
                        <?php if ((int) $affirmation['es_historico'] === 0): ?>
                            <details
                                id="correccion-<?= h($affirmation['id']) ?>"
                                class="version-form claim-correction"
                                <?= h($correctionId !== null && (int) $correctionId === (int) $affirmation['id'] ? 'open' : '') ?>
                            >
                                <summary>Corregir afirmación en P4</summary>
                                <form method="post" action="evidencia.php#afirmacion-<?= h($affirmation['id']) ?>">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="form_action" value="new_version">
                                    <input type="hidden" name="afirmacion_id" value="<?= h($affirmation['id']) ?>">
                                    <input type="hidden" name="fuente_id" value="<?= h($affirmation['fuente_id']) ?>">
                                    <input type="hidden" name="cargo_id" value="<?= h($affirmation['cargo_id'] ?? '') ?>">
                                    <input type="hidden" name="persona_id" value="<?= h($affirmation['persona_id'] ?? '') ?>">
                                    <input type="hidden" name="sujeto" value="<?= h($affirmation['sujeto']) ?>">
                                    <input type="hidden" name="atributo" value="<?= h($affirmation['atributo']) ?>">
                                    <div class="field">
                                        <label for="valor-nuevo-<?= h($affirmation['id']) ?>">Valor corregido</label>
                                        <textarea id="valor-nuevo-<?= h($affirmation['id']) ?>" name="valor" required><?= h($affirmation['valor']) ?></textarea>
                                    </div>
                                    <div class="field">
                                        <label for="contenido-nuevo-<?= h($affirmation['id']) ?>">Contenido de respaldo</label>
                                        <textarea id="contenido-nuevo-<?= h($affirmation['id']) ?>" name="contenido" required><?= h($affirmation['contenido']) ?></textarea>
                                    </div>
                                    <div class="form-grid">
                                        <div class="field">
                                            <label for="estado-nuevo-<?= h($affirmation['id']) ?>">Estado de evidencia</label>
                                            <select id="estado-nuevo-<?= h($affirmation['id']) ?>" name="estado_evidencia" required>
                                                <?php foreach (ESTADOS_EVIDENCIA as $state): ?>
                                                    <option value="<?= h($state) ?>" <?= h($affirmation['estado_evidencia'] === $state ? 'selected' : '') ?>><?= h($state) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="field">
                                            <label for="vigencia-nueva-<?= h($affirmation['id']) ?>">Estado de vigencia</label>
                                            <select id="vigencia-nueva-<?= h($affirmation['id']) ?>" name="estado_vigencia" required>
                                                <?php foreach (ESTADOS_VIGENCIA as $state): ?>
                                                    <option value="<?= h($state) ?>" <?= h($affirmation['estado_vigencia'] === $state ? 'selected' : '') ?>><?= h($state) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="form-actions"><button type="submit">Crear versión <?= h((int) $affirmation['version'] + 1) ?></button></div>
                                </form>
                            </details>
                        <?php endif; ?>
                    </div>
                    <?php if ($historicalAffirmations !== []): ?>
                        <section class="evidence-history" aria-label="Historial de versiones anteriores">
                            <h4>Historial de versiones anteriores</h4>
                            <div class="evidence-history-list">
                                <?php foreach ($historicalAffirmations as $historicalAffirmation): ?>
                                    <article class="evidence-history-row" id="afirmacion-<?= h($historicalAffirmation['id']) ?>">
                                        <strong class="evidence-history-version">
                                            Versión <?= h($historicalAffirmation['version']) ?> · Histórica
                                        </strong>
                                        <p class="evidence-history-value"><?= h($historicalAffirmation['valor']) ?></p>
                                        <div class="evidence-history-meta">
                                            <span>Dato: <?= h(formattedDate($historicalAffirmation['fecha_del_dato'])) ?></span>
                                            <span>Consulta: <?= h($historicalAffirmation['fecha_consulta']) ?></span>
                                            <span>
                                                Fuente: <?= h($historicalAffirmation['origen']) ?> ·
                                                <?php $historicalSourceUrl = safeExternalUrl($historicalAffirmation['enlace_o_documento']); ?>
                                                <?php if ($historicalSourceUrl !== null): ?>
                                                    <a href="<?= h($historicalSourceUrl) ?>" target="_blank" rel="noopener noreferrer"><?= h($historicalAffirmation['enlace_o_documento']) ?></a>
                                                <?php else: ?>
                                                    <?= h($historicalAffirmation['enlace_o_documento']) ?>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<?php
require __DIR__ . '/footer.php';
