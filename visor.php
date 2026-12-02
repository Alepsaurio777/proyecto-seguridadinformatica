<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/academico.php';
$user = require_login();
$pdo = get_pdo();

$plantillasPermitidas = [
    'ficha'          => ['label' => 'Estadística general', 'file' => __DIR__ . '/views/plantillas/ficha_general.php'],
    'calificaciones' => ['label' => 'Concentrado por materia', 'file' => __DIR__ . '/views/plantillas/resumen_calificaciones.php'],
    'reglamento'     => ['label' => 'Lineamientos', 'file' => __DIR__ . '/views/plantillas/reglamento_escolar.php'],
];

$tplKey = (string)($_GET['doc'] ?? 'ficha');
$invalido = !array_key_exists($tplKey, $plantillasPermitidas);
if ($invalido) {
    http_response_code(400);
}
$periodoFiltro = validar_periodo($_GET['periodo'] ?? '');
$fechaEmision = date('d/m/Y H:i');

$stats = [];
$desgloseGrupos = [];
$riesgoResumen = ['alto' => 0, 'medio' => 0, 'regular' => 0];
$resumenMaterias = [];
$totalesMaterias = ['inscritos' => 0, 'evaluados' => 0, 'aprobados' => 0, 'reprobados' => 0, 'promedio' => null];

if (!$invalido && $tplKey === 'ficha') {
    $stats = $pdo->query("
        SELECT
            COUNT(*) AS alumnos,
            SUM(CASE WHEN estado = 'activo' THEN 1 ELSE 0 END) AS activos,
            (SELECT COUNT(*) FROM materias) AS materias,
            AVG(promedio) AS promedio
        FROM alumnos
    ")->fetch();

    $riesgoRow = $pdo->query("
        SELECT
            SUM(CASE WHEN a.promedio < 7.00 OR COALESCE(r.reprobadas, 0) > 0 THEN 1 ELSE 0 END) AS alto,
            SUM(CASE WHEN a.promedio >= 7.00 AND a.promedio < 7.50 AND COALESCE(r.reprobadas, 0) = 0 THEN 1 ELSE 0 END) AS medio,
            SUM(CASE WHEN a.promedio >= 7.50 AND COALESCE(r.reprobadas, 0) = 0 THEN 1 ELSE 0 END) AS regular
        FROM alumnos a
        LEFT JOIN (
            SELECT alumno_id, SUM(CASE WHEN calificacion IS NOT NULL AND calificacion < 7.00 THEN 1 ELSE 0 END) AS reprobadas
            FROM inscripciones
            GROUP BY alumno_id
        ) r ON r.alumno_id = a.id
    ")->fetch();
    $riesgoResumen = [
        'alto'    => (int)($riesgoRow['alto'] ?? 0),
        'medio'   => (int)($riesgoRow['medio'] ?? 0),
        'regular' => (int)($riesgoRow['regular'] ?? 0),
    ];

    $desgloseGrupos = $pdo->query("
        SELECT
            a.grupo,
            COUNT(*) AS total,
            SUM(CASE WHEN a.estado = 'activo' THEN 1 ELSE 0 END) AS activos,
            SUM(CASE WHEN a.estado = 'baja_temporal' THEN 1 ELSE 0 END) AS bajas,
            SUM(CASE WHEN a.estado = 'egresado' THEN 1 ELSE 0 END) AS egresados,
            SUM(CASE WHEN a.promedio < 7.50 OR COALESCE(r.reprobadas, 0) > 0 THEN 1 ELSE 0 END) AS en_riesgo,
            ROUND(AVG(a.promedio), 2) AS prom
        FROM alumnos a
        LEFT JOIN (
            SELECT alumno_id, SUM(CASE WHEN calificacion IS NOT NULL AND calificacion < 7.00 THEN 1 ELSE 0 END) AS reprobadas
            FROM inscripciones
            GROUP BY alumno_id
        ) r ON r.alumno_id = a.id
        GROUP BY a.grupo
        ORDER BY a.grupo ASC
    ")->fetchAll();
} elseif (!$invalido && $tplKey === 'calificaciones') {
    if ($periodoFiltro !== '') {
        $stmtMat = $pdo->prepare('
            SELECT
                m.clave, m.nombre, m.creditos,
                COUNT(i.id) AS total_inscritos,
                COUNT(i.calificacion) AS evaluados,
                SUM(CASE WHEN i.calificacion >= :min1 THEN 1 ELSE 0 END) AS aprobados,
                SUM(CASE WHEN i.calificacion IS NOT NULL AND i.calificacion < :min2 THEN 1 ELSE 0 END) AS reprobados,
                SUM(i.calificacion) AS suma_calif,
                AVG(i.calificacion) AS prom
            FROM materias m
            LEFT JOIN inscripciones i ON i.materia_id = m.id AND i.periodo = :periodo
            GROUP BY m.id, m.clave, m.nombre, m.creditos
            ORDER BY m.clave ASC
        ');
        $stmtMat->execute([
            ':min1'    => CALIFICACION_MINIMA,
            ':min2'    => CALIFICACION_MINIMA,
            ':periodo' => $periodoFiltro,
        ]);
        $resumenMaterias = $stmtMat->fetchAll();
    } else {
        $stmtMat = $pdo->prepare('
            SELECT
                m.clave, m.nombre, m.creditos,
                COUNT(i.id) AS total_inscritos,
                COUNT(i.calificacion) AS evaluados,
                SUM(CASE WHEN i.calificacion >= :min1 THEN 1 ELSE 0 END) AS aprobados,
                SUM(CASE WHEN i.calificacion IS NOT NULL AND i.calificacion < :min2 THEN 1 ELSE 0 END) AS reprobados,
                SUM(i.calificacion) AS suma_calif,
                AVG(i.calificacion) AS prom
            FROM materias m
            LEFT JOIN inscripciones i ON i.materia_id = m.id
            GROUP BY m.id, m.clave, m.nombre, m.creditos
            ORDER BY m.clave ASC
        ');
        $stmtMat->execute([':min1' => CALIFICACION_MINIMA, ':min2' => CALIFICACION_MINIMA]);
        $resumenMaterias = $stmtMat->fetchAll();
    }

    $sumaGlobal = 0.0;
    foreach ($resumenMaterias as $m) {
        $totalesMaterias['inscritos'] += (int)$m['total_inscritos'];
        $totalesMaterias['evaluados'] += (int)$m['evaluados'];
        $totalesMaterias['aprobados'] += (int)$m['aprobados'];
        $totalesMaterias['reprobados'] += (int)$m['reprobados'];
        $sumaGlobal += (float)($m['suma_calif'] ?? 0);
    }
    if ($totalesMaterias['evaluados'] > 0) {
        $totalesMaterias['promedio'] = $sumaGlobal / $totalesMaterias['evaluados'];
    }
}

$pageTitle = 'Formatos · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 no-print">
    <div>
        <h1 class="h3 page-title mb-1">Formatos y reportes</h1>
        <p class="text-muted small mb-0">Resúmenes internos de Control Escolar listos para consulta o impresión.</p>
    </div>
    <button type="button" class="btn btn-soft btn-sm align-self-start align-self-md-center" data-action="print">Imprimir</button>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
    <div class="btn-group-responsive">
        <?php foreach ($plantillasPermitidas as $key => $info): ?>
            <a href="visor.php?doc=<?= e($key) ?>" class="btn btn-sm <?= $tplKey === $key ? 'btn-brand' : 'btn-soft' ?>">
                <?= e($info['label']) ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if ($tplKey === 'calificaciones'): ?>
    <div class="d-flex flex-wrap align-items-center gap-1">
        <span class="small text-muted me-1">Periodo:</span>
        <a href="visor.php?doc=calificaciones" class="btn btn-sm <?= $periodoFiltro === '' ? 'btn-brand' : 'btn-soft' ?>">Todos</a>
        <?php foreach (PERIODOS_CATALOGO as $per): ?>
            <a href="visor.php?doc=calificaciones&amp;periodo=<?= e($per) ?>" class="btn btn-sm <?= $periodoFiltro === $per ? 'btn-brand' : 'btn-soft' ?>"><?= e($per) ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="card app-card card-body p-4">
    <?php if ($invalido): ?>
        <div class="alert alert-danger mb-0">Formato no disponible.</div>
    <?php else: ?>
        <?php require $plantillasPermitidas[$tplKey]['file']; ?>
        <div class="print-only border-top mt-4 pt-3 small text-muted d-flex justify-content-between">
            <span>Emitido por: <?= e($user['nombre']) ?> (<?= e($user['rol'] === 'admin' ? 'Coordinación' : 'Docente') ?>)</span>
            <span>Fecha de emisión: <?= e($fechaEmision) ?></span>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/views/footer.php'; ?>
