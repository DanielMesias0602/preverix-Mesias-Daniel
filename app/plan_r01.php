<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

const PLAN_R01_ADVERTENCIA = 'El plan no garantiza una solicitud de cotización.';
const PLAN_R01_HITOS = ['registro', 'categoria', 'interlocutor', 'presentacion', 'evaluacion', 'cotizacion'];
const PLAN_R01_ENUM = ['alta', 'media', 'baja'];
const PLAN_R01_ESTADOS_EVIDENCIA = [
    'Confirmado por el cliente',
    'Corroborado por fuentes independientes',
    'Declarado por el profesional',
    'Reportado por tercero',
    'Sugerido por PREVERIX',
    'Pendiente o en conflicto',
    'Sin evidencia',
];

function planR01NormalizarHito(mixed $hito): ?string
{
    if (!is_string($hito)) {
        return null;
    }

    $normalized = strtolower(trim($hito));

    return match ($normalized) {
        'registro' => 'registro',
        'categoria', 'categoría' => 'categoria',
        'interlocutor', 'interlocutores' => 'interlocutor',
        'presentacion', 'presentación' => 'presentacion',
        'evaluacion', 'evaluación' => 'evaluacion',
        'cotizacion', 'cotización', 'solicitud_cotizacion', 'solicitud-cotizacion', 'rfq' => 'cotizacion',
        default => null,
    };
}

function planR01InferirHito(array $step, int $index, array $hitosCubiertos): ?string
{
    $text = strtolower(
        (string) ($step['accion'] ?? '') . ' '
        . (string) ($step['cargo_o_canal'] ?? ''),
    );

    $patterns = [
        'cotizacion' => '/\b(cotizaci[oó]n|rfq)\b/iu',
        'evaluacion' => '/\b(evaluaci[oó]n|homologaci[oó]n)\b/iu',
        'presentacion' => '/\b(presentaci[oó]n|propuesta|brochure)\b/iu',
        'interlocutor' => '/\b(interlocutor|contacto|decisor)\b/iu',
        'categoria' => '/\b(categor[ií]a|cat[aá]logo|suministro)\b/iu',
        'registro' => '/\b(registro|registrar|portal|alta)\b/iu',
    ];

    foreach ($patterns as $hito => $pattern) {
        if (preg_match($pattern, $text) === 1) {
            return $hito;
        }
    }

    foreach (PLAN_R01_HITOS as $hito) {
        if (!isset($hitosCubiertos[$hito]) && $index === array_search($hito, PLAN_R01_HITOS, true)) {
            return $hito;
        }
    }

    return PLAN_R01_HITOS[$index % count(PLAN_R01_HITOS)];
}

function planR01Longitud(string $value): int
{
    $matched = preg_match_all('/./us', $value, $characters);

    if ($matched === false) {
        throw new ValidationException('El JSON contiene texto que no es UTF-8 válido.');
    }

    return $matched;
}

function validarPlanR01(string $json): array
{
    if (strlen($json) > 65536) {
        throw new ValidationException('El JSON del plan supera el máximo de 65536 bytes.');
    }

    try {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new ValidationException('El JSON no es válido: ' . $exception->getMessage());
    }

    if (!is_array($decoded) || array_is_list($decoded)) {
        throw new ValidationException('El JSON debe ser un objeto con plan_r01, vacios_que_limitan_el_plan y advertencia.');
    }

    $allowedRootKeys = ['plan_r01', 'vacios_que_limitan_el_plan', 'advertencia', 'expediente_id'];

    if (array_diff(array_keys($decoded), $allowedRootKeys) !== []) {
        throw new ValidationException('El JSON contiene campos raíz no permitidos.');
    }

    if (!isset($decoded['plan_r01']) || !is_array($decoded['plan_r01']) || !array_is_list($decoded['plan_r01'])) {
        throw new ValidationException('El campo plan_r01 debe ser un array de pasos.');
    }

    $totalPasos = count($decoded['plan_r01']);

    if ($totalPasos < 5 || $totalPasos > 8) {
        throw new ValidationException('plan_r01 debe contener entre 5 y 8 pasos.');
    }

    if (
        !isset($decoded['vacios_que_limitan_el_plan'])
        || !is_array($decoded['vacios_que_limitan_el_plan'])
        || !array_is_list($decoded['vacios_que_limitan_el_plan'])
        || count($decoded['vacios_que_limitan_el_plan']) > 9
    ) {
        throw new ValidationException('vacios_que_limitan_el_plan debe ser un array de hasta 9 celdas.');
    }

    foreach ($decoded['vacios_que_limitan_el_plan'] as $cell) {
        if (!is_string($cell) || trim($cell) === '' || planR01Longitud($cell) > 500) {
            throw new ValidationException('Cada vacío debe ser texto no vacío de hasta 500 caracteres.');
        }
    }

    if (($decoded['advertencia'] ?? null) !== PLAN_R01_ADVERTENCIA) {
        throw new ValidationException('La advertencia debe ser exactamente: "' . PLAN_R01_ADVERTENCIA . '"');
    }

    if (
        array_key_exists('expediente_id', $decoded)
        && (!is_int($decoded['expediente_id']) || $decoded['expediente_id'] < 1)
    ) {
        throw new ValidationException('expediente_id debe ser un entero positivo.');
    }

    $allowedStepKeys = [
        'paso',
        'hito',
        'accion',
        'cargo_o_canal',
        'pertinencia',
        'confianza',
        'afirmaciones_citadas',
        'es_verificacion',
        'simulado',
    ];
    $coveredMilestones = [];

    foreach ($decoded['plan_r01'] as $index => $step) {
        $stepNumber = $index + 1;

        if (!is_array($step) || array_is_list($step)) {
            throw new ValidationException("El paso {$stepNumber} debe ser un objeto.");
        }

        if (array_diff(array_keys($step), $allowedStepKeys) !== []) {
            throw new ValidationException("El paso {$stepNumber} contiene campos no permitidos.");
        }

        if (($step['paso'] ?? null) !== $stepNumber) {
            throw new ValidationException("El paso {$stepNumber} debe llevar ese número consecutivo en el campo paso.");
        }

        if (array_key_exists('hito', $step)) {
            $hito = planR01NormalizarHito($step['hito']);

            if ($hito === null) {
                throw new ValidationException("El paso {$stepNumber} debe indicar un hito R01 válido.");
            }

            $step['hito'] = $hito;
            $decoded['plan_r01'][$index]['hito'] = $hito;
        } else {
            $hito = planR01InferirHito($step, $index, $coveredMilestones);

            if ($hito === null) {
                throw new ValidationException("El paso {$stepNumber} no permite inferir un hito R01 válido.");
            }

            $step['hito'] = $hito;
            $decoded['plan_r01'][$index]['hito'] = $hito;
        }

        $coveredMilestones[$hito] = true;

        foreach (['accion' => 1000, 'cargo_o_canal' => 500] as $field => $maximumLength) {
            if (
                !isset($step[$field])
                || !is_string($step[$field])
                || trim($step[$field]) === ''
                || planR01Longitud($step[$field]) > $maximumLength
            ) {
                throw new ValidationException("El paso {$stepNumber} debe incluir {$field} como texto de hasta {$maximumLength} caracteres.");
            }
        }

        if (
            !isset($step['afirmaciones_citadas'])
            || !is_array($step['afirmaciones_citadas'])
            || !array_is_list($step['afirmaciones_citadas'])
            || $step['afirmaciones_citadas'] === []
        ) {
            throw new ValidationException("El paso {$stepNumber} debe incluir afirmaciones_citadas como un array no vacío de IDs.");
        }

        foreach ($step['afirmaciones_citadas'] as $affirmationId) {
            if (!is_int($affirmationId) || $affirmationId < 1) {
                throw new ValidationException("El paso {$stepNumber} contiene un ID inválido en afirmaciones_citadas.");
            }
        }

        foreach (['es_verificacion', 'simulado'] as $booleanField) {
            if (!is_bool($step[$booleanField] ?? null)) {
                throw new ValidationException("El paso {$stepNumber} debe incluir {$booleanField} como booleano.");
            }
        }

        if (
            !in_array($step['pertinencia'] ?? null, PLAN_R01_ENUM, true)
            || (
                !in_array($step['confianza'] ?? null, PLAN_R01_ENUM, true)
                && !in_array($step['confianza'] ?? null, PLAN_R01_ESTADOS_EVIDENCIA, true)
            )
            || str_contains(strtolower((string) ($step['pertinencia'] ?? '')), 'confianza')
            || str_contains(strtolower((string) ($step['confianza'] ?? '')), 'pertinencia')
        ) {
            throw new ValidationException("El paso {$stepNumber} debe separar pertinencia y confianza; ambos campos aceptan alta, media o baja.");
        }
    }

    if (count($coveredMilestones) !== count(PLAN_R01_HITOS)) {
        throw new ValidationException('El plan_r01 debe cubrir los seis hitos: registro, categoria, interlocutor, presentacion, evaluacion y cotizacion.');
    }

    return $decoded;
}

function validarCitasPlanR01(PDO $pdo, array $plan): void
{
    $citedIds = [];

    foreach ($plan['plan_r01'] as $step) {
        $citedIds = array_merge($citedIds, $step['afirmaciones_citadas']);
    }

    $citedIds = array_values(array_unique($citedIds));
    $placeholders = implode(', ', array_fill(0, count($citedIds), '?'));
    $citationStatement = $pdo->prepare(
        "SELECT id FROM afirmacion WHERE es_historico = 0 AND id IN ({$placeholders})",
    );
    $citationStatement->execute($citedIds);
    $existingIds = array_map('intval', $citationStatement->fetchAll(PDO::FETCH_COLUMN));
    $missingIds = array_values(array_diff($citedIds, $existingIds));

    if ($missingIds !== []) {
        throw new ValidationException(
            'Las afirmaciones citadas no existen o son históricas: ' . implode(', ', $missingIds) . '.',
        );
    }
}

function guardarPlanR01(PDO $pdo, int $expedienteId, array $plan): int
{
    validarCitasPlanR01($pdo, $plan);

    $pdo->beginTransaction();

    try {
        $planStatement = $pdo->prepare(
            'INSERT INTO plan_r01 (expediente_id, vacios_que_limitan_el_plan, advertencia)
             VALUES (:expediente_id, :vacios, :advertencia)',
        );
        $planStatement->execute([
            'expediente_id' => $expedienteId,
            'vacios' => json_encode(
                $plan['vacios_que_limitan_el_plan'],
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            ),
            'advertencia' => $plan['advertencia'],
        ]);
        $planId = (int) $pdo->lastInsertId();
        $actionStatement = $pdo->prepare(
            'INSERT INTO plan_r01_accion (
                plan_r01_id, paso, hito, accion, cargo_o_canal, pertinencia, confianza,
                afirmaciones_citadas, es_verificacion, simulado, estado
             ) VALUES (
                :plan_r01_id, :paso, :hito, :accion, :cargo_o_canal, :pertinencia, :confianza,
                :afirmaciones_citadas, :es_verificacion, :simulado, \'pendiente\'
             )',
        );

        foreach ($plan['plan_r01'] as $step) {
            $actionStatement->execute([
                'plan_r01_id' => $planId,
                'paso' => $step['paso'],
                'hito' => $step['hito'],
                'accion' => trim($step['accion']),
                'cargo_o_canal' => trim($step['cargo_o_canal']),
                'pertinencia' => $step['pertinencia'],
                'confianza' => $step['confianza'],
                'afirmaciones_citadas' => json_encode(
                    $step['afirmaciones_citadas'],
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                ),
                'es_verificacion' => $step['es_verificacion'] ? 1 : 0,
                'simulado' => $step['simulado'] ? 1 : 0,
            ]);
        }

        $pdo->commit();

        return $planId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    startApp();

    $pageTitle = 'Plan R01';
    $activePage = 'plan_r01';
    $errorMessage = null;
    $pdo = null;
    $expedition = null;
    $preview = null;
    $inputJson = '';
    $acceptedPlan = null;
    $acceptedActions = [];

    try {
        $pdo = getPDO();
        $expedition = getActiveExpedition($pdo);

        if ($expedition !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrfToken();
            $formAction = is_string($_POST['form_action'] ?? null) ? $_POST['form_action'] : '';
            $inputJson = is_string($_POST['plan_json'] ?? null) ? $_POST['plan_json'] : '';

            if (!in_array($formAction, ['validate_plan', 'accept_plan'], true)) {
                throw new ValidationException('La acción solicitada no es válida.');
            }

            $preview = validarPlanR01($inputJson);
            validarCitasPlanR01($pdo, $preview);

            if (
                isset($preview['expediente_id'])
                && $preview['expediente_id'] !== (int) $expedition['id']
            ) {
                throw new ValidationException('El expediente_id del JSON no coincide con el expediente activo.');
            }

            if ($formAction === 'accept_plan') {
                guardarPlanR01($pdo, (int) $expedition['id'], $preview);
                setFlash('success', 'El plan R01 fue aceptado y guardado con sus acciones pendientes.');
                redirectTo('plan_r01.php');
            }
        }

        if ($expedition !== null) {
            $latestPlanStatement = $pdo->prepare(
                'SELECT id, vacios_que_limitan_el_plan, advertencia, creado_en
                 FROM plan_r01
                 WHERE expediente_id = :expediente_id
                 ORDER BY creado_en DESC, id DESC
                 LIMIT 1',
            );
            $latestPlanStatement->execute(['expediente_id' => $expedition['id']]);
            $acceptedPlan = $latestPlanStatement->fetch() ?: null;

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
    } catch (ValidationException $exception) {
        http_response_code(422);
        $errorMessage = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('PREVERIX plan R01 failed: ' . $exception->getCode());
        http_response_code(500);
        $errorMessage = 'No se pudo consultar o guardar el plan R01. Verifica el esquema de MySQL.';
    } catch (RuntimeException $exception) {
        $errorMessage = $exception->getMessage();
    }

    require __DIR__ . '/header.php';
    ?>

    <?php if ($errorMessage !== null): ?>
        <div class="notice notice-error" role="alert"><?= h($errorMessage) ?></div>
    <?php endif; ?>

    <?php if ($expedition === null): ?>
        <div class="panel empty-state">No hay un expediente activo para importar un plan.</div>
    <?php else: ?>
        <section class="section">
            <div class="section-header">
                <div>
                    <h2>Importar plan del agente</h2>
                    <p>Pega el JSON generado en VS Code. El plan se valida en PHP y no se ejecuta ninguna llamada a IA.</p>
                </div>
            </div>
            <form class="panel panel-body plan-card" method="post" action="plan_r01.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="form_action" value="validate_plan">
                <div class="field">
                    <label for="plan_json">JSON del plan R01</label>
                    <textarea id="plan_json" name="plan_json" maxlength="65536" required><?= h($inputJson) ?></textarea>
                </div>
                <button type="submit">Validar y previsualizar</button>
            </form>
        </section>

        <?php if ($preview !== null): ?>
            <section class="section">
                <div class="section-header">
                    <div>
                        <h2>Vista previa del plan</h2>
                        <p>Se verificaron los seis hitos de R01, las citas y la separación entre pertinencia y confianza.</p>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th scope="col">Paso / hito</th>
                            <th scope="col">Acción</th>
                            <th scope="col">Cargo o canal</th>
                            <th scope="col">Pertinencia</th>
                            <th scope="col">Confianza</th>
                            <th scope="col">Afirmaciones</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($preview['plan_r01'] as $step): ?>
                            <tr>
                                <td><?= h($step['paso']) ?> · <?= h($step['hito']) ?></td>
                                <td><?= h($step['accion']) ?></td>
                                <td><?= h($step['cargo_o_canal']) ?></td>
                                <td><span class="badge badge-suggested"><?= h($step['pertinencia']) ?></span></td>
                                <td><span class="badge badge-pending"><?= h($step['confianza']) ?></span></td>
                                <td><?= h(implode(', ', array_map(static fn (int $id): string => '#' . $id, $step['afirmaciones_citadas']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="notice notice-warning"><?= h($preview['advertencia']) ?></p>
                <p><strong>Vacíos que limitan el plan:</strong>
                    <?= h($preview['vacios_que_limitan_el_plan'] === [] ? 'Ninguno' : implode('; ', $preview['vacios_que_limitan_el_plan'])) ?>
                </p>
                <form method="post" action="plan_r01.php">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="form_action" value="accept_plan">
                    <textarea name="plan_json" hidden><?= h($inputJson) ?></textarea>
                    <button type="submit">Aceptar plan</button>
                </form>
            </section>
        <?php endif; ?>

        <section class="section">
            <div class="section-header">
                <div>
                    <h2>Último plan aceptado</h2>
                    <p>Las acciones se guardan con estado pendiente y no se ejecutan automáticamente.</p>
                </div>
                <?php if ($acceptedPlan !== null): ?>
                    <a class="button secondary" href="reporte_r01.php">Ver reporte imprimible</a>
                <?php endif; ?>
            </div>
            <?php if ($acceptedPlan === null): ?>
                <div class="panel empty-state">Todavía no se ha aceptado ningún plan R01.</div>
            <?php else: ?>
                <p>Guardado <?= h($acceptedPlan['creado_en']) ?> ·
                    Vacíos que limitan el plan:
                    <?= h(implode('; ', json_decode($acceptedPlan['vacios_que_limitan_el_plan'], true) ?: [])) ?>
                </p>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th scope="col">Paso / hito</th>
                            <th scope="col">Acción</th>
                            <th scope="col">Cargo o canal</th>
                            <th scope="col">Pertinencia / confianza</th>
                            <th scope="col">Citas / estado</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($acceptedActions as $action): ?>
                            <?php $citations = json_decode($action['afirmaciones_citadas'], true) ?: []; ?>
                            <tr>
                                <td><?= h($action['paso']) ?> · <?= h($action['hito']) ?></td>
                                <td><?= h($action['accion']) ?><?= (int) $action['es_verificacion'] === 1 ? ' · Verificación' : '' ?></td>
                                <td><?= h($action['cargo_o_canal']) ?></td>
                                <td>
                                    <span class="badge badge-suggested"><?= h($action['pertinencia']) ?></span>
                                    <span class="badge badge-pending"><?= h($action['confianza']) ?></span>
                                </td>
                                <td>
                                    <?= h(implode(', ', array_map(static fn (int $id): string => '#' . $id, $citations))) ?>
                                    · <?= h($action['estado']) ?>
                                    <?php if ((int) $action['simulado'] === 1): ?>
                                        · <span class="badge badge-demo">Simulado</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php
    require __DIR__ . '/footer.php';
}