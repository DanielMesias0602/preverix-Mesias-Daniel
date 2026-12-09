<?php

$pageTitle = $pageTitle ?? 'Panel';
$activePage = $activePage ?? '';
$flash = pullFlash();
$headerExpedition = isset($pdo) && $pdo instanceof PDO ? getActiveExpedition($pdo) : null;
$routeLabels = [
    'R00' => 'Conocer la organización',
    'R01' => 'Primera cotización',
];
$activeRoute = $headerExpedition['ruta_activa'] ?? null;
$routeLabel = isset($routeLabels[$activeRoute])
    ? $activeRoute . ' · ' . $routeLabels[$activeRoute]
    : 'Sin ruta activa';
$clientLabel = $headerExpedition['cliente'] ?? 'Expediente';
$httpHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
$environmentLabel = (str_starts_with($httpHost, 'localhost') || str_starts_with($httpHost, '127.0.0.1'))
    ? 'Entorno local'
    : 'Entorno en la nube';
$navigation = [
    'index.php' => ['index', 'P1 · Ficha de expediente'],
    'cargos.php' => ['cargos', 'P2 · Directorio'],
    'detalle.php' => ['detalle', 'P3 · Detalle con evidencia'],
    'evidencia.php' => ['evidencia', 'P4 · Registrar o corregir'],
    'extraer.php' => ['extraer', 'Extraer afirmaciones'],
    'auditoria.php' => ['auditoria', 'Auditoría'],
    'auditor.php' => ['auditor', 'Auditor'],
    'mapa.php' => ['mapa', 'Mapa'],
    'plan_r01.php' => ['plan_r01', 'Plan R01'],
    'reporte_r01.php' => ['reporte_r01', 'Reporte R01'],
];

?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= h($pageTitle) ?> | PREVERIX</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<a class="skip-link" href="#contenido">Saltar al contenido</a>
<header class="site-header">
    <a class="brand" href="index.php" aria-label="PREVERIX, ir al expediente">
        <span class="brand-mark" aria-hidden="true">P</span>
        <span class="brand-name">PREVERIX</span>
        <span class="brand-context">Inteligencia de proveedores</span>
    </a>
    <nav class="primary-nav" aria-label="Navegación principal">
        <?php foreach ($navigation as $file => [$key, $label]): ?>
            <a href="<?= h($file) ?>" class="<?= h($activePage === $key ? 'is-active' : '') ?>" <?= h($activePage === $key ? 'aria-current="page"' : '') ?>>
                <?= h($label) ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <span class="connection-state"><span class="connection-dot" aria-hidden="true"></span> <?= htmlspecialchars($environmentLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
</header>
<main id="contenido" class="page-shell">
    <div class="page-heading">
        <div>
            <p class="page-kicker">PREVERIX / <?= h($clientLabel) ?></p>
            <h1><?= h($pageTitle) ?></h1>
        </div>
        <p class="route-chip"><span>Ruta activa</span><strong><?= h($routeLabel) ?></strong></p>
    </div>
    <?php if ($flash !== null): ?>
        <div class="notice notice-<?= h($flash['type'] ?? 'info') ?>" role="status">
            <?= h($flash['message'] ?? '') ?>
        </div>
    <?php endif; ?>
