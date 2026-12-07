<?php

declare(strict_types=1);

function startApp(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params([
            'httponly' => true,
            'secure' => $isHttps,
            'samesite' => 'Strict',
            'path' => '/',
        ]);
        session_start();
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self' 'unsafe-hashes' 'sha256-XJCaxFv9xjK+s9ijmbeBwm83kj+xPDb8ZO82x8Fb4Hs='; img-src 'self' data:; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(): void
{
    $provided = $_POST['csrf_token'] ?? '';

    if (
        !is_string($provided)
        || !isset($_SESSION['csrf_token'])
        || !hash_equals($_SESSION['csrf_token'], $provided)
    ) {
        throw new ValidationException('La sesión del formulario venció. Recarga la página e inténtalo otra vez.');
    }
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash_message'] = ['type' => $type, 'message' => $message];
}

function pullFlash(): ?array
{
    $message = $_SESSION['flash_message'] ?? null;
    unset($_SESSION['flash_message']);

    return is_array($message) ? $message : null;
}

function redirectTo(string $location): void
{
    header('Location: ' . $location, true, 303);
    exit;
}

function safeExternalUrl(string $url): ?string
{
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

    if (!in_array($scheme, ['http', 'https'], true)) {
        return null;
    }

    return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
}

function formattedDate(?string $date): string
{
    if ($date === null || $date === '') {
        return 'Sin fecha publicada';
    }

    $parsed = strtotime($date);

    return $parsed === false ? 'Fecha no disponible' : date('d/m/Y', $parsed);
}

function groupAffirmationsByAttribute(array $affirmations): array
{
    $groups = [];

    foreach ($affirmations as $affirmation) {
        $key = serialize([
            $affirmation['cargo_id'] === null ? null : (int) $affirmation['cargo_id'],
            $affirmation['persona_id'] === null ? null : (int) $affirmation['persona_id'],
            (string) $affirmation['sujeto'],
            (string) $affirmation['atributo'],
        ]);
        $groups[$key][] = $affirmation;
    }

    foreach ($groups as &$versions) {
        usort(
            $versions,
            static function (array $left, array $right): int {
                $versionOrder = (int) $right['version'] <=> (int) $left['version'];

                if ($versionOrder !== 0) {
                    return $versionOrder;
                }

                return (int) $right['id'] <=> (int) $left['id'];
            },
        );
    }
    unset($versions);

    return array_values($groups);
}

function statusClass(string $status): string
{
    if ($status === 'Sugerido por PREVERIX') {
        return 'badge badge-suggested';
    }

    if (in_array($status, ['Vigente', 'Confirmado por fuente oficial', 'Confirmado por el cliente'], true)) {
        return 'badge badge-positive';
    }

    if (in_array($status, ['Vencido', 'Descartado'], true)) {
        return 'badge badge-muted';
    }

    return 'badge badge-pending';
}
