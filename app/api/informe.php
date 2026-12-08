<?php

declare(strict_types=1);

require_once __DIR__ . '/../db.php';

header('Content-Type: application/json; charset=utf-8');

function informeResponderJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function informeLimpiarResumen(mixed $value): string
{
    if (!is_string($value) || preg_match('//u', $value) !== 1) {
        throw new InvalidArgumentException('resumen debe ser texto UTF-8 válido.');
    }

    $summary = strip_tags($value);
    $summary = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $summary);

    if (!is_string($summary)) {
        throw new InvalidArgumentException('No se pudo limpiar el resumen recibido.');
    }

    $summary = trim($summary);

    if ($summary === '') {
        throw new InvalidArgumentException('resumen no puede estar vacío.');
    }

    $length = preg_match_all('/./us', $summary, $characters);

    if ($length === false) {
        throw new InvalidArgumentException('resumen debe ser texto UTF-8 válido.');
    }

    if ($length > 1000) {
        throw new InvalidArgumentException('resumen no puede superar 1000 caracteres.');
    }

    return $summary;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    informeResponderJson(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$contentLength = filter_var($_SERVER['CONTENT_LENGTH'] ?? '0', FILTER_VALIDATE_INT);

if ($contentLength !== false && $contentLength > 16384) {
    informeResponderJson(['ok' => false, 'error' => 'La solicitud supera el tamaño permitido.'], 413);
}

$contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));

try {
    if ($contentType === 'application/json') {
        $input = fopen('php://input', 'rb');

        if ($input === false) {
            throw new InvalidArgumentException('No se pudo leer el cuerpo JSON.');
        }

        $body = stream_get_contents($input, 16385);
        fclose($input);

        if (!is_string($body) || strlen($body) > 16384) {
            informeResponderJson(['ok' => false, 'error' => 'La solicitud supera el tamaño permitido.'], 413);
        }

        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($payload) || array_is_list($payload)) {
            throw new InvalidArgumentException('El JSON debe ser un objeto.');
        }
    } elseif (in_array($contentType, ['multipart/form-data', 'application/x-www-form-urlencoded'], true)) {
        $payload = $_POST;
    } else {
        informeResponderJson(['ok' => false, 'error' => 'Usa JSON o form-data.'], 415);
    }

    $summary = informeLimpiarResumen($payload['resumen'] ?? null);
    $totalVaciosRaw = $payload['total_vacios'] ?? null;

    if (
        (!is_int($totalVaciosRaw) && !is_string($totalVaciosRaw))
        || filter_var($totalVaciosRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9]]) === false
    ) {
        throw new InvalidArgumentException('total_vacios debe ser un entero entre 0 y 9.');
    }

    $pdo = getPDO();
    $statement = $pdo->prepare(
        'INSERT INTO informe_auditoria (resumen, total_vacios)
         VALUES (:resumen, :total_vacios)',
    );
    $statement->execute([
        'resumen' => $summary,
        'total_vacios' => (int) $totalVaciosRaw,
    ]);

    informeResponderJson(['ok' => true]);
} catch (JsonException $exception) {
    informeResponderJson(['ok' => false, 'error' => 'El JSON recibido no es válido.'], 400);
} catch (InvalidArgumentException $exception) {
    informeResponderJson(['ok' => false, 'error' => $exception->getMessage()], 422);
} catch (PDOException $exception) {
    error_log('PREVERIX report API failed: ' . $exception->getCode());
    informeResponderJson(['ok' => false, 'error' => 'No se pudo guardar el informe.'], 500);
} catch (RuntimeException $exception) {
    error_log('PREVERIX report API configuration failed: ' . $exception->getMessage());
    informeResponderJson(['ok' => false, 'error' => 'No se pudo conectar con la base de datos.'], 500);
}