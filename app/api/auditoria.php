<?php

declare(strict_types=1);

require_once __DIR__ . '/../auditor.php';

header('Content-Type: application/json; charset=utf-8');

function auditorResponderJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
    );
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    auditorResponderJson(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

try {
    $pdo = getPDO();
    $expedition = getActiveExpedition($pdo);

    if ($expedition === null) {
        auditorResponderJson(['ok' => false, 'error' => 'No hay un expediente activo.'], 404);
    }

    $simulate = is_string($_GET['simular_todo'] ?? null) && $_GET['simular_todo'] === '1';
    $audit = auditorObtenerResultado($pdo, $expedition, $simulate);
    $summary = $audit['frase_cierre']
        ?? 'Se detectaron ' . $audit['total_vacios'] . ' vacíos en las fuentes registradas.';

    auditorResponderJson([
        'ok' => true,
        'total_celdas' => count($audit['celdas']),
        'total_aplicables' => $audit['total_aplicables'],
        'total_vacios' => $audit['total_vacios'],
        'resumen' => $summary,
        'frase_cierre' => $audit['frase_cierre'],
        'simulado' => $audit['simulado'],
        'vacios' => array_map(
            static fn (array $cell): array => [
                'celda' => $cell['familia'] . ' · ' . $cell['nivel'],
                'estado' => $cell['estado'],
                'motivo' => $cell['motivo'],
                'tarea_correctiva' => $cell['tarea_correctiva'],
            ],
            $audit['vacios'],
        ),
        'celdas' => array_map(
            static fn (array $cell): array => [
                'familia' => $cell['familia'],
                'nivel' => $cell['nivel'],
                'prioridad' => $cell['prioridad'],
                'aplicable' => $cell['aplicable'],
                'estado' => $cell['estado'],
                'total_cargos' => $cell['total_cargos'],
                'total_afirmaciones' => $cell['total_afirmaciones'],
                'hay_cargos_simulados' => $cell['hay_cargos_simulados'],
                'simulado' => $cell['simulado'],
            ],
            $audit['celdas'],
        ),
    ]);
} catch (PDOException $exception) {
    error_log('PREVERIX audit API failed: ' . $exception->getCode());
    auditorResponderJson(['ok' => false, 'error' => 'No se pudo consultar la auditoría.'], 500);
} catch (RuntimeException $exception) {
    error_log('PREVERIX audit API configuration failed: ' . $exception->getMessage());
    auditorResponderJson(['ok' => false, 'error' => 'No se pudo conectar con la base de datos.'], 500);
}