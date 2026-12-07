<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

startApp();

$pageTitle = 'P2 · Directorio';
$activePage = 'cargos';
$errorMessage = null;
$pdo = null;

try {
    $pdo = getPDO();
} catch (PDOException $exception) {
    error_log('PREVERIX database connection failed on cargos.php: ' . $exception->getCode());
    $errorMessage = 'No se pudo conectar con MySQL. Verifica app/config.php y que el servicio esté activo.';
} catch (RuntimeException $exception) {
    $errorMessage = $exception->getMessage();
}

$familiaFilter = is_string($_GET['familia_funcional'] ?? null)
    ? (string) $_GET['familia_funcional']
    : '';
$nivelFilter = is_string($_GET['nivel'] ?? null)
    ? (string) $_GET['nivel']
    : '';
$evidenceFilter = is_string($_GET['estado_evidencia'] ?? null)
    ? (string) $_GET['estado_evidencia']
    : '';
$validityFilter = is_string($_GET['estado_vigencia'] ?? null)
    ? (string) $_GET['estado_vigencia']
    : '';

if (!in_array($familiaFilter, FAMILIAS_FUNCIONALES, true)) {
    $familiaFilter = '';
}

if (!in_array($nivelFilter, NIVELES_CARGO, true)) {
    $nivelFilter = '';
}

if (!in_array($evidenceFilter, ESTADOS_EVIDENCIA_CARGO, true)) {
    $evidenceFilter = '';
}

if (!in_array($validityFilter, ESTADOS_VIGENCIA, true)) {
    $validityFilter = '';
}

if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrfToken();
        $action = (string) ($_POST['form_action'] ?? '');

        if ($action === 'create_cargo') {
            $active = getActiveExpedition($pdo);
            $organizationId = $active['organizacion_id'] ?? null;

            if ($organizationId === null) {
                $organizationStatement = $pdo->prepare('SELECT id FROM organizacion ORDER BY id LIMIT 1');
                $organizationStatement->execute();
                $organizationId = $organizationStatement->fetchColumn();
            }

            if ($organizationId === false || $organizationId === null) {
                throw new ValidationException('Crea primero la organización del expediente.');
            }

            createSimulatedCargo($pdo, [
                'codigo' => $_POST['codigo'] ?? '',
                'organizacion_id' => $organizationId,
                'titulo_original' => $_POST['titulo_original'] ?? '',
                'idioma_titulo' => $_POST['idioma_titulo'] ?? '',
                'titulo_traduccion' => $_POST['titulo_traduccion'] ?? '',
                'familia_funcional' => $_POST['familia_funcional'] ?? '',
                'nivel' => $_POST['nivel'] ?? '',
                'estado_evidencia' => $_POST['estado_evidencia'] ?? '',
                'estado_vigencia' => $_POST['estado_vigencia'] ?? '',
            ]);
            setFlash('success', 'El cargo simulado quedó registrado.');
            redirectTo('cargos.php');
        }

        if ($action === 'create_person') {
            createSimulatedPerson($pdo, ['identificador' => $_POST['identificador'] ?? '']);
            setFlash('success', 'La persona simulada quedó registrada.');
            redirectTo('cargos.php#vinculos');
        }

        if ($action === 'create_link') {
            createPersonCargoLink($pdo, [
                'persona_id' => $_POST['persona_id'] ?? null,
                'cargo_id' => $_POST['cargo_id'] ?? null,
                'tipo_autoridad' => $_POST['tipo_autoridad'] ?? '',
            ]);
            setFlash('success', 'El vínculo quedó registrado.');
            redirectTo('cargos.php#vinculos');
        }

        throw new ValidationException('La acción solicitada no es válida.');
    } catch (ValidationException $exception) {
        http_response_code(422);
        $errorMessage = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('PREVERIX database write failed on cargos.php: ' . $exception->getCode());
        http_response_code(500);
        $errorMessage = 'No se pudo guardar el registro. Revisa los datos e inténtalo otra vez.';
    }
}

$cargos = [];
$personas = [];
$organizations = [];

if ($pdo instanceof PDO) {
    $filters = [];
    $parameters = [];
    foreach ([
        'familia_funcional' => $familiaFilter,
        'nivel' => $nivelFilter,
        'estado_evidencia' => $evidenceFilter,
        'estado_vigencia' => $validityFilter,
    ] as $column => $value) {
        if ($value !== '') {
            $filters[] = "c.$column = :$column";
            $parameters[$column] = $value;
        }
    }

    $where = $filters === [] ? '' : 'WHERE ' . implode(' AND ', $filters);
    $cargoStatement = $pdo->prepare(
        'SELECT c.*, p.id AS persona_id, p.identificador, v.tipo_autoridad
         FROM cargo c
         LEFT JOIN vinculo v ON v.cargo_id = c.id
         LEFT JOIN persona p ON p.id = v.persona_id
         ' . $where . '
         ORDER BY c.familia_funcional, c.nivel, c.id, p.id',
    );
    $cargoStatement->execute($parameters);
    $cargoRows = $cargoStatement->fetchAll();

    foreach ($cargoRows as $row) {
        $cargoId = (int) $row['id'];
        if (!isset($cargos[$cargoId])) {
            $cargos[$cargoId] = $row;
            $cargos[$cargoId]['personas'] = [];
        }

        if ($row['persona_id'] !== null) {
            $cargos[$cargoId]['personas'][] = [
                'identificador' => $row['identificador'],
                'tipo_autoridad' => $row['tipo_autoridad'],
            ];
        }
    }

    $personStatement = $pdo->prepare(
        'SELECT p.id, p.identificador, p.es_simulada,
                p.titulo_original AS persona_titulo_original,
                p.idioma_titulo AS persona_idioma_titulo,
                p.traduccion_es AS persona_traduccion_es,
                v.tipo_autoridad,
                c.id AS cargo_id, c.codigo AS cargo_codigo, c.titulo_original
         FROM persona p
         LEFT JOIN vinculo v ON v.persona_id = p.id
         LEFT JOIN cargo c ON c.id = v.cargo_id
         ORDER BY p.id, c.id',
    );
    $personStatement->execute();
    foreach ($personStatement->fetchAll() as $row) {
        $personId = (int) $row['id'];
        if (!isset($personas[$personId])) {
            $personas[$personId] = [
                'id' => $personId,
                'identificador' => $row['identificador'],
                'es_simulada' => (int) $row['es_simulada'],
                'titulo_original' => $row['persona_titulo_original'],
                'idioma_titulo' => $row['persona_idioma_titulo'],
                'traduccion_es' => $row['persona_traduccion_es'],
                'cargos' => [],
            ];
        }

        if ($row['cargo_id'] !== null) {
            $personas[$personId]['cargos'][] = [
                'id' => $row['cargo_id'],
                'codigo' => $row['cargo_codigo'],
                'titulo_original' => $row['titulo_original'],
                'tipo_autoridad' => $row['tipo_autoridad'],
            ];
        }
    }
    $personas = array_values($personas);

    $organizationStatement = $pdo->prepare('SELECT id, nombre FROM organizacion ORDER BY nombre');
    $organizationStatement->execute();
    $organizations = $organizationStatement->fetchAll();
}

require __DIR__ . '/header.php';
?>

<?php if ($errorMessage !== null): ?>
    <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
<?php endif; ?>

<section class="section">
    <div class="section-header">
        <div>
            <h2>P2 · Cargos</h2>
            <p>Los cargos existen independientemente de las personas. Los registros DEMO son ficticios.</p>
        </div>
        <span class="badge badge-suggested"><?= h(count($cargos)) ?> cargos</span>
    </div>

    <form class="filter-bar" method="get" action="cargos.php" aria-label="Filtrar directorio de cargos">
        <div class="field">
            <label for="familia_funcional">Familia funcional</label>
            <select id="familia_funcional" name="familia_funcional">
                <option value="">Todas</option>
                <?php foreach (FAMILIAS_FUNCIONALES as $family): ?>
                    <option value="<?= h($family) ?>" <?= h($familiaFilter === $family ? 'selected' : '') ?>><?= h($family) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="nivel">Nivel</label>
            <select id="nivel" name="nivel">
                <option value="">Todos</option>
                <?php foreach (NIVELES_CARGO as $level): ?>
                    <option value="<?= h($level) ?>" <?= h($nivelFilter === $level ? 'selected' : '') ?>><?= h($level) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="estado_evidencia">Estado de evidencia</label>
            <select id="estado_evidencia" name="estado_evidencia">
                <option value="">Todos</option>
                <?php foreach (ESTADOS_EVIDENCIA_CARGO as $state): ?>
                    <option value="<?= h($state) ?>" <?= h($evidenceFilter === $state ? 'selected' : '') ?>><?= h($state) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="estado_vigencia">Estado de vigencia</label>
            <select id="estado_vigencia" name="estado_vigencia">
                <option value="">Todos</option>
                <?php foreach (ESTADOS_VIGENCIA as $state): ?>
                    <option value="<?= h($state) ?>" <?= h($validityFilter === $state ? 'selected' : '') ?>><?= h($state) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit">Aplicar filtros</button>
        <a class="button secondary" href="cargos.php">Limpiar</a>
    </form>

    <?php if ($cargos === []): ?>
        <div class="panel empty-state">No hay cargos que coincidan. Ajusta los filtros o registra un cargo DEMO.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th scope="col">Cargo</th>
                    <th scope="col">Familia / nivel</th>
                    <th scope="col">Evidencia / vigencia</th>
                    <th scope="col">Titularidad</th>
                    <th scope="col">Detalle</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($cargos as $cargo): ?>
                    <tr>
                        <td>
                            <strong><?= h($cargo['titulo_original']) ?></strong>
                            <?php if ($cargo['codigo'] !== null): ?>
                                <span class="muted small"><?= h($cargo['codigo']) ?></span>
                            <?php endif; ?>
                            <?php if (str_starts_with((string) $cargo['codigo'], 'DEMO-')): ?>
                                <span class="badge badge-demo">Simulado</span>
                            <?php endif; ?>
                            <span class="muted small"><?= h($cargo['idioma_titulo']) ?> · <?= h($cargo['titulo_traduccion'] ?: 'Sin traducción') ?></span>
                        </td>
                        <td><?= h($cargo['familia_funcional']) ?><br><span class="muted small"><?= h($cargo['nivel']) ?></span></td>
                        <td>
                            <span class="<?= h(statusClass($cargo['estado_evidencia'])) ?>"><?= h($cargo['estado_evidencia']) ?></span><br>
                            <span class="<?= h(statusClass($cargo['estado_vigencia'])) ?>"><?= h($cargo['estado_vigencia']) ?></span>
                        </td>
                        <td>
                            <?php if ($cargo['personas'] === []): ?>
                                <span class="badge badge-muted">Sin titular</span>
                            <?php else: ?>
                                <?php foreach ($cargo['personas'] as $person): ?>
                                    <div><?= h($person['identificador']) ?> <span class="muted">· <?= h($person['tipo_autoridad']) ?></span></div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td><a href="detalle.php?tipo=cargo&amp;id=<?= h($cargo['id']) ?>">P3 · Ver detalle</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="section" id="personas">
    <div class="section-header">
        <div>
            <h2>P2 · Personas</h2>
            <p>La relación laboral se expresa en vínculos; no se guarda un cargo dentro de la persona.</p>
        </div>
        <span class="badge badge-pending"><?= h(count($personas)) ?> personas</span>
    </div>
    <?php if ($personas === []): ?>
        <div class="panel empty-state">No hay personas registradas.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th scope="col">Persona</th>
                    <th scope="col">Cargos vinculados</th>
                    <th scope="col">Detalle</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($personas as $person): ?>
                    <tr>
                        <td>
                            <?= h($person['identificador']) ?>
                            <?php if (str_starts_with($person['identificador'], 'DEMO-')): ?>
                                <span class="badge badge-demo">Simulado</span>
                            <?php endif; ?>
                            <?php if ($person['titulo_original'] !== null): ?>
                                <div class="muted small">
                                    <?= h($person['titulo_original']) ?> (<?= h($person['idioma_titulo']) ?>)
                                    · <?= h($person['traduccion_es'] ?: 'Sin traducción') ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($person['cargos'] === []): ?>
                                <span class="badge badge-muted">Sin cargo</span>
                            <?php else: ?>
                                <?php foreach ($person['cargos'] as $linkedCargo): ?>
                                    <div>
                                        <?= h($linkedCargo['codigo'] ?: $linkedCargo['titulo_original']) ?>
                                        <span class="muted">· <?= h($linkedCargo['tipo_autoridad']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td><a href="detalle.php?tipo=persona&amp;id=<?= h($person['id']) ?>">P3 · Ver detalle</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="section split-layout">
    <div class="panel panel-body">
        <div class="section-header">
            <div>
                <h2>Registrar cargo simulado</h2>
                <p>El título y la traducción se guardan en campos separados.</p>
            </div>
        </div>
        <form method="post" action="cargos.php">
            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="form_action" value="create_cargo">
            <div class="form-grid">
                <div class="field">
                    <label for="codigo">Código DEMO</label>
                    <input id="codigo" name="codigo" maxlength="50" pattern="DEMO-.+" placeholder="DEMO-CRG-11" required>
                </div>
                <div class="field">
                    <label for="titulo_original">Título original</label>
                    <input id="titulo_original" name="titulo_original" maxlength="500" required>
                </div>
                <div class="field">
                    <label for="idioma_titulo">Idioma</label>
                    <select id="idioma_titulo" name="idioma_titulo" required>
                        <option value="es">Español (es)</option>
                        <option value="en">Inglés (en)</option>
                    </select>
                </div>
                <div class="field">
                    <label for="titulo_traduccion">Traducción al español</label>
                    <input id="titulo_traduccion" name="titulo_traduccion" maxlength="500">
                </div>
                <div class="field">
                    <label for="familia_funcional">Familia funcional</label>
                    <select id="familia_funcional" name="familia_funcional" required>
                        <?php foreach (FAMILIAS_FUNCIONALES as $family): ?>
                            <option value="<?= h($family) ?>"><?= h($family) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="nivel">Nivel</label>
                    <select id="nivel" name="nivel" required>
                        <?php foreach (NIVELES_CARGO as $level): ?>
                            <option value="<?= h($level) ?>"><?= h($level) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="estado_evidencia">Estado de evidencia</label>
                    <select id="estado_evidencia" name="estado_evidencia" required>
                        <?php foreach (ESTADOS_EVIDENCIA_CARGO as $state): ?>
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
            <div class="form-actions"><button type="submit">Guardar cargo DEMO</button></div>
        </form>
    </div>

    <div class="stack" id="vinculos">
        <div class="panel panel-body">
            <div class="section-header">
                <div>
                    <h2>Registrar persona DEMO</h2>
                    <p>Solo se acepta un identificador ficticio; no se solicitan nombres ni contactos.</p>
                </div>
            </div>
            <form method="post" action="cargos.php#vinculos">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="form_action" value="create_person">
                <div class="field">
                    <label for="identificador">Identificador</label>
                    <input id="identificador" name="identificador" maxlength="100" pattern="DEMO-.+" placeholder="DEMO-PER-09" required>
                    <small>No se permiten correos ni números telefónicos.</small>
                </div>
                <div class="form-actions"><button type="submit">Guardar persona DEMO</button></div>
            </form>
        </div>

        <div class="panel panel-body">
            <div class="section-header">
                <div>
                    <h2>Vincular persona y cargo</h2>
                    <p>El cargo es opcional cuando todavía no está confirmado.</p>
                </div>
            </div>
            <form method="post" action="cargos.php#vinculos">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="form_action" value="create_link">
                <div class="stack">
                    <div class="field">
                        <label for="persona_id">Persona simulada</label>
                        <select id="persona_id" name="persona_id" required>
                            <option value="">Selecciona una persona</option>
                            <?php foreach ($personas as $person): ?>
                                <option value="<?= h($person['id']) ?>"><?= h($person['identificador']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="cargo_id">Cargo conocido (opcional)</label>
                        <select id="cargo_id" name="cargo_id">
                            <option value="">Sin cargo confirmado</option>
                            <?php foreach ($cargos as $cargo): ?>
                                <option value="<?= h($cargo['id']) ?>"><?= h($cargo['codigo']) ?> · <?= h($cargo['titulo_original']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="tipo_autoridad">Tipo de autoridad</label>
                        <select id="tipo_autoridad" name="tipo_autoridad" required>
                            <?php foreach (['decisor', 'influenciador', 'usuario_tecnico', 'gatekeeper', 'evaluador_comercial'] as $authority): ?>
                                <option value="<?= h($authority) ?>"><?= h(str_replace('_', ' ', $authority)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-actions"><button type="submit" <?= h($personas === [] || $cargos === [] ? 'disabled' : '') ?>>Crear vínculo</button></div>
            </form>
        </div>
    </div>
</section>

<?php
require __DIR__ . '/footer.php';
