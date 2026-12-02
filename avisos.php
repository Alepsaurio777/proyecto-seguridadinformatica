<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/academico.php';
$user = require_login();
$pdo = get_pdo();
$esAdmin = ($user['rol'] === 'admin');

$tipoFiltro = (string)($_GET['tipo'] ?? 'todos');
if (!in_array($tipoFiltro, ['todos', 'generales', 'expediente'], true)) {
    $tipoFiltro = 'todos';
}
$autorFiltro = (string)($_GET['autor'] ?? 'todos');
if (!in_array($autorFiltro, ['todos', 'mios'], true)) {
    $autorFiltro = 'todos';
}
$qFiltro = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80, 'UTF-8');

$buildBackUrl = static function (string $tipo, string $autor, string $q): string {
    $qs = http_build_query(array_filter([
        'tipo'  => $tipo !== 'todos' ? $tipo : '',
        'autor' => $autor !== 'todos' ? $autor : '',
        'q'     => $q,
    ], static fn($v) => $v !== ''));
    return 'avisos.php' . ($qs !== '' ? '?' . $qs : '');
};

$editando = null;
$editId = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
if ($editId && $editId > 0) {
    $stE = $pdo->prepare('SELECT * FROM avisos WHERE id = ? LIMIT 1');
    $stE->execute([$editId]);
    $rowE = $stE->fetch();
    if (!$rowE) {
        set_flash('warning', 'El aviso solicitado no existe.');
        header('Location: ' . $buildBackUrl($tipoFiltro, $autorFiltro, $qFiltro));
        exit;
    }
    if (!$esAdmin && (int)$rowE['usuario_id'] !== (int)$user['id']) {
        http_response_code(403);
        exit('Acceso denegado: solo puedes editar avisos publicados por tu cuenta.');
    }
    $editando = $rowE;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $accion = (string)($_POST['accion'] ?? 'guardar');
    $backUrl = $buildBackUrl(
        (string)($_POST['tipo_actual'] ?? $tipoFiltro),
        (string)($_POST['autor_actual'] ?? $autorFiltro),
        (string)($_POST['q_actual'] ?? $qFiltro)
    );

    if ($accion === 'eliminar') {
        $delId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($delId && $delId > 0) {
            $stD = $pdo->prepare('SELECT usuario_id FROM avisos WHERE id = ? LIMIT 1');
            $stD->execute([$delId]);
            $owner = $stD->fetchColumn();
            if ($owner !== false) {
                if (!$esAdmin && (int)$owner !== (int)$user['id']) {
                    http_response_code(403);
                    exit('Acceso denegado: no puedes eliminar avisos de otro usuario.');
                }
                $pdo->prepare('DELETE FROM avisos WHERE id = ?')->execute([$delId]);
                set_flash('success', 'Aviso eliminado.');
            } else {
                set_flash('warning', 'El aviso indicado ya no existe.');
            }
        }
        header('Location: ' . $backUrl);
        exit;
    }

    $avisoId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
    $titulo = trim((string)($_POST['titulo'] ?? ''));
    $contenido = trim((string)($_POST['contenido'] ?? ''));
    $alumnoIdRaw = filter_input(INPUT_POST, 'alumno_id', FILTER_VALIDATE_INT);
    $alumnoId = ($alumnoIdRaw && $alumnoIdRaw > 0) ? $alumnoIdRaw : null;

    if ($alumnoId !== null) {
        $chkAl = $pdo->prepare('SELECT 1 FROM alumnos WHERE id = ? LIMIT 1');
        $chkAl->execute([$alumnoId]);
        if (!$chkAl->fetchColumn()) {
            $alumnoId = null;
        }
    }

    if ($titulo === '' || $contenido === '') {
        set_flash('warning', 'Completa el asunto y el mensaje del aviso.');
    } elseif ($avisoId > 0) {
        $stU = $pdo->prepare('SELECT usuario_id FROM avisos WHERE id = ? LIMIT 1');
        $stU->execute([$avisoId]);
        $owner = $stU->fetchColumn();
        if ($owner === false) {
            set_flash('danger', 'El aviso ya no existe.');
        } elseif (!$esAdmin && (int)$owner !== (int)$user['id']) {
            http_response_code(403);
            exit('Acceso denegado: no puedes editar avisos de otro usuario.');
        } else {
            $upd = $pdo->prepare('UPDATE avisos SET alumno_id = ?, titulo = ?, contenido = ? WHERE id = ?');
            $upd->execute([$alumnoId, mb_substr($titulo, 0, 140), mb_substr($contenido, 0, 2000), $avisoId]);
            set_flash('success', 'Aviso actualizado.');
        }
    } else {
        $ins = $pdo->prepare('INSERT INTO avisos (alumno_id, usuario_id, titulo, contenido) VALUES (?, ?, ?, ?)');
        $ins->execute([$alumnoId, $user['id'], mb_substr($titulo, 0, 140), mb_substr($contenido, 0, 2000)]);
        set_flash('success', 'Aviso publicado.');
    }
    header('Location: ' . $backUrl);
    exit;
}

$alumnos = $pdo->query('SELECT id, matricula, nombre, apellidos FROM alumnos ORDER BY apellidos ASC, nombre ASC')->fetchAll();

$where = [];
$params = [];
if ($tipoFiltro === 'generales') {
    $where[] = 'a.alumno_id IS NULL';
} elseif ($tipoFiltro === 'expediente') {
    $where[] = 'a.alumno_id IS NOT NULL';
}
if ($autorFiltro === 'mios') {
    $where[] = 'a.usuario_id = ?';
    $params[] = (int)$user['id'];
}
if ($qFiltro !== '') {
    $qEsc = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $qFiltro);
    $like = '%' . $qEsc . '%';
    $where[] = "(a.titulo LIKE ? ESCAPE '\\\\' OR a.contenido LIKE ? ESCAPE '\\\\' OR u.nombre LIKE ? ESCAPE '\\\\' OR COALESCE(al.matricula, '') LIKE ? ESCAPE '\\\\' OR COALESCE(CONCAT(al.nombre, ' ', al.apellidos), '') LIKE ? ESCAPE '\\\\')";
    array_push($params, $like, $like, $like, $like, $like);
}

$sqlAvisos = '
    SELECT a.id, a.usuario_id, a.alumno_id, a.titulo, a.contenido, a.creado_en,
           u.nombre AS autor, u.rol AS autor_rol,
           al.matricula, al.nombre AS al_nombre, al.apellidos AS al_apellidos
    FROM avisos a
    INNER JOIN usuarios u ON u.id = a.usuario_id
    LEFT JOIN alumnos al ON al.id = a.alumno_id
';
if ($where) {
    $sqlAvisos .= ' WHERE ' . implode(' AND ', $where);
}
$sqlAvisos .= ' ORDER BY a.creado_en DESC, a.id DESC LIMIT 60';
$stAv = $pdo->prepare($sqlAvisos);
$stAv->execute($params);
$avisos = $stAv->fetchAll();

$pageTitle = 'Avisos · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="page-header">
    <h1 class="h3 page-title mb-1">Avisos y circulares</h1>
    <p class="text-muted small mb-0">Comunicados escolares y notas de seguimiento académico.</p>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card app-card card-body mb-3">
            <h2 class="h6 fw-semibold mb-3"><?= $editando ? 'Editar aviso' : 'Nuevo aviso' ?></h2>
            <form method="post" action="avisos.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="accion" value="guardar">
                <input type="hidden" name="id" value="<?= (int)($editando['id'] ?? 0) ?>">
                <input type="hidden" name="tipo_actual" value="<?= e($tipoFiltro) ?>">
                <input type="hidden" name="autor_actual" value="<?= e($autorFiltro) ?>">
                <input type="hidden" name="q_actual" value="<?= e($qFiltro) ?>">
                <div class="mb-3">
                    <label for="avAlumno" class="form-label small fw-semibold">Destinatario</label>
                    <select id="avAlumno" name="alumno_id" class="form-select form-select-sm" data-preview-source="destinatario">
                        <option value="">General (toda la comunidad)</option>
                        <?php foreach ($alumnos as $al): ?>
                            <option value="<?= (int)$al['id'] ?>" <?= (int)($editando['alumno_id'] ?? 0) === (int)$al['id'] ? 'selected' : '' ?>>
                                <?= e($al['matricula'] . ' · ' . $al['apellidos'] . ', ' . $al['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="avTitulo" class="form-label small fw-semibold mb-0">Asunto</label>
                        <small class="text-muted doc-submeta" data-char-counter="titulo">0/140</small>
                    </div>
                    <input type="text" id="avTitulo" name="titulo" class="form-control form-control-sm" data-preview-source="titulo" value="<?= e($editando['titulo'] ?? '') ?>" placeholder="Ej. Entrega de boletas parciales" required maxlength="140">
                </div>
                <div class="mb-3">
                    <label for="avContenido" class="form-label small fw-semibold">Mensaje</label>
                    <textarea id="avContenido" name="contenido" rows="3" class="form-control form-control-sm" data-preview-source="contenido" placeholder="Escribe el comunicado..." required maxlength="2000"><?= e($editando['contenido'] ?? '') ?></textarea>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-brand btn-sm"><?= $editando ? 'Guardar cambios' : 'Publicar' ?></button>
                    <?php if ($editando): ?>
                        <a href="<?= e($buildBackUrl($tipoFiltro, $autorFiltro, $qFiltro)) ?>" class="btn btn-soft btn-sm">Cancelar</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="card app-card card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 fw-semibold mb-0">Vista previa</h2>
                <span class="badge badge-soft-neutral text-truncate" style="max-width: 65%;" data-preview-target="destinatario">General</span>
            </div>
            <div class="preview-box">
                <div class="fw-semibold text-dark" data-preview-target="titulo" data-placeholder="Asunto del comunicado...">Asunto del comunicado...</div>
                <p class="small text-secondary mb-0 mt-1" data-preview-target="contenido" data-placeholder="El contenido aparecerá aquí conforme escribes.">El contenido aparecerá aquí conforme escribes.</p>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card app-card">
            <div class="card-header d-flex flex-column gap-2">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex flex-wrap gap-1">
                        <a href="<?= e($buildBackUrl('todos', $autorFiltro, $qFiltro)) ?>" class="btn btn-sm <?= $tipoFiltro === 'todos' ? 'btn-brand' : 'btn-soft' ?>">Todos</a>
                        <a href="<?= e($buildBackUrl('generales', $autorFiltro, $qFiltro)) ?>" class="btn btn-sm <?= $tipoFiltro === 'generales' ? 'btn-brand' : 'btn-soft' ?>">Generales</a>
                        <a href="<?= e($buildBackUrl('expediente', $autorFiltro, $qFiltro)) ?>" class="btn btn-sm <?= $tipoFiltro === 'expediente' ? 'btn-brand' : 'btn-soft' ?>">Por expediente</a>
                        <a href="<?= e($buildBackUrl($tipoFiltro, $autorFiltro === 'mios' ? 'todos' : 'mios', $qFiltro)) ?>" class="btn btn-sm <?= $autorFiltro === 'mios' ? 'btn-brand' : 'btn-soft' ?>">Mis avisos</a>
                    </div>
                    <span class="badge badge-soft-neutral"><?= count($avisos) ?></span>
                </div>
                <form method="get" action="avisos.php" class="d-flex gap-1">
                    <?php if ($tipoFiltro !== 'todos'): ?><input type="hidden" name="tipo" value="<?= e($tipoFiltro) ?>"><?php endif; ?>
                    <?php if ($autorFiltro !== 'todos'): ?><input type="hidden" name="autor" value="<?= e($autorFiltro) ?>"><?php endif; ?>
                    <input type="search" name="q" class="form-control form-control-sm" value="<?= e($qFiltro) ?>" placeholder="Buscar por asunto, mensaje, alumno o autor..." maxlength="80">
                    <button type="submit" class="btn btn-soft btn-sm flex-shrink-0">Buscar</button>
                    <?php if ($qFiltro !== ''): ?><a href="<?= e($buildBackUrl($tipoFiltro, $autorFiltro, '')) ?>" class="btn btn-soft btn-sm flex-shrink-0">Limpiar</a><?php endif; ?>
                </form>
            </div>
            <div class="list-group list-group-flush">
                <?php if (!$avisos): ?>
                    <div class="list-group-item text-center text-muted small py-4">Sin avisos para los filtros seleccionados.</div>
                <?php else: ?>
                    <?php foreach ($avisos as $av):
                        $puedeGestionar = $esAdmin || ((int)$av['usuario_id'] === (int)$user['id']);
                    ?>
                    <div class="list-group-item py-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <span class="fw-semibold small text-dark"><?= e($av['titulo']) ?></span>
                            <?php if ($av['matricula']): ?>
                                <a href="alumno.php?id=<?= (int)$av['alumno_id'] ?>" class="badge badge-soft-primary text-decoration-none flex-shrink-0">
                                    <?= e($av['matricula'] . ' · ' . $av['al_nombre'] . ' ' . $av['al_apellidos']) ?>
                                </a>
                            <?php else: ?>
                                <span class="badge badge-soft-neutral flex-shrink-0">General</span>
                            <?php endif; ?>
                        </div>
                        <p class="small text-secondary mb-2"><?= nl2br(e($av['contenido'])) ?></p>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="d-flex flex-wrap align-items-center gap-2 text-muted doc-submeta">
                                <span><?= e($av['autor']) ?></span>
                                <span class="badge role-pill"><?= e($av['autor_rol'] === 'admin' ? 'Coordinación' : 'Docente') ?></span>
                                <span>· <?= e(formatear_fecha($av['creado_en'])) ?></span>
                            </div>
                            <?php if ($puedeGestionar): ?>
                            <div class="d-flex gap-1">
                                <a href="avisos.php?editar=<?= (int)$av['id'] ?>" class="btn btn-soft btn-sm">Editar</a>
                                <button type="button" class="btn btn-outline-danger btn-sm"
                                    data-bs-toggle="modal" data-bs-target="#deleteAvisoModal"
                                    data-delete-id="<?= (int)$av['id'] ?>"
                                    data-delete-label="<?= e($av['titulo']) ?>">Eliminar</button>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="deleteAvisoModal" tabindex="-1" aria-hidden="true" data-reusable-delete-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title h6 fw-bold">Eliminar aviso</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small">¿Deseas eliminar el aviso <strong data-modal-delete-label></strong>?</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <form method="post" action="avisos.php" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="tipo_actual" value="<?= e($tipoFiltro) ?>">
                    <input type="hidden" name="autor_actual" value="<?= e($autorFiltro) ?>">
                    <input type="hidden" name="q_actual" value="<?= e($qFiltro) ?>">
                    <input type="hidden" name="id" value="" data-modal-delete-id>
                    <button type="submit" class="btn btn-danger btn-sm">Eliminar</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/views/footer.php'; ?>
