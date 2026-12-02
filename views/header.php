<?php
$user = current_user();
$flash = get_flash();
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$navQuery = ($currentPage === 'index.php') ? trim((string)($_GET['q'] ?? '')) : '';
$periodoHeader = defined('PERIODO_ACTUAL') ? PERIODO_ACTUAL : '2026-2';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'Portal Escolar · Control Académico') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/app.css?v=<?= (int)(@filemtime(__DIR__ . '/../assets/css/app.css') ?: 20261202) ?>" rel="stylesheet">
</head>
<body>
<a class="visually-hidden-focusable position-absolute top-0 start-0 p-2 bg-white text-dark" href="#main-content">Saltar al contenido principal</a>
<nav class="navbar navbar-expand-xl navbar-light app-navbar sticky-top" aria-label="Navegación principal">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-dark" href="<?= $user ? 'index.php' : 'login.php' ?>">
            <span class="app-brand-mark" aria-hidden="true">PE</span>
            <span>Portal Escolar</span>
        </a>
        <?php if ($user): ?>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMain" aria-controls="navMain" aria-expanded="false" aria-label="Abrir menú">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMain">
            <ul class="navbar-nav me-auto my-2 my-xl-0 gap-xl-1">
                <li class="nav-item"><a class="nav-link <?= in_array($currentPage, ['index.php', 'alumno.php', 'alumno_form.php'], true) ? 'active' : '' ?>" <?= in_array($currentPage, ['index.php', 'alumno.php', 'alumno_form.php'], true) ? 'aria-current="page"' : '' ?> href="index.php">Alumnos</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'materias.php' ? 'active' : '' ?>" <?= $currentPage === 'materias.php' ? 'aria-current="page"' : '' ?> href="materias.php">Materias</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'avisos.php' ? 'active' : '' ?>" <?= $currentPage === 'avisos.php' ? 'aria-current="page"' : '' ?> href="avisos.php">Avisos</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'documentos.php' ? 'active' : '' ?>" <?= $currentPage === 'documentos.php' ? 'aria-current="page"' : '' ?> href="documentos.php">Documentos</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'verificar.php' ? 'active' : '' ?>" <?= $currentPage === 'verificar.php' ? 'aria-current="page"' : '' ?> href="verificar.php">Verificador</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'visor.php' ? 'active' : '' ?>" <?= $currentPage === 'visor.php' ? 'aria-current="page"' : '' ?> href="visor.php">Formatos</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'recursos.php' ? 'active' : '' ?>" <?= $currentPage === 'recursos.php' ? 'aria-current="page"' : '' ?> href="recursos.php">Enlaces</a></li>
            </ul>
            <form method="get" action="index.php" class="quick-student-search d-flex gap-1 my-2 my-xl-0 me-xl-3" role="search">
                <input type="search" name="q" class="form-control form-control-sm" value="<?= e($navQuery) ?>" placeholder="Buscar alumno..." aria-label="Buscar alumno por nombre o matrícula" maxlength="80">
                <button type="submit" class="btn btn-soft btn-sm flex-shrink-0">Ir</button>
            </form>
            <div class="nav-user-panel d-flex flex-wrap align-items-center gap-2 pt-2 pt-xl-0">
                <div class="d-flex align-items-center gap-2 small text-secondary me-1">
                    <span class="fw-medium text-dark text-truncate nav-user-name"><?= e($user['nombre']) ?></span>
                    <span class="badge role-pill"><?= e($user['rol'] === 'admin' ? 'Coordinación' : 'Docente') ?></span>
                </div>
                <form method="post" action="logout.php" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button type="submit" class="btn btn-soft btn-sm">Salir</button>
                </form>
            </div>
        </div>
        <?php else: ?>
        <span class="small text-muted d-none d-sm-inline">Control Académico · Periodo <?= e($periodoHeader) ?></span>
        <?php endif; ?>
    </div>
</nav>
<main id="main-content" class="container py-4 py-md-5">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm" role="alert">
            <?= e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>
