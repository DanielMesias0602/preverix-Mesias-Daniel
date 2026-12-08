<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/auditor.php';
require_once __DIR__ . '/../app/plan_r01.php';

function day5ExpectSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . '.');
    }
}

function day5ExpectValidationError(callable $operation, string $expectedMessage): void
{
    try {
        $operation();
    } catch (ValidationException $exception) {
        day5ExpectSame($expectedMessage, $exception->getMessage(), 'The validation message should be exact.');
        return;
    }

    throw new RuntimeException('Expected validation to fail with: ' . $expectedMessage);
}

function day5ValidPlan(): array
{
    $milestones = ['registro', 'categoria', 'interlocutor', 'presentacion', 'evaluacion', 'cotizacion'];
    $steps = [];

    foreach ($milestones as $index => $milestone) {
        $steps[] = [
            'paso' => $index + 1,
            'hito' => $milestone,
            'accion' => 'Acción verificable para ' . $milestone,
            'cargo_o_canal' => 'Canal oficial',
            'pertinencia' => 'alta',
            'confianza' => 'media',
            'afirmaciones_citadas' => [1],
            'es_verificacion' => false,
            'simulado' => false,
        ];
    }

    return [
        'plan_r01' => $steps,
        'vacios_que_limitan_el_plan' => ['Compras / Profesional'],
        'advertencia' => 'El plan no garantiza una solicitud de cotización.',
    ];
}

$tests = [
    'No aplica takes precedence over recorded evidence' => static function (): void {
        day5ExpectSame(
            'No aplica',
            auditorClasificarCelda(false, [[
                'estado_evidencia' => 'Confirmado por el cliente',
                'vigencia' => 'vigente',
            ]]),
            'A non-applicable cell must not be classified as an evidence gap.',
        );
    },
    'No current affirmations classify as Sin evidencia' => static function (): void {
        day5ExpectSame(
            'Sin evidencia',
            auditorClasificarCelda(true, [[
                'estado_evidencia' => 'Confirmado por el cliente',
                'vigencia' => 'historica',
            ]]),
            'Historical affirmations must not cover a cell.',
        );
    },
    'Conflicting current and legacy validity fields do not count as current' => static function (): void {
        day5ExpectSame(
            'Sin evidencia',
            auditorClasificarCelda(true, [[
                'estado_evidencia' => 'Confirmado por el cliente',
                'vigencia' => 'vigente',
                'estado_vigencia' => 'Vencido',
            ]]),
            'A contradictory legacy validity state must not upgrade a claim to current.',
        );
    },
    'Suggested and conflicting affirmations classify as Solo sugerida' => static function (): void {
        day5ExpectSame(
            'Solo sugerida',
            auditorClasificarCelda(true, [
                ['estado_evidencia' => 'Sugerido por PREVERIX', 'vigencia' => 'vigente'],
                ['estado_evidencia' => 'Pendiente o en conflicto', 'vigencia' => 'vigente'],
            ]),
            'Suggestions and conflicts do not constitute evidence.',
        );
    },
    'Third-party affirmations classify as Evidencia parcial' => static function (): void {
        day5ExpectSame(
            'Evidencia parcial',
            auditorClasificarCelda(true, [[
                'estado_evidencia' => 'Reportado por tercero',
                'vigencia' => 'vigente',
            ]]),
            'Third-party reports are partial evidence.',
        );
    },
    'No evidence and discarded affirmation records do not become partial evidence' => static function (): void {
        day5ExpectSame(
            'Sin evidencia',
            auditorClasificarCelda(true, [
                ['estado_evidencia' => 'Sin evidencia', 'vigencia' => 'vigente'],
                ['estado_evidencia' => 'Descartado', 'vigencia' => 'vigente'],
            ]),
            'Non-evidence records must not count as partial evidence.',
        );
    },
    'Current client confirmation classifies as Con evidencia del cliente' => static function (): void {
        day5ExpectSame(
            'Con evidencia del cliente',
            auditorClasificarCelda(true, [[
                'estado_evidencia' => 'Confirmado por el cliente',
                'vigencia' => 'vigente con evidencia',
            ]]),
            'Current client confirmation covers the cell.',
        );
        day5ExpectSame(
            'Con evidencia del cliente',
            auditorClasificarCelda(true, [[
                'estado_evidencia' => 'Corroborado por fuentes independientes',
                'estado_vigencia' => 'Vigente',
            ]]),
            'Current independent corroboration covers the cell.',
        );
    },
    'Corrective task includes the D0 C1 bilingual searches' => static function (): void {
        $task = auditorTareaCorrectiva('Compras', 'Jefatura/Superintendencia');
        day5ExpectSame(
            true,
            str_contains($task, '"Minera Las Bambas" superintendencia compras abastecimiento'),
            'The Spanish C1 query from D0 must be included.',
        );
        day5ExpectSame(
            true,
            str_contains($task, '"Las Bambas" procurement superintendent supply chain'),
            'The English C1 query from D0 must be included.',
        );
    },
    'Closing statement is exact and only applies when there are no gaps' => static function (): void {
        day5ExpectSame(
            'Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos',
            auditorFraseCierre(0),
            'The zero-gap closing statement must match exactly.',
        );
        day5ExpectSame(null, auditorFraseCierre(1), 'A report with gaps must not emit the closing statement.');
    },
    'Valid R01 plan covers all six milestones' => static function (): void {
        $validated = validarPlanR01(json_encode(day5ValidPlan(), JSON_THROW_ON_ERROR));
        day5ExpectSame(6, count($validated['plan_r01']), 'The plan should retain all six steps.');
    },
    'Plan citations must point to existing non-historical affirmations' => static function (): void {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE afirmacion (id INTEGER PRIMARY KEY, es_historico INTEGER NOT NULL)');
        $pdo->exec('INSERT INTO afirmacion (id, es_historico) VALUES (1, 0), (2, 1)');
        $plan = day5ValidPlan();
        validarCitasPlanR01($pdo, $plan);

        $plan['plan_r01'][0]['afirmaciones_citadas'] = [2];
        day5ExpectValidationError(
            static fn () => validarCitasPlanR01($pdo, $plan),
            'Las afirmaciones citadas no existen o son históricas: 2.',
        );
    },
    'R01 step without citations is rejected with a precise reason' => static function (): void {
        $plan = day5ValidPlan();
        $plan['plan_r01'][0]['afirmaciones_citadas'] = [];

        day5ExpectValidationError(
            static fn () => validarPlanR01(json_encode($plan, JSON_THROW_ON_ERROR)),
            'El paso 1 debe incluir afirmaciones_citadas como un array no vacío de IDs.',
        );
    },
    'R01 step with mixed pertinencia and confianza is rejected' => static function (): void {
        $plan = day5ValidPlan();
        $plan['plan_r01'][0]['pertinencia'] = 'alta; confianza media';

        day5ExpectValidationError(
            static fn () => validarPlanR01(json_encode($plan, JSON_THROW_ON_ERROR)),
            'El paso 1 debe separar pertinencia y confianza; ambos campos aceptan alta, media o baja.',
        );
    },
    'R01 plan missing a milestone is rejected' => static function (): void {
        $plan = day5ValidPlan();
        array_pop($plan['plan_r01']);

        day5ExpectValidationError(
            static fn () => validarPlanR01(json_encode($plan, JSON_THROW_ON_ERROR)),
            'El plan_r01 debe cubrir los seis hitos: registro, categoria, interlocutor, presentacion, evaluacion y cotizacion.',
        );
    },
    'R01 plan with incorrect warning is rejected' => static function (): void {
        $plan = day5ValidPlan();
        $plan['advertencia'] = 'El plan garantiza una cotización.';

        day5ExpectValidationError(
            static fn () => validarPlanR01(json_encode($plan, JSON_THROW_ON_ERROR)),
            'La advertencia debe ser exactamente: "El plan no garantiza una solicitud de cotización."',
        );
    },
    'R01 confidence must remain a separate enum field' => static function (): void {
        $plan = day5ValidPlan();
        $plan['plan_r01'][0]['confianza'] = 'media según la pertinencia alta';

        day5ExpectValidationError(
            static fn () => validarPlanR01(json_encode($plan, JSON_THROW_ON_ERROR)),
            'El paso 1 debe separar pertinencia y confianza; ambos campos aceptan alta, media o baja.',
        );
    },
];

$failures = [];

foreach ($tests as $name => $test) {
    try {
        $test();
        echo "PASS: {$name}\n";
    } catch (Throwable $exception) {
        $failures[] = "{$name}: {$exception->getMessage()}";
        echo "FAIL: {$name}: {$exception->getMessage()}\n";
    }
}

if ($failures !== []) {
    exit(1);
}
