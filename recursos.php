<?php
declare(strict_types=1);
require_once __DIR__ . '/config/security.php';
require_login();

$recursosAutorizados = [
    'recca_secihti' => [
        'titulo'       => 'Repositorio Nacional de Ciencia y Tecnología (RECCA)',
        'categoria'    => 'Investigación',
        'entidad'      => 'SECIHTI',
        'audiencia'    => 'Estudiantes y docentes',
        'periodicidad' => 'Acceso permanente',
        'descripcion'  => 'Acervo digital de acceso abierto con tesis, artículos científicos y material de consulta académica.',
        'tramites'     => ['Consulta de tesis y reportes técnicos', 'Referencias bibliográficas para residencias', 'Descarga de artículos en acceso abierto'],
        'requisitos'   => 'Acceso libre; no requiere cuenta institucional.',
        'url'          => 'https://recca.secihti.mx/',
    ],
    'beca_jef' => [
        'titulo'       => 'Beca Jóvenes Escribiendo el Futuro',
        'categoria'    => 'Becas',
        'entidad'      => 'Programas para el Bienestar',
        'audiencia'    => 'Estudiantes activos',
        'periodicidad' => 'Convocatoria semestral',
        'descripcion'  => 'Información oficial sobre requisitos, calendario de registro y apoyo económico para estudiantes de licenciatura.',
        'tramites'     => ['Consulta de convocatorias y calendario', 'Verificación de elegibilidad del plantel', 'Seguimiento de registro en línea'],
        'requisitos'   => 'Matrícula activa, CURP y correo electrónico vigente.',
        'url'          => 'https://www.programasparaelbienestar.gob.mx/programas/jovenes/beca-jovenes-escribiendo-el-futuro/',
    ],
    'tecnm_portal' => [
        'titulo'       => 'Portal Institucional TecNM',
        'categoria'    => 'Institucional',
        'entidad'      => 'Tecnológico Nacional de México',
        'audiencia'    => 'Comunidad escolar',
        'periodicidad' => 'Actualización continua',
        'descripcion'  => 'Sitio oficial del sistema tecnológico nacional con avisos, programas académicos y servicios escolares.',
        'tramites'     => ['Consulta de calendarios y circulares nacionales', 'Directorio de oferta educativa', 'Convocatorias de eventos académicos'],
        'requisitos'   => 'Acceso público en línea.',
        'url'          => 'https://www.tecnm.mx/',
    ],
    'tecnm_normateca' => [
        'titulo'       => 'Normateca y Lineamientos Académicos',
        'categoria'    => 'Normativa',
        'entidad'      => 'Tecnológico Nacional de México',
        'audiencia'    => 'Coordinación, docentes y estudiantes',
        'periodicidad' => 'Consulta permanente',
        'descripcion'  => 'Reglamentos, manuales de acreditación, residencia profesional, servicio social y titulación integral.',
        'tramites'     => ['Lineamiento de evaluación y acreditación', 'Guía de residencia profesional y servicio social', 'Requisitos de titulación integral'],
        'requisitos'   => 'Consulta directa de documentos normativos en formato oficial.',
        'url'          => 'https://www.tecnm.mx/?vista=Normateca',
    ],
];

// Regla estricta: validar ref contra catalogo cerrado antes de aplicar filtros
$refParam = isset($_GET['ref']) ? (string)$_GET['ref'] : null;
$invalido = ($refParam !== null && $refParam !== '' && !array_key_exists($refParam, $recursosAutorizados));
if ($invalido) {
    http_response_code(400);
}

$categorias = array_values(array_unique(array_column($recursosAutorizados, 'categoria')));
$catFiltro = trim((string)($_GET['cat'] ?? ''));
if (!in_array($catFiltro, $categorias, true)) {
    $catFiltro = '';
}
$qFiltro = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60, 'UTF-8');

$filtrados = array_filter($recursosAutorizados, static function (array $item) use ($catFiltro, $qFiltro): bool {
    if ($catFiltro !== '' && $item['categoria'] !== $catFiltro) {
        return false;
    }
    if ($qFiltro !== '') {
        $blob = $item['titulo'] . ' ' . $item['categoria'] . ' ' . $item['entidad'] . ' ' . $item['descripcion'] . ' ' . implode(' ', $item['tramites']);
        if (mb_stripos($blob, $qFiltro, 0, 'UTF-8') === false) {
            return false;
        }
    }
    return true;
});

$refKey = '';
if (!$invalido) {
    if ($refParam !== null && $refParam !== '' && array_key_exists($refParam, $recursosAutorizados)) {
        $refKey = $refParam;
    } elseif ($filtrados) {
        $refKey = (string)array_key_first($filtrados);
    } else {
        $refKey = 'recca_secihti';
    }
}

$pageTitle = 'Enlaces · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="page-header">
    <h1 class="h3 page-title mb-1">Enlaces académicos</h1>
    <p class="text-muted small mb-0">Directorio de portales oficiales de consulta, becas y trámites para la comunidad escolar.</p>
</div>

<form method="get" action="recursos.php" class="card app-card card-body mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <label for="recQ" class="form-label small fw-semibold mb-1">Buscar recurso o trámite</label>
            <input type="search" id="recQ" name="q" class="form-control form-control-sm" value="<?= e($qFiltro) ?>" placeholder="Ej. becas, titulación, tesis...">
        </div>
        <div class="col-12 col-md-4">
            <label for="recCat" class="form-label small fw-semibold mb-1">Categoría</label>
            <select id="recCat" name="cat" class="form-select form-select-sm" data-auto-submit="1">
                <option value="">Todas</option>
                <?php foreach ($categorias as $c): ?>
                    <option value="<?= e($c) ?>" <?= $catFiltro === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-3 d-flex gap-2 justify-content-md-end">
            <button type="submit" class="btn btn-brand btn-sm flex-fill flex-md-grow-0 px-3">Filtrar</button>
            <a href="recursos.php" class="btn btn-soft btn-sm flex-fill flex-md-grow-0 px-3">Limpiar</a>
        </div>
    </div>
</form>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="list-group app-card overflow-hidden">
            <?php if (!$filtrados): ?>
                <div class="list-group-item small text-muted py-4 text-center">Sin enlaces para los filtros seleccionados.</div>
            <?php else: ?>
                <?php foreach ($filtrados as $key => $item):
                    $qs = http_build_query(array_filter(['ref' => $key, 'cat' => $catFiltro, 'q' => $qFiltro], static fn($v) => $v !== ''));
                ?>
                    <a href="recursos.php?<?= e($qs) ?>" class="list-group-item list-group-item-action py-3 <?= (!$invalido && $refKey === $key) ? 'active' : '' ?>">
                        <div class="fw-semibold small"><?= e($item['titulo']) ?></div>
                        <small class="<?= (!$invalido && $refKey === $key) ? 'text-white-50' : 'text-muted' ?>"><?= e($item['categoria']) ?> · <?= e($item['entidad']) ?></small>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card app-card card-body p-4 h-100 d-flex flex-column justify-content-between">
            <?php if ($invalido): ?>
                <div class="alert alert-danger mb-0">Recurso no disponible.</div>
            <?php else:
                $rec = $recursosAutorizados[$refKey];
                $dominio = (string)(parse_url($rec['url'], PHP_URL_HOST) ?? '');
            ?>
                <div>
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <span class="badge badge-soft-neutral"><?= e($rec['categoria']) ?></span>
                        <span class="badge badge-soft-primary"><?= e($rec['audiencia']) ?></span>
                        <span class="badge badge-soft-success"><?= e($rec['periodicidad']) ?></span>
                    </div>
                    <h2 class="h5 fw-bold mb-2"><?= e($rec['titulo']) ?></h2>
                    <p class="text-secondary small mb-3"><?= e($rec['descripcion']) ?></p>

                    <div class="small fw-semibold text-dark mb-1">Qué puedes consultar o tramitar</div>
                    <ul class="small text-secondary mb-3 ps-3">
                        <?php foreach ($rec['tramites'] as $tr): ?>
                            <li><?= e($tr) ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="small text-muted mb-3"><strong>Requisitos habituales:</strong> <?= e($rec['requisitos']) ?></div>
                    <div class="small text-muted mb-4">Dominio oficial verificado: <strong class="font-monospace"><?= e($dominio) ?></strong></div>
                </div>
                <div>
                    <a href="<?= e($rec['url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-brand btn-sm">Abrir portal oficial ↗</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/views/footer.php'; ?>
