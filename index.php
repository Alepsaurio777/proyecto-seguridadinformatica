<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/academico.php';
$user = require_login();
$pdo = get_pdo();

$q = trim((string)($_GET['q'] ?? ''));
$gruposDisponibles = obtener_grupos_disponibles($pdo);
$grupoRaw = normalizar_grupo((string)($_GET['grupo'] ?? ''));
$grupo = in_array($grupoRaw, $gruposDisponibles, true) ? $grupoRaw : '';
$estado = trim((string)($_GET['estado'] ?? ''));
if (!in_array($estado, ['', 'activo', 'baja_temporal', 'egresado'], true)) {
    $estado = '';
}
$riesgo = trim((string)($_GET['riesgo'] ?? ''));
if (!in_array($riesgo, ['', 'alerta', 'alto', 'medio', 'regular'], true)) {
    $riesgo = '';
}
$orden = (string)($_GET['orden'] ?? 'apellidos_asc');

$ordenMap = [
    'apellidos_asc'  => 'a.apellidos ASC, a.nombre ASC',
    'apellidos_desc' => 'a.apellidos DESC, a.nombre DESC',
    'matricula_asc'  => 'a.matricula ASC',
    'promedio_desc'  => 'a.promedio DESC, a.apellidos ASC, a.nombre ASC',
    'semestre_desc'  => 'a.semestre DESC, a.apellidos ASC, a.nombre ASC',
];
$orderBySql = $ordenMap[$orden] ?? $ordenMap['apellidos_asc'];

$where = [];
$params = [];

if ($q !== '') {
    $qEsc = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q);
    $like = '%' . $qEsc . '%';
    $where[] = "(a.matricula LIKE ? ESCAPE '\\\\' OR a.nombre LIKE ? ESCAPE '\\\\' OR a.apellidos LIKE ? ESCAPE '\\\\' OR CONCAT(a.nombre, ' ', a.apellidos) LIKE ? ESCAPE '\\\\' OR a.email LIKE ? ESCAPE '\\\\')";
    array_push($params, $like, $like, $like, $like, $like);
}
if ($grupo !== '') {
    $where[] = 'a.grupo = ?';
    $params[] = $grupo;
}
if ($estado !== '') {
    $where[] = 'a.estado = ?';
    $params[] = $estado;
}
if ($riesgo === 'alerta') {
    $where[] = '(a.promedio < 7.50 OR COALESCE(r.reprobadas, 0) > 0)';
} elseif ($riesgo === 'alto') {
    $where[] = '(a.promedio < 7.00 OR COALESCE(r.reprobadas, 0) > 0)';
} elseif ($riesgo === 'medio') {
    $where[] = '(a.promedio >= 7.00 AND a.promedio < 7.50 AND COALESCE(r.reprobadas, 0) = 0)';
} elseif ($riesgo === 'regular') {
    $where[] = '(a.promedio >= 7.50 AND COALESCE(r.reprobadas, 0) = 0)';
}

$sql = '
    SELECT
        a.id, a.matricula, a.nombre, a.apellidos, a.email, a.grupo, a.semestre, a.estado, a.promedio,
        COALESCE(r.evaluadas, 0) AS evaluadas,
        COALESCE(r.reprobadas, 0) AS reprobadas
    FROM alumnos a
    LEFT JOIN (
        SELECT
            alumno_id,
            COUNT(calificacion) AS evaluadas,
            SUM(CASE WHEN calificacion IS NOT NULL AND calificacion < 7.00 THEN 1 ELSE 0 END) AS reprobadas
        FROM inscripciones
        GROUP BY alumno_id
    ) r ON r.alumno_id = a.id
';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY ' . $orderBySql;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$alumnos = $stmt->fetchAll();

$kpi = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN a.estado = 'activo' THEN 1 ELSE 0 END) AS activos,
        AVG(a.promedio) AS prom_general,
        COUNT(DISTINCT a.grupo) AS grupos,
        SUM(CASE WHEN a.promedio < 7.50 OR COALESCE(r.reprobadas, 0) > 0 THEN 1 ELSE 0 END) AS en_riesgo
    FROM alumnos a
    LEFT JOIN (
        SELECT
            alumno_id,
            SUM(CASE WHEN calificacion IS NOT NULL AND calificacion < 7.00 THEN 1 ELSE 0 END) AS reprobadas
        FROM inscripciones
        GROUP BY alumno_id
    ) r ON r.alumno_id = a.id
")->fetch();

$estadoLabels = [
    'activo'        => ['Activo', 'badge-soft-success'],
    'baja_temporal' => ['Baja temporal', 'badge-soft-warning'],
    'egresado'      => ['Egresado', 'badge-soft-primary'],
];

$exportQuery = http_build_query(array_filter([
    'q'      => $q,
    'grupo'  => $grupo,
    'estado' => $estado,
    'riesgo' => $riesgo,
    'orden'  => $orden,
], static fn($v) => $v !== ''));

$baseRiskParams = ['q' => $q, 'grupo' => $grupo, 'estado' => $estado, 'orden' => $orden];
$riskTabs = [
    ''        => 'Todos',
    'alerta'  => 'Con riesgo',
    'alto'    => 'Riesgo alto',
    'medio'   => 'En riesgo',
    'regular' => 'Regular',
];

$pageTitle = 'Alumnos · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
    <div>
        <h1 class="h3 page-title mb-1">Alumnos</h1>
        <p class="text-muted small mb-0">Control Escolar · Periodo <?= e(PERIODO_ACTUAL) ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="reporte_csv.php<?= $exportQuery !== '' ? '?' . e($exportQuery) : '' ?>" class="btn btn-soft btn-sm">Exportar CSV</a>
        <?php if ($user['rol'] === 'admin'): ?>
            <a href="alumno_form.php" class="btn btn-brand btn-sm">+ Nuevo alumno</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="kpi-card">
            <div class="kpi-label">Total de alumnos</div>
            <div class="kpi-value"><?= (int)$kpi['total'] ?></div>
            <div class="small text-muted">En el padrón escolar</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="kpi-card">
            <div class="kpi-label">Alumnos activos</div>
            <div class="kpi-value"><?= (int)$kpi['activos'] ?></div>
            <div class="small text-muted d-flex flex-wrap align-items-center justify-content-between gap-1">
                <span>Inscritos en <?= e(PERIODO_ACTUAL) ?></span>
                <?php if ((int)$kpi['en_riesgo'] > 0): ?>
                    <a href="index.php?riesgo=alerta" class="risk-kpi-link text-danger"><?= (int)$kpi['en_riesgo'] ?> en riesgo</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="kpi-card">
            <div class="kpi-label">Promedio general del plantel</div>
            <div class="kpi-value"><?= $kpi['prom_general'] !== null ? number_format((float)$kpi['prom_general'], 2) : '—' ?></div>
            <div class="small text-muted">Media de todos los alumnos</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="kpi-card">
            <div class="kpi-label">Grupos registrados</div>
            <div class="kpi-value"><?= (int)$kpi['grupos'] ?></div>
            <div class="small text-muted">Con alumnos asignados</div>
        </div>
    </div>
</div>

<form method="get" action="index.php" class="card app-card card-body mb-3">
    <?php if ($riesgo !== ''): ?>
        <input type="hidden" name="riesgo" value="<?= e($riesgo) ?>">
    <?php endif; ?>
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-6 col-lg-3">
            <label for="q" class="form-label small fw-semibold mb-1">Buscar</label>
            <input type="text" id="q" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Nombre, matrícula o correo">
        </div>
        <div class="col-12 col-sm-6 col-md-3 col-lg-2">
            <label for="grupo" class="form-label small fw-semibold mb-1">Grupo</label>
            <select id="grupo" name="grupo" class="form-select form-select-sm">
                <option value="">Todos</option>
                <?php foreach ($gruposDisponibles as $g): ?>
                    <option value="<?= e($g) ?>" <?= $grupo === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-sm-6 col-md-3 col-lg-2">
            <label for="estado" class="form-label small fw-semibold mb-1">Estatus</label>
            <select id="estado" name="estado" class="form-select form-select-sm">
                <option value="">Todos</option>
                <option value="activo" <?= $estado === 'activo' ? 'selected' : '' ?>>Activo</option>
                <option value="baja_temporal" <?= $estado === 'baja_temporal' ? 'selected' : '' ?>>Baja temporal</option>
                <option value="egresado" <?= $estado === 'egresado' ? 'selected' : '' ?>>Egresado</option>
            </select>
        </div>
        <div class="col-12 col-sm-6 col-md-6 col-lg-2">
            <label for="orden" class="form-label small fw-semibold mb-1">Ordenar</label>
            <select id="orden" name="orden" class="form-select form-select-sm">
                <option value="apellidos_asc" <?= $orden === 'apellidos_asc' ? 'selected' : '' ?>>Apellidos (A–Z)</option>
                <option value="apellidos_desc" <?= $orden === 'apellidos_desc' ? 'selected' : '' ?>>Apellidos (Z–A)</option>
                <option value="matricula_asc" <?= $orden === 'matricula_asc' ? 'selected' : '' ?>>Matrícula</option>
                <option value="promedio_desc" <?= $orden === 'promedio_desc' ? 'selected' : '' ?>>Mayor promedio</option>
                <option value="semestre_desc" <?= $orden === 'semestre_desc' ? 'selected' : '' ?>>Semestre</option>
            </select>
        </div>
        <div class="col-12 col-sm-6 col-md-6 col-lg-3">
            <div class="filter-actions d-flex flex-wrap gap-2 justify-content-md-end">
                <button type="submit" class="btn btn-brand btn-sm flex-fill flex-md-grow-0 px-3">Filtrar</button>
                <a href="index.php" class="btn btn-soft btn-sm flex-fill flex-md-grow-0 px-3">Limpiar</a>
            </div>
        </div>
    </div>
</form>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-1">
        <span class="small text-muted me-1">Seguimiento:</span>
        <?php foreach ($riskTabs as $rk => $rLabel):
            $qs = http_build_query(array_filter(array_merge($baseRiskParams, ['riesgo' => $rk]), static fn($v) => $v !== ''));
            $href = 'index.php' . ($qs !== '' ? '?' . $qs : '');
        ?>
            <a href="<?= e($href) ?>" class="btn btn-sm <?= $riesgo === $rk ? 'btn-brand' : 'btn-soft' ?>"><?= e($rLabel) ?></a>
        <?php endforeach; ?>
    </div>
    <small id="quickFilterCount" class="text-muted">Mostrando <?= count($alumnos) ?> expediente<?= count($alumnos) === 1 ? '' : 's' ?></small>
</div>

<?php if ($q !== ''): ?>
    <div class="alert alert-light border d-flex justify-content-between align-items-center py-2 px-3 mb-3">
        <span class="small">Resultados para: <strong><?= e($q) ?></strong> (<?= count($alumnos) ?>)</span>
        <a href="index.php" class="small text-decoration-none">Ver todos</a>
    </div>
<?php endif; ?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-2">
    <div class="input-group input-group-sm" style="max-width: 300px;">
        <span class="input-group-text bg-white text-muted">Filtro rápido</span>
        <input type="text" id="quickFilterInput" class="form-control" placeholder="Filtrar tabla...">
    </div>
</div>

<div class="card app-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Matrícula</th>
                    <th>Estudiante</th>
                    <th>Grupo</th>
                    <th class="d-none d-sm-table-cell">Sem.</th>
                    <th>Promedio del alumno</th>
                    <th>Estatus</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody id="alumnosTableBody">
            <?php if (!$alumnos): ?>
                <tr><td colspan="7" class="text-center py-5 text-muted">Sin resultados para los filtros actuales.</td></tr>
            <?php else: ?>
                <?php foreach ($alumnos as $al):
                    $initials = mb_strtoupper(mb_substr($al['nombre'], 0, 1) . mb_substr($al['apellidos'], 0, 1));
                    [$lblEstado, $clsEstado] = $estadoLabels[$al['estado']] ?? [$al['estado'], 'badge-soft-neutral'];
                    $promVal = (float)$al['promedio'];
                    $reprobadas = (int)$al['reprobadas'];
                    $evaluadas = (int)$al['evaluadas'];
                    [, $rkLabel, $rkCls] = indicador_riesgo($promVal, $reprobadas, max(1, $evaluadas));
                    $pct = max(0, min(100, (int)round($promVal * 10)));
                    $searchBlob = $al['matricula'] . ' ' . $al['nombre'] . ' ' . $al['apellidos'] . ' ' . $al['email'] . ' ' . $al['grupo'] . ' ' . $lblEstado . ' ' . $rkLabel;
                ?>
                <tr data-student-row data-search="<?= e($searchBlob) ?>">
                    <td class="font-monospace small fw-semibold text-secondary"><?= e($al['matricula']) ?></td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="student-avatar d-none d-sm-inline-flex" aria-hidden="true"><?= e($initials) ?></span>
                            <div>
                                <a href="alumno.php?id=<?= (int)$al['id'] ?>" class="fw-semibold text-decoration-none text-dark">
                                    <?= e($al['apellidos'] . ', ' . $al['nombre']) ?>
                                </a>
                                <div class="small text-muted"><?= e($al['email']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td><span class="badge badge-soft-neutral"><?= e($al['grupo']) ?></span></td>
                    <td class="d-none d-sm-table-cell small"><?= (int)$al['semestre'] ?>.°</td>
                    <td>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold small"><?= number_format($promVal, 2) ?></span>
                            <div class="gpa-bar d-none d-lg-block" aria-hidden="true">
                                <div class="gpa-bar-fill" style="width: <?= $pct ?>%;"></div>
                            </div>
                            <span class="badge <?= $rkCls ?>"><?= e($rkLabel) ?></span>
                            <?php if ($reprobadas > 0): ?>
                                <span class="small text-danger"><?= $reprobadas ?> repr.</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td><span class="badge <?= $clsEstado ?>"><?= e($lblEstado) ?></span></td>
                    <td class="text-end col-actions">
                        <a href="alumno.php?id=<?= (int)$al['id'] ?>" class="btn btn-soft btn-sm">Ver expediente</a>
                        <?php if ($user['rol'] === 'admin'): ?>
                            <a href="alumno_form.php?id=<?= (int)$al['id'] ?>" class="btn btn-soft btn-sm">Editar</a>
                            <button type="button" class="btn btn-outline-danger btn-sm"
                                data-bs-toggle="modal" data-bs-target="#deleteStudentModal"
                                data-delete-id="<?= (int)$al['id'] ?>"
                                data-delete-label="<?= e($al['nombre'] . ' ' . $al['apellidos'] . ' (' . $al['matricula'] . ')') ?>">Eliminar</button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr id="quickFilterEmpty" class="d-none">
                    <td colspan="7" class="text-center py-4 text-muted small">Ningún expediente coincide con el filtro rápido.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($user['rol'] === 'admin'): ?>
<div class="modal fade" id="deleteStudentModal" tabindex="-1" aria-hidden="true" data-reusable-delete-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title h6 fw-bold">Confirmar eliminación</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small">
                ¿Deseas eliminar el expediente de <strong data-modal-delete-label></strong>? Se eliminarán también sus inscripciones y observaciones asociadas.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <form method="post" action="alumno_eliminar.php" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id" value="" data-modal-delete-id>
                    <button type="submit" class="btn btn-danger btn-sm">Eliminar</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/views/footer.php'; ?>
