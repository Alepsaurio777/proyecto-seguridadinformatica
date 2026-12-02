<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/academico.php';
$user = require_login();
$pdo = get_pdo();
$esAdmin = ($user['rol'] === 'admin');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit('Identificador de estudiante inválido.');
}

$periodoFiltro = validar_periodo($_GET['periodo'] ?? '');
$selfUrl = 'alumno.php?id=' . $id . ($periodoFiltro !== '' ? '&periodo=' . rawurlencode($periodoFiltro) : '');

$stmt = $pdo->prepare('SELECT * FROM alumnos WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$alumno = $stmt->fetch();
if (!$alumno) {
    http_response_code(404);
    exit('Expediente no encontrado.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $accion = (string)($_POST['accion'] ?? 'observacion');
    $periodoPost = validar_periodo($_POST['periodo_filtro'] ?? $periodoFiltro);
    $redirectUrl = 'alumno.php?id=' . $id . ($periodoPost !== '' ? '&periodo=' . rawurlencode($periodoPost) : '');

    if ($accion === 'inscribir') {
        require_role('admin');
        if ($alumno['estado'] !== 'activo') {
            set_flash('warning', 'Solo se pueden inscribir materias a estudiantes con estatus Activo.');
            header('Location: ' . $redirectUrl);
            exit;
        }
        $materiaId = filter_input(INPUT_POST, 'materia_id', FILTER_VALIDATE_INT);
        $periodo = (string)($_POST['periodo'] ?? PERIODO_ACTUAL);
        $calRaw = trim((string)($_POST['calificacion'] ?? ''));

        $calVal = null;
        $calOk = true;
        if ($calRaw !== '') {
            $parsed = filter_var($calRaw, FILTER_VALIDATE_FLOAT);
            if ($parsed === false || !is_finite($parsed) || $parsed < 0.0 || $parsed > 10.0) {
                $calOk = false;
            } else {
                $calVal = round($parsed, 2);
            }
        }

        $chkMat = $pdo->prepare('SELECT 1 FROM materias WHERE id = ? LIMIT 1');
        $chkMat->execute([$materiaId ?: 0]);
        if (!$materiaId || !$chkMat->fetchColumn() || !in_array($periodo, PERIODOS_CATALOGO, true) || !$calOk) {
            set_flash('danger', 'Verifica la materia, periodo y calificación (0 a 10).');
        } else {
            $dup = $pdo->prepare('SELECT 1 FROM inscripciones WHERE alumno_id = ? AND materia_id = ? AND periodo = ? LIMIT 1');
            $dup->execute([$id, $materiaId, $periodo]);
            if ($dup->fetchColumn()) {
                set_flash('warning', 'La asignatura ya está inscrita en el periodo ' . $periodo . '. Edita su calificación directamente en la tabla.');
            } else {
                $pdo->beginTransaction();
                try {
                    $ins = $pdo->prepare('INSERT INTO inscripciones (alumno_id, materia_id, periodo, calificacion) VALUES (:al, :mat, :per, :cal)');
                    $ins->bindValue(':al', $id, PDO::PARAM_INT);
                    $ins->bindValue(':mat', $materiaId, PDO::PARAM_INT);
                    $ins->bindValue(':per', $periodo, PDO::PARAM_STR);
                    $ins->bindValue(':cal', $calVal, $calVal === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
                    $ins->execute();
                    recalcular_promedio_alumno($pdo, $id);
                    $pdo->commit();
                    set_flash('success', 'Inscripción registrada.');
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    set_flash('danger', 'No se pudo guardar la inscripción.');
                }
            }
        }
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($accion === 'baja_inscripcion') {
        require_role('admin');
        $inscId = filter_input(INPUT_POST, 'inscripcion_id', FILTER_VALIDATE_INT);
        if ($inscId && $inscId > 0) {
            $pdo->beginTransaction();
            try {
                $del = $pdo->prepare('DELETE FROM inscripciones WHERE id = ? AND alumno_id = ?');
                $del->execute([$inscId, $id]);
                if ($del->rowCount() > 0) {
                    recalcular_promedio_alumno($pdo, $id);
                    $pdo->commit();
                    set_flash('success', 'Inscripción dada de baja.');
                } else {
                    $pdo->rollBack();
                    set_flash('warning', 'La inscripción indicada no existe.');
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'No se pudo dar de baja la inscripción.');
            }
        }
        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($accion === 'calificar') {
        $inscId = filter_input(INPUT_POST, 'inscripcion_id', FILTER_VALIDATE_INT);
        $calRaw = trim((string)($_POST['calificacion'] ?? ''));
        $calVal = null;
        $calOk = true;
        if ($calRaw !== '') {
            $parsed = filter_var($calRaw, FILTER_VALIDATE_FLOAT);
            if ($parsed === false || !is_finite($parsed) || $parsed < 0.0 || $parsed > 10.0) {
                $calOk = false;
            } else {
                $calVal = round($parsed, 2);
            }
        }
        if (!$inscId || $inscId < 1 || !$calOk) {
            set_flash('danger', 'Ingresa una calificación válida entre 0.00 y 10.00 (o vacía para En curso).');
        } else {
            $pdo->beginTransaction();
            try {
                $chk = $pdo->prepare('SELECT 1 FROM inscripciones WHERE id = ? AND alumno_id = ? LIMIT 1');
                $chk->execute([$inscId, $id]);
                if (!$chk->fetchColumn()) {
                    $pdo->rollBack();
                    set_flash('warning', 'La inscripción indicada no existe.');
                } else {
                    $upd = $pdo->prepare('UPDATE inscripciones SET calificacion = :cal WHERE id = :iid AND alumno_id = :al');
                    $upd->bindValue(':cal', $calVal, $calVal === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
                    $upd->bindValue(':iid', $inscId, PDO::PARAM_INT);
                    $upd->bindValue(':al', $id, PDO::PARAM_INT);
                    $upd->execute();
                    recalcular_promedio_alumno($pdo, $id);
                    $pdo->commit();
                    set_flash('success', 'Calificación actualizada.');
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'No se pudo actualizar la calificación.');
            }
        }
        header('Location: ' . $redirectUrl);
        exit;
    }

    // Observacion academica
    $titulo = trim((string)($_POST['titulo'] ?? ''));
    $contenido = trim((string)($_POST['contenido'] ?? ''));
    if ($titulo === '' || $contenido === '') {
        set_flash('warning', 'Completa el asunto y el contenido de la observación.');
    } else {
        $ins = $pdo->prepare('INSERT INTO avisos (alumno_id, usuario_id, titulo, contenido) VALUES (?, ?, ?, ?)');
        $ins->execute([$id, $user['id'], mb_substr($titulo, 0, 140), mb_substr($contenido, 0, 2000)]);
        set_flash('success', 'Observación guardada.');
    }
    header('Location: ' . $redirectUrl);
    exit;
}

$stmtTodas = $pdo->prepare('
    SELECT i.id AS insc_id, m.id AS materia_id, m.clave, m.nombre, m.creditos, i.periodo, i.calificacion
    FROM inscripciones i
    INNER JOIN materias m ON m.id = i.materia_id
    WHERE i.alumno_id = ?
    ORDER BY i.periodo DESC, m.clave ASC
');
$stmtTodas->execute([$id]);
$todasInscripciones = $stmtTodas->fetchAll();

// Creditos, reprobadas pendientes y evaluadas globales
$aprobadasMap = [];
$creditosEnCurso = 0;
$materiasEvaluadas = 0;
foreach ($todasInscripciones as $in) {
    if ($in['calificacion'] === null) {
        $creditosEnCurso += (int)$in['creditos'];
    } else {
        $materiasEvaluadas++;
        if ((float)$in['calificacion'] >= CALIFICACION_MINIMA) {
            $aprobadasMap[(int)$in['materia_id']] = (int)$in['creditos'];
        }
    }
}
$reprobadasPendMap = [];
foreach ($todasInscripciones as $in) {
    if ($in['calificacion'] !== null && (float)$in['calificacion'] < CALIFICACION_MINIMA) {
        $mid = (int)$in['materia_id'];
        if (!isset($aprobadasMap[$mid])) {
            $reprobadasPendMap[$mid] = true;
        }
    }
}
$reprobadasTotal = count($reprobadasPendMap);
$creditosAprobados = array_sum($aprobadasMap);

if ($periodoFiltro !== '') {
    $inscripciones = array_values(array_filter($todasInscripciones, static fn($x) => $x['periodo'] === $periodoFiltro));
} else {
    $inscripciones = $todasInscripciones;
}

$periodoObjetivo = $periodoFiltro !== '' ? $periodoFiltro : PERIODO_ACTUAL;
$inscritasEnObjetivo = [];
foreach ($todasInscripciones as $in) {
    if ($in['periodo'] === $periodoObjetivo) {
        $inscritasEnObjetivo[(int)$in['materia_id']] = true;
    }
}

$evalPeriodo = array_filter($inscripciones, static fn($x) => $x['calificacion'] !== null);
$promPeriodo = count($evalPeriodo) > 0
    ? array_sum(array_map(static fn($x) => (float)$x['calificacion'], $evalPeriodo)) / count($evalPeriodo)
    : null;

[, $rkLabel, $rkCls] = indicador_riesgo((float)$alumno['promedio'], $reprobadasTotal, max(1, $materiasEvaluadas));

$materiasCatalogo = $pdo->query('SELECT id, clave, nombre FROM materias ORDER BY clave ASC')->fetchAll();

$stmtDocs = $pdo->prepare('SELECT id, titulo, nombre_original, mime_type, tamano_bytes FROM documentos WHERE alumno_id = ? ORDER BY creado_en DESC');
$stmtDocs->execute([$id]);
$docsAlumno = $stmtDocs->fetchAll();

$stmtObs = $pdo->prepare('
    SELECT a.titulo, a.contenido, a.creado_en, u.nombre AS autor
    FROM avisos a
    INNER JOIN usuarios u ON u.id = a.usuario_id
    WHERE a.alumno_id = ?
    ORDER BY a.creado_en DESC
');
$stmtObs->execute([$id]);
$observaciones = $stmtObs->fetchAll();

$estadoLabels = [
    'activo'        => ['Activo', 'badge-soft-success'],
    'baja_temporal' => ['Baja temporal', 'badge-soft-warning'],
    'egresado'      => ['Egresado', 'badge-soft-primary'],
];
[$lblEstado, $clsEstado] = $estadoLabels[$alumno['estado']] ?? [$alumno['estado'], 'badge-soft-neutral'];
$initials = mb_strtoupper(mb_substr($alumno['nombre'], 0, 1) . mb_substr($alumno['apellidos'], 0, 1));

$pageTitle = $alumno['nombre'] . ' ' . $alumno['apellidos'] . ' · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
    <div class="d-flex align-items-center gap-3">
        <span class="student-avatar student-avatar-lg" aria-hidden="true"><?= e($initials) ?></span>
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1 class="h4 page-title mb-0"><?= e($alumno['nombre'] . ' ' . $alumno['apellidos']) ?></h1>
                <span class="badge <?= $clsEstado ?>"><?= e($lblEstado) ?></span>
                <span class="badge <?= $rkCls ?>"><?= e($rkLabel) ?></span>
            </div>
            <div class="small text-muted">Matrícula <span class="font-monospace fw-semibold"><?= e($alumno['matricula']) ?></span> · <?= e($alumno['carrera']) ?></div>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($esAdmin): ?>
            <a href="alumno_form.php?id=<?= (int)$id ?>" class="btn btn-brand btn-sm">Editar</a>
        <?php endif; ?>
        <a href="index.php" class="btn btn-soft btn-sm">Volver</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card app-card mb-4">
            <div class="card-header fw-semibold">Datos generales</div>
            <div class="card-body">
                <dl class="row mb-0 small g-2">
                    <dt class="col-5 text-muted">Matrícula</dt><dd class="col-7 font-monospace mb-0"><?= e($alumno['matricula']) ?></dd>
                    <dt class="col-5 text-muted">Correo</dt><dd class="col-7 text-break mb-0"><?= e($alumno['email']) ?></dd>
                    <dt class="col-5 text-muted">Grupo</dt><dd class="col-7 mb-0"><span class="badge badge-soft-neutral"><?= e($alumno['grupo']) ?></span></dd>
                    <dt class="col-5 text-muted">Semestre</dt><dd class="col-7 mb-0"><?= (int)$alumno['semestre'] ?>.° semestre</dd>
                    <dt class="col-5 text-muted">Carrera</dt><dd class="col-7 mb-0"><?= e($alumno['carrera']) ?></dd>
                    <dt class="col-5 text-muted">Promedio del alumno</dt>
                    <dd class="col-7 fw-bold mb-0">
                        <?= number_format((float)$alumno['promedio'], 2) ?>
                        <span class="fw-normal text-muted doc-submeta">(<?= $materiasEvaluadas ?> evaluada<?= $materiasEvaluadas === 1 ? '' : 's' ?>)</span>
                    </dd>
                    <dt class="col-5 text-muted">Seguimiento</dt>
                    <dd class="col-7 mb-0">
                        <span class="badge <?= $rkCls ?>"><?= e($rkLabel) ?></span>
                        <?php if ($reprobadasTotal > 0): ?>
                            <span class="small text-danger ms-1"><?= $reprobadasTotal ?> reprobada<?= $reprobadasTotal === 1 ? '' : 's' ?></span>
                        <?php endif; ?>
                    </dd>
                    <dt class="col-5 text-muted">Créditos</dt><dd class="col-7 mb-0"><?= $creditosAprobados ?> aprobados · <?= $creditosEnCurso ?> en curso</dd>
                </dl>
            </div>
        </div>

        <div class="card app-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Documentos</span>
                <span class="badge badge-soft-neutral"><?= count($docsAlumno) ?></span>
            </div>
            <div class="card-body">
                <?php if (!$docsAlumno): ?>
                    <p class="small text-muted mb-2">Sin documentos adjuntos.</p>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2 mb-2">
                    <?php foreach ($docsAlumno as $doc): ?>
                        <div class="d-flex justify-content-between align-items-center gap-2 border rounded p-2">
                            <div class="min-w-0">
                                <div class="small fw-semibold text-truncate"><?= e($doc['titulo']) ?></div>
                                <div class="text-muted doc-submeta"><?= e($doc['nombre_original']) ?> · <?= e(formatear_tamano((int)$doc['tamano_bytes'])) ?></div>
                            </div>
                            <div class="d-flex gap-1 flex-shrink-0">
                                <a href="descargar.php?id=<?= (int)$doc['id'] ?>&amp;modo=ver" target="_blank" rel="noopener noreferrer" class="btn btn-soft btn-sm">Ver</a>
                                <a href="descargar.php?id=<?= (int)$doc['id'] ?>" class="btn btn-brand btn-sm">Descargar</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <a href="documentos.php" class="small text-decoration-none">Ir a documentos →</a>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card app-card mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-semibold">Materias y calificaciones</span>
                    <span class="badge badge-soft-neutral"><?= count($inscripciones) ?></span>
                    <?php if ($periodoFiltro !== '' && $promPeriodo !== null): ?>
                        <span class="small text-muted">Prom. <?= e($periodoFiltro) ?>: <strong><?= number_format($promPeriodo, 2) ?></strong></span>
                    <?php endif; ?>
                </div>
                <form method="get" action="alumno.php" class="d-flex align-items-center gap-1 m-0">
                    <input type="hidden" name="id" value="<?= (int)$id ?>">
                    <label for="periodoFiltro" class="small text-muted mb-0 me-1">Periodo:</label>
                    <select id="periodoFiltro" name="periodo" class="form-select form-select-sm" style="width:auto;" data-auto-submit="1">
                        <option value="">Todos</option>
                        <?php foreach (PERIODOS_CATALOGO as $per): ?>
                            <option value="<?= e($per) ?>" <?= $periodoFiltro === $per ? 'selected' : '' ?>><?= e($per) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-soft btn-sm">Ver</button>
                </form>
            </div>
            <?php if ($esAdmin && $alumno['estado'] === 'activo'): ?>
            <div class="card-body border-bottom bg-light">
                <form method="post" action="<?= e($selfUrl) ?>" class="row g-2 align-items-end">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="inscribir">
                    <input type="hidden" name="periodo_filtro" value="<?= e($periodoFiltro) ?>">
                    <div class="col-12 col-md-5">
                        <label for="inscMateria" class="form-label small fw-semibold mb-1">Inscribir asignatura</label>
                        <select id="inscMateria" name="materia_id" class="form-select form-select-sm" required>
                            <?php foreach ($materiasCatalogo as $m):
                                $ya = isset($inscritasEnObjetivo[(int)$m['id']]);
                            ?>
                                <option value="<?= (int)$m['id'] ?>"><?= e($m['clave'] . ' · ' . $m['nombre'] . ($ya ? ' (ya inscrita en ' . $periodoObjetivo . ')' : '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="inscPeriodo" class="form-label small fw-semibold mb-1">Periodo</label>
                        <select id="inscPeriodo" name="periodo" class="form-select form-select-sm">
                            <?php foreach (PERIODOS_CATALOGO as $per): ?>
                                <option value="<?= e($per) ?>" <?= $per === $periodoObjetivo ? 'selected' : '' ?>><?= e($per) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="inscCalif" class="form-label small fw-semibold mb-1">Calif.</label>
                        <input type="number" id="inscCalif" step="0.01" min="0" max="10" name="calificacion" class="form-control form-control-sm" placeholder="Opcional">
                    </div>
                    <div class="col-12 col-md-3">
                        <button type="submit" class="btn btn-brand btn-sm w-100">Inscribir</button>
                    </div>
                </form>
            </div>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Clave</th><th>Asignatura</th><th>Periodo</th><th>Estatus</th><th>Calificación</th><?php if ($esAdmin): ?><th class="text-end">Baja</th><?php endif; ?></tr></thead>
                    <tbody>
                    <?php if (!$inscripciones): ?>
                        <tr><td colspan="<?= $esAdmin ? 6 : 5 ?>" class="text-center text-muted py-4">Sin inscripciones registradas<?= $periodoFiltro !== '' ? ' en el periodo ' . e($periodoFiltro) : '' ?>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($inscripciones as $in):
                            $calFloat = $in['calificacion'] !== null ? (float)$in['calificacion'] : null;
                            [$lblMat, $clsMat] = estado_materia($calFloat);
                        ?>
                        <tr>
                            <td class="font-monospace small fw-semibold"><?= e($in['clave']) ?></td>
                            <td class="small"><?= e($in['nombre']) ?> <span class="text-muted">(<?= (int)$in['creditos'] ?> cr.)</span></td>
                            <td class="small"><?= e($in['periodo']) ?></td>
                            <td><span class="badge <?= $clsMat ?>"><?= e($lblMat) ?></span></td>
                            <td>
                                <form method="post" action="<?= e($selfUrl) ?>" class="d-flex align-items-center gap-1 m-0">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="accion" value="calificar">
                                    <input type="hidden" name="periodo_filtro" value="<?= e($periodoFiltro) ?>">
                                    <input type="hidden" name="inscripcion_id" value="<?= (int)$in['insc_id'] ?>">
                                    <input type="number" step="0.01" min="0" max="10" name="calificacion" class="form-control form-control-sm" style="width:78px;" value="<?= $calFloat !== null ? e(number_format($calFloat, 2, '.', '')) : '' ?>" placeholder="—">
                                    <button type="submit" class="btn btn-soft btn-sm">OK</button>
                                </form>
                            </td>
                            <?php if ($esAdmin): ?>
                            <td class="text-end">
                                <button type="button" class="btn btn-outline-danger btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#dropEnrollmentModal"
                                    data-delete-id="<?= (int)$in['insc_id'] ?>"
                                    data-delete-label="<?= e($in['clave'] . ' · ' . $in['nombre'] . ' (' . $in['periodo'] . ')') ?>">Quitar</button>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card app-card">
            <div class="card-header fw-semibold">Observaciones</div>
            <div class="card-body">
                <form method="post" action="<?= e($selfUrl) ?>" class="mb-4">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="observacion">
                    <input type="hidden" name="periodo_filtro" value="<?= e($periodoFiltro) ?>">
                    <div class="mb-2">
                        <input type="text" name="titulo" class="form-control form-control-sm" placeholder="Asunto" required maxlength="140">
                    </div>
                    <div class="mb-2">
                        <textarea name="contenido" rows="2" class="form-control form-control-sm" placeholder="Escribe una observación..." required maxlength="2000"></textarea>
                    </div>
                    <button type="submit" class="btn btn-brand btn-sm">Guardar</button>
                </form>

                <?php if (!$observaciones): ?>
                    <p class="text-muted small mb-0">Sin observaciones registradas.</p>
                <?php else: ?>
                    <?php foreach ($observaciones as $obs): ?>
                        <div class="border-top pt-3 mt-3">
                            <div class="fw-semibold small text-dark"><?= e($obs['titulo']) ?></div>
                            <p class="mb-1 small text-secondary"><?= nl2br(e($obs['contenido'])) ?></p>
                            <div class="text-muted doc-submeta"><?= e($obs['autor']) ?> · <?= e(formatear_fecha($obs['creado_en'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($esAdmin): ?>
<div class="modal fade" id="dropEnrollmentModal" tabindex="-1" aria-hidden="true" data-reusable-delete-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title h6 fw-bold">Confirmar baja de materia</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small">
                ¿Deseas dar de baja la inscripción <strong data-modal-delete-label></strong> de este expediente?
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <form method="post" action="<?= e($selfUrl) ?>" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="baja_inscripcion">
                    <input type="hidden" name="periodo_filtro" value="<?= e($periodoFiltro) ?>">
                    <input type="hidden" name="inscripcion_id" value="" data-modal-delete-id>
                    <button type="submit" class="btn btn-danger btn-sm">Dar de baja</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/views/footer.php'; ?>
