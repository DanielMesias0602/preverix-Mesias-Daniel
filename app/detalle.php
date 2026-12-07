<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

startApp();

$pageTitle = 'P3 · Detalle con evidencia';
$activePage = 'detalle';
$errorMessage = null;
$pdo = null;
$selectedType = is_string($_GET['tipo'] ?? null) ? (string) $_GET['tipo'] : '';
$selectedId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$record = null;
$cargoOptions = [];
$personOptions = [];
$linkedCargoRows = [];
$affirmationsByAttribute = [];

try {
    $pdo = getPDO();
} catch (PDOException $exception) {
    error_log('PREVERIX database connection failed on detalle.php: ' . $exception->getCode());
    $errorMessage = 'No se pudo conectar con MySQL. Verifica app/config.php y que el servicio esté activo.';
} catch (RuntimeException $exception) {
    $errorMessage = $exception->getMessage();
}

if ($pdo instanceof PDO) {
    $cargoOptionsStatement = $pdo->prepare(
        'SELECT id, codigo, titulo_original FROM cargo ORDER BY titulo_original, id',
    );
    $cargoOptionsStatement->execute();
    $cargoOptions = $cargoOptionsStatement->fetchAll();

    $personOptionsStatement = $pdo->prepare(
        'SELECT id, identificador FROM persona ORDER BY identificador, id',
    );
    $personOptionsStatement->execute();
    $personOptions = $personOptionsStatement->fetchAll();

    if ($selectedType !== '' || $selectedId !== false) {
        if (!in_array($selectedType, ['cargo', 'persona'], true) || $selectedId === false) {
            http_response_code(400);
            $errorMessage = 'Selecciona un tipo de registro y un identificador válidos.';
        } else {
            $recordStatement = $pdo->prepare(
                $selectedType === 'cargo'
                    ? 'SELECT id, codigo, es_simulado, titulo_original, idioma_titulo, titulo_traduccion,
                              familia_funcional, nivel, estado_evidencia, estado_vigencia
                       FROM cargo WHERE id = :id'
                    : 'SELECT id, identificador, es_simulada, titulo_original, idioma_titulo, traduccion_es
                       FROM persona WHERE id = :id',
            );
            $recordStatement->execute(['id' => $selectedId]);
            $record = $recordStatement->fetch() ?: null;

            if ($record === null) {
                http_response_code(404);
                $errorMessage = 'No se encontró el registro seleccionado.';
            } else {
                if ($selectedType === 'persona') {
                    $linkedCargoStatement = $pdo->prepare(
                        'SELECT c.id, c.codigo, c.titulo_original, c.titulo_traduccion, v.tipo_autoridad
                         FROM vinculo v
                         LEFT JOIN cargo c ON c.id = v.cargo_id
                         WHERE v.persona_id = :persona_id
                         ORDER BY c.titulo_original, c.id',
                    );
                    $linkedCargoStatement->execute(['persona_id' => $selectedId]);
                    $linkedCargoRows = $linkedCargoStatement->fetchAll();
                }

                $affirmationStatement = $pdo->prepare(
                    'SELECT a.*, f.codigo AS fuente_codigo, f.enlace_o_documento, f.origen,
                            f.fecha_consulta, f.fecha_del_dato, anterior.version AS version_anterior
                     FROM afirmacion a
                     JOIN fuente f ON f.id = a.fuente_id
                     LEFT JOIN afirmacion anterior ON anterior.id = a.afirmacion_anterior_id
                     WHERE a.' . ($selectedType === 'cargo' ? 'cargo_id' : 'persona_id') . ' = :record_id
                     ORDER BY a.atributo, a.version, a.id',
                );
                $affirmationStatement->execute(['record_id' => $selectedId]);

                foreach ($affirmationStatement->fetchAll() as $affirmation) {
                    $affirmationsByAttribute[$affirmation['atributo']][] = $affirmation;
                }
            }
        }
    }
}

require __DIR__ . '/header.php';
?>

<?php if ($errorMessage !== null): ?>
    <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
<?php endif; ?>

<section class="section">
    <div class="section-header">
        <div>
            <h2>P3 · Seleccionar registro</h2>
            <p>Abre un cargo o una persona para revisar sus afirmaciones y fuentes.</p>
        </div>
    </div>
    <div class="detail-selectors">
        <form class="panel panel-body detail-selector" method="get" action="detalle.php">
            <input type="hidden" name="tipo" value="cargo">
            <div class="field">
                <label for="cargo_id">Cargo</label>
                <select id="cargo_id" name="id" required>
                    <option value="">Selecciona un cargo</option>
                    <?php foreach ($cargoOptions as $cargo): ?>
                        <option value="<?= h($cargo['id']) ?>" <?= h($selectedType === 'cargo' && (int) $selectedId === (int) $cargo['id'] ? 'selected' : '') ?>>
                            <?= h($cargo['codigo'] ?: 'Cargo ' . $cargo['id']) ?> · <?= h($cargo['titulo_original']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit">Ver cargo</button>
        </form>

        <form class="panel panel-body detail-selector" method="get" action="detalle.php">
            <input type="hidden" name="tipo" value="persona">
            <div class="field">
                <label for="persona_id">Persona</label>
                <select id="persona_id" name="id" required>
                    <option value="">Selecciona una persona</option>
                    <?php foreach ($personOptions as $person): ?>
                        <option value="<?= h($person['id']) ?>" <?= h($selectedType === 'persona' && (int) $selectedId === (int) $person['id'] ? 'selected' : '') ?>>
                            <?= h($person['identificador']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit">Ver persona</button>
        </form>
    </div>
</section>

<?php if ($record !== null): ?>
    <section class="section" aria-labelledby="record-title">
        <div class="section-header">
            <div>
                <h2 id="record-title"><?= h($selectedType === 'cargo' ? $record['titulo_original'] : $record['identificador']) ?></h2>
                <?php if ($selectedType === 'cargo' && str_starts_with((string) $record['codigo'], 'DEMO-')): ?>
                    <span class="badge badge-demo">Simulado</span>
                <?php elseif ($selectedType === 'persona' && str_starts_with($record['identificador'], 'DEMO-')): ?>
                    <span class="badge badge-demo">Simulado</span>
                <?php endif; ?>
            </div>
            <?php if ($selectedType === 'cargo'): ?>
                <a class="button secondary" href="cargos.php">Volver al directorio</a>
            <?php else: ?>
                <a class="button secondary" href="cargos.php#personas">Volver al directorio</a>
            <?php endif; ?>
        </div>

        <dl class="fact-grid">
            <?php if ($selectedType === 'cargo'): ?>
                <div class="fact">
                    <dt>Título original</dt>
                    <dd><?= h($record['titulo_original']) ?></dd>
                </div>
                <div class="fact">
                    <dt>Idioma del título</dt>
                    <dd><?= h($record['idioma_titulo']) ?></dd>
                </div>
                <div class="fact">
                    <dt>Traducción al español</dt>
                    <dd><?= h($record['titulo_traduccion'] ?: 'Sin traducción') ?></dd>
                </div>
                <div class="fact">
                    <dt>Familia funcional</dt>
                    <dd><?= h($record['familia_funcional']) ?></dd>
                </div>
                <div class="fact">
                    <dt>Nivel</dt>
                    <dd><?= h($record['nivel']) ?></dd>
                </div>
            <?php else: ?>
                <div class="fact">
                    <dt>Identificador</dt>
                    <dd><?= h($record['identificador']) ?></dd>
                </div>
                <?php if ($record['titulo_original'] !== null): ?>
                    <div class="fact">
                        <dt>Título original declarado</dt>
                        <dd><?= h($record['titulo_original']) ?> (<?= h($record['idioma_titulo']) ?>)</dd>
                    </div>
                    <div class="fact">
                        <dt>Traducción al español</dt>
                        <dd><?= h($record['traduccion_es'] ?: 'Sin traducción') ?></dd>
                    </div>
                <?php endif; ?>
                <div class="fact">
                    <dt>Vínculos con cargos</dt>
                    <dd>
                        <?php
                        $knownPositions = array_values(array_filter(
                            $linkedCargoRows,
                            static fn (array $link): bool => $link['id'] !== null,
                        ));
                        ?>
                        <?php if ($knownPositions === []): ?>
                            Sin cargo
                        <?php else: ?>
                            <?php foreach ($knownPositions as $position): ?>
                                <span class="detail-linked-cargo">
                                    <a href="detalle.php?tipo=cargo&amp;id=<?= h($position['id']) ?>">
                                        <?= h($position['titulo_traduccion'] ?: $position['titulo_original']) ?>
                                    </a>
                                    · <?= h($position['tipo_autoridad']) ?>
                                </span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </dd>
                </div>
            <?php endif; ?>
        </dl>
    </section>

    <section class="section" aria-labelledby="claims-title">
        <div class="section-header">
            <div>
                <h2 id="claims-title">Afirmaciones por atributo</h2>
                <p>Las versiones históricas permanecen visibles; corregir crea una fila nueva en P4.</p>
            </div>
        </div>
        <?php if ($affirmationsByAttribute === []): ?>
            <div class="panel empty-state">Este registro aún no tiene afirmaciones asociadas.</div>
        <?php else: ?>
            <div class="stack detail-attribute-list">
                <?php foreach ($affirmationsByAttribute as $attribute => $versions): ?>
                    <div class="detail-attribute">
                        <?php foreach ($versions as $affirmation): ?>
                            <?php $isHistorical = (int) $affirmation['es_historico'] === 1; ?>
                            <article class="panel detail-version <?= h($isHistorical ? 'is-historical' : 'is-current') ?>">
                                <div class="detail-version-heading">
                                    <div class="detail-version-title">
                                        <h3><?= h($attribute) ?></h3>
                                        <strong>Versión <?= h($affirmation['version']) ?></strong>
                                        <span class="badge <?= h($isHistorical ? 'badge-muted' : 'badge-positive') ?>">
                                            <?= h($isHistorical ? 'Histórica' : 'Versión actual') ?>
                                        </span>
                                        <?php if ($affirmation['afirmacion_anterior_id'] !== null): ?>
                                            <span class="muted">
                                                Anterior: versión <?= h($affirmation['version_anterior'] ?? '—') ?>
                                                (<?= h($affirmation['afirmacion_anterior_id']) ?>)
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!$isHistorical): ?>
                                        <a class="button secondary detail-version-action" href="evidencia.php?corregir=<?= h($affirmation['id']) ?>#correccion-<?= h($affirmation['id']) ?>">
                                            Corregir en P4
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <p class="detail-version-value"><?= h($affirmation['valor']) ?></p>
                                <details class="detail-version-source">
                                    <summary>Ver contenido de respaldo</summary>
                                    <p><?= h($affirmation['contenido']) ?></p>
                                </details>
                                <div class="claim-traceability">
                                    <div class="claim-meta">
                                        <span class="<?= h(statusClass($affirmation['estado_evidencia'])) ?>"><?= h($affirmation['estado_evidencia']) ?></span>
                                        <span class="<?= h(statusClass($affirmation['estado_vigencia'])) ?>"><?= h($affirmation['estado_vigencia']) ?></span>
                                        <span>Dato: <?= h(formattedDate($affirmation['fecha_del_dato'])) ?></span>
                                        <span>Consulta: <?= h($affirmation['fecha_consulta']) ?></span>
                                    </div>
                                    <p class="claim-source">
                                        <?php if (str_starts_with((string) $affirmation['fuente_codigo'], 'DEMO-')): ?>
                                            <span class="badge badge-demo">Simulado</span>
                                        <?php endif; ?>
                                        <span class="claim-source-code"><?= h($affirmation['fuente_codigo'] ?: $affirmation['origen']) ?></span>
                                        <span class="claim-source-separator" aria-hidden="true">|</span>
                                        <span class="claim-source-title">
                                            <?php $sourceUrl = safeExternalUrl($affirmation['enlace_o_documento']); ?>
                                            <?php if ($sourceUrl !== null): ?>
                                                <a href="<?= h($sourceUrl) ?>" target="_blank" rel="noopener noreferrer"><?= h($affirmation['enlace_o_documento']) ?></a>
                                            <?php else: ?>
                                                <?= h($affirmation['enlace_o_documento']) ?>
                                            <?php endif; ?>
                                        </span>
                                    </p>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php
require __DIR__ . '/footer.php';
