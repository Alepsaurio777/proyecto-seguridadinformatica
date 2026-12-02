<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/academico.php';
require_login();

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
        a.matricula, a.nombre, a.apellidos, a.email, a.carrera, a.grupo, a.semestre, a.estado, a.promedio,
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
$rows = $stmt->fetchAll();

$estadoTxt = ['activo' => 'Activo', 'baja_temporal' => 'Baja temporal', 'egresado' => 'Egresado'];
$riesgoTxt = ['' => 'Todos', 'alerta' => 'Con riesgo', 'alto' => 'Riesgo alto', 'medio' => 'En riesgo', 'regular' => 'Regular'];

$filename = 'reporte_alumnos_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, [
    'Filtro_Busqueda', csv_safe_cell($q !== '' ? $q : 'Sin filtro'),
    'Grupo', csv_safe_cell($grupo !== '' ? $grupo : 'Todos'),
    'Estatus', csv_safe_cell($estado !== '' ? ($estadoTxt[$estado] ?? $estado) : 'Todos'),
    'Seguimiento', csv_safe_cell($riesgoTxt[$riesgo]),
], ',', '"', '');
fputcsv($out, ['Matricula', 'Nombre', 'Apellidos', 'Correo', 'Carrera', 'Grupo', 'Semestre', 'Estatus', 'Promedio', 'Evaluadas', 'Reprobadas', 'Seguimiento'], ',', '"', '');

foreach ($rows as $r) {
    $promVal = (float)$r['promedio'];
    $reprobadas = (int)$r['reprobadas'];
    $evaluadas = (int)$r['evaluadas'];
    [, $rkLabel] = indicador_riesgo($promVal, $reprobadas, max(1, $evaluadas));
    fputcsv($out, [
        csv_safe_cell($r['matricula']),
        csv_safe_cell($r['nombre']),
        csv_safe_cell($r['apellidos']),
        csv_safe_cell($r['email']),
        csv_safe_cell($r['carrera']),
        csv_safe_cell($r['grupo']),
        (int)$r['semestre'],
        csv_safe_cell($estadoTxt[$r['estado']] ?? $r['estado']),
        number_format($promVal, 2, '.', ''),
        $evaluadas,
        $reprobadas,
        csv_safe_cell($rkLabel),
    ], ',', '"', '');
}
fclose($out);
exit;
