<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/academico.php';
$user = require_login();
$pdo = get_pdo();
$esAdmin = ($user['rol'] === 'admin');

$allowed = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'txt'  => 'text/plain',
];
$maxBytes = 2 * 1024 * 1024;

// Detectar exceso de post_max_size antes de verify_csrf()
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    set_flash('danger', 'El archivo enviado supera el límite máximo permitido (2 MB).');
    header('Location: documentos.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $accion = (string)($_POST['accion'] ?? 'subir');

    if ($accion === 'eliminar') {
        $docId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($docId && $docId > 0) {
            $stD = $pdo->prepare('SELECT id, usuario_id, nombre_fisico FROM documentos WHERE id = ? LIMIT 1');
            $stD->execute([$docId]);
            $docRow = $stD->fetch();
            if ($docRow) {
                if (!$esAdmin && (int)$docRow['usuario_id'] !== (int)$user['id']) {
                    http_response_code(403);
                    exit('Acceso denegado: no puedes eliminar documentos de otro usuario.');
                }
                $pdo->prepare('DELETE FROM documentos WHERE id = ?')->execute([$docId]);
                $fname = basename((string)$docRow['nombre_fisico']);
                $baseUploads = realpath(__DIR__ . '/storage/uploads');
                if ($baseUploads !== false && preg_match('/^[a-zA-Z0-9_-]+\.dat$/', $fname)) {
                    $realBase = rtrim($baseUploads, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
                    $targetPath = realpath($realBase . $fname);
                    if ($targetPath !== false && str_starts_with($targetPath, $realBase) && is_file($targetPath)) {
                        @unlink($targetPath);
                    }
                }
                set_flash('success', 'Documento eliminado.');
            } else {
                set_flash('warning', 'El documento indicado no existe.');
            }
        }
        header('Location: documentos.php');
        exit;
    }

    $titulo = trim((string)($_POST['titulo'] ?? ''));
    $alumnoIdRaw = filter_input(INPUT_POST, 'alumno_id', FILTER_VALIDATE_INT);
    $alumnoId = ($alumnoIdRaw && $alumnoIdRaw > 0) ? $alumnoIdRaw : null;

    if ($alumnoId !== null) {
        $chkAl = $pdo->prepare('SELECT 1 FROM alumnos WHERE id = ? LIMIT 1');
        $chkAl->execute([$alumnoId]);
        if (!$chkAl->fetchColumn()) {
            $alumnoId = null;
        }
    }

    $errCode = (int)($_FILES['archivo']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($titulo === '') {
        set_flash('danger', 'Proporciona un título para el documento.');
    } elseif ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
        set_flash('danger', 'El archivo supera el límite máximo permitido de 2 MB.');
    } elseif ($errCode === UPLOAD_ERR_NO_FILE) {
        set_flash('danger', 'Selecciona un archivo para subir.');
    } elseif ($errCode !== UPLOAD_ERR_OK) {
        set_flash('danger', 'La carga del archivo se interrumpió; inténtalo nuevamente.');
    } else {
        $file = $_FILES['archivo'];
        $tmpPath = (string)$file['tmp_name'];
        $fileSize = (int)$file['size'];
        $origName = basename((string)$file['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $realMime = $finfo->file($tmpPath) ?: '';

        $uploadDir = __DIR__ . '/storage/uploads';
        if ($fileSize <= 0) {
            set_flash('danger', 'El archivo seleccionado está vacío.');
        } elseif ($fileSize > $maxBytes) {
            set_flash('danger', 'El archivo supera el límite máximo de 2 MB.');
        } elseif (!isset($allowed[$ext]) || $allowed[$ext] !== $realMime) {
            set_flash('danger', 'Formato no permitido. Solo PDF, JPG, PNG o TXT.');
        } elseif (in_array($ext, ['jpg', 'jpeg', 'png'], true) && @getimagesize($tmpPath) === false) {
            set_flash('danger', 'La imagen seleccionada no es válida.');
        } elseif (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            set_flash('danger', 'El directorio de almacenamiento no está disponible.');
        } else {
            $safePhysical = bin2hex(random_bytes(16)) . '.dat';
            $dest = $uploadDir . '/' . $safePhysical;
            if (!move_uploaded_file($tmpPath, $dest)) {
                set_flash('danger', 'No se pudo almacenar el archivo en el servidor.');
            } else {
                try {
                    $ins = $pdo->prepare('INSERT INTO documentos (alumno_id, usuario_id, titulo, nombre_original, nombre_fisico, mime_type, tamano_bytes) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $ins->execute([$alumnoId, $user['id'], mb_substr($titulo, 0, 140), mb_substr($origName, 0, 255), $safePhysical, $realMime, $fileSize]);
                    set_flash('success', 'Documento subido correctamente.');
                } catch (Throwable $e) {
                    @unlink($dest);
                    set_flash('danger', 'No se pudo registrar el documento en la base de datos.');
                }
            }
        }
    }
    header('Location: documentos.php');
    exit;
}

$filtro = (string)($_GET['filtro'] ?? 'todos');
if (!in_array($filtro, ['todos', 'generales', 'expediente'], true)) {
    $filtro = 'todos';
}
$formato = (string)($_GET['formato'] ?? 'todos');
if (!in_array($formato, ['todos', 'pdf', 'imagen', 'txt'], true)) {
    $formato = 'todos';
}
$qFiltro = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80, 'UTF-8');

$buildDocUrl = static function (string $f, string $fmt, string $q): string {
    $qs = http_build_query(array_filter([
        'filtro'  => $f !== 'todos' ? $f : '',
        'formato' => $fmt !== 'todos' ? $fmt : '',
        'q'       => $q,
    ], static fn($v) => $v !== ''));
    return 'documentos.php' . ($qs !== '' ? '?' . $qs : '');
};

$alumnos = $pdo->query('SELECT id, matricula, nombre, apellidos FROM alumnos ORDER BY apellidos ASC, nombre ASC')->fetchAll();

$where = [];
$params = [];
if ($filtro === 'generales') {
    $where[] = 'd.alumno_id IS NULL';
} elseif ($filtro === 'expediente') {
    $where[] = 'd.alumno_id IS NOT NULL';
}
if ($formato === 'pdf') {
    $where[] = "d.mime_type = 'application/pdf'";
} elseif ($formato === 'imagen') {
    $where[] = "d.mime_type IN ('image/jpeg', 'image/png')";
} elseif ($formato === 'txt') {
    $where[] = "d.mime_type = 'text/plain'";
}
if ($qFiltro !== '') {
    $qEsc = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $qFiltro);
    $like = '%' . $qEsc . '%';
    $where[] = "(d.titulo LIKE ? ESCAPE '\\\\' OR d.nombre_original LIKE ? ESCAPE '\\\\' OR u.nombre LIKE ? ESCAPE '\\\\' OR COALESCE(al.matricula, '') LIKE ? ESCAPE '\\\\' OR COALESCE(CONCAT(al.nombre, ' ', al.apellidos), '') LIKE ? ESCAPE '\\\\')";
    array_push($params, $like, $like, $like, $like, $like);
}

$sqlDocs = '
    SELECT d.id, d.usuario_id, d.alumno_id, d.titulo, d.nombre_original, d.mime_type, d.tamano_bytes, d.creado_en,
           u.nombre AS autor, al.matricula, al.nombre AS al_nombre, al.apellidos AS al_apellidos
    FROM documentos d
    INNER JOIN usuarios u ON u.id = d.usuario_id
    LEFT JOIN alumnos al ON al.id = d.alumno_id
';
if ($where) {
    $sqlDocs .= ' WHERE ' . implode(' AND ', $where);
}
$sqlDocs .= ' ORDER BY d.creado_en DESC, d.id DESC';
$stDocs = $pdo->prepare($sqlDocs);
$stDocs->execute($params);
$docs = $stDocs->fetchAll();

$typeMap = [
    'application/pdf' => 'PDF',
    'image/jpeg'      => 'JPG',
    'image/png'       => 'PNG',
    'text/plain'      => 'TXT',
];

$pageTitle = 'Documentos · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="page-header">
    <h1 class="h3 page-title mb-1">Documentos</h1>
    <p class="text-muted small mb-0">Constancias, kárdex, cartas y normativa escolar.</p>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card app-card card-body">
            <h2 class="h6 fw-semibold mb-3">Subir documento</h2>
            <form method="post" action="documentos.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="accion" value="subir">
                <div class="mb-3">
                    <label for="docTitulo" class="form-label small fw-semibold">Título</label>
                    <input type="text" id="docTitulo" name="titulo" class="form-control form-control-sm" data-autofill-title="1" placeholder="Ej. Constancia de estudios" required maxlength="140">
                </div>
                <div class="mb-3">
                    <label for="docAlumno" class="form-label small fw-semibold">Estudiante</label>
                    <select id="docAlumno" name="alumno_id" class="form-select form-select-sm">
                        <option value="">General</option>
                        <?php foreach ($alumnos as $al): ?>
                            <option value="<?= (int)$al['id'] ?>"><?= e($al['matricula'] . ' · ' . $al['apellidos'] . ', ' . $al['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="docArchivo" class="form-label small fw-semibold">Archivo</label>
                    <input type="file" id="docArchivo" name="archivo" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.txt" data-max-bytes="2097152" required>
                    <div class="form-text">PDF, JPG, PNG o TXT · Máximo 2 MB.</div>
                    <div id="fileUploadFeedback" class="form-text"></div>
                </div>
                <button type="submit" class="btn btn-brand btn-sm w-100">Subir</button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card app-card">
            <div class="card-header d-flex flex-column gap-2">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex flex-wrap gap-1">
                        <a href="<?= e($buildDocUrl('todos', $formato, $qFiltro)) ?>" class="btn btn-sm <?= $filtro === 'todos' ? 'btn-brand' : 'btn-soft' ?>">Todos</a>
                        <a href="<?= e($buildDocUrl('generales', $formato, $qFiltro)) ?>" class="btn btn-sm <?= $filtro === 'generales' ? 'btn-brand' : 'btn-soft' ?>">Generales</a>
                        <a href="<?= e($buildDocUrl('expediente', $formato, $qFiltro)) ?>" class="btn btn-sm <?= $filtro === 'expediente' ? 'btn-brand' : 'btn-soft' ?>">Por alumno</a>
                    </div>
                    <span class="badge badge-soft-neutral"><?= count($docs) ?></span>
                </div>
                <form method="get" action="documentos.php" class="row g-2 align-items-center">
                    <?php if ($filtro !== 'todos'): ?><input type="hidden" name="filtro" value="<?= e($filtro) ?>"><?php endif; ?>
                    <div class="col-12 col-sm-7">
                        <input type="search" name="q" class="form-control form-control-sm" value="<?= e($qFiltro) ?>" placeholder="Buscar por título, archivo, alumno o autor..." maxlength="80">
                    </div>
                    <div class="col-7 col-sm-3">
                        <select name="formato" class="form-select form-select-sm" data-auto-submit="1" aria-label="Filtrar por formato">
                            <option value="todos" <?= $formato === 'todos' ? 'selected' : '' ?>>Todo formato</option>
                            <option value="pdf" <?= $formato === 'pdf' ? 'selected' : '' ?>>Solo PDF</option>
                            <option value="imagen" <?= $formato === 'imagen' ? 'selected' : '' ?>>Imágenes</option>
                            <option value="txt" <?= $formato === 'txt' ? 'selected' : '' ?>>Texto (TXT)</option>
                        </select>
                    </div>
                    <div class="col-5 col-sm-2 d-flex gap-1">
                        <button type="submit" class="btn btn-soft btn-sm w-100">Ir</button>
                    </div>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Documento</th>
                            <th>Expediente</th>
                            <th>Tipo</th>
                            <th>Tamaño</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$docs): ?>
                        <tr><td colspan="5" class="text-center text-muted small py-5">Sin documentos para los filtros seleccionados.</td></tr>
                    <?php else: ?>
                        <?php foreach ($docs as $d):
                            $puedeBorrar = $esAdmin || ((int)$d['usuario_id'] === (int)$user['id']);
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold small text-dark"><?= e($d['titulo']) ?></div>
                                <div class="text-muted doc-submeta"><?= e($d['nombre_original']) ?> · <?= e($d['autor']) ?> · <?= e(formatear_fecha($d['creado_en'])) ?></div>
                            </td>
                            <td>
                                <?php if ($d['matricula']): ?>
                                    <a href="alumno.php?id=<?= (int)$d['alumno_id'] ?>" class="badge badge-soft-primary text-decoration-none">
                                        <?= e($d['matricula'] . ' · ' . $d['al_nombre']) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="badge badge-soft-neutral">General</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-soft-neutral"><?= e($typeMap[$d['mime_type']] ?? 'ARCH') ?></span></td>
                            <td class="small text-muted"><?= e(formatear_tamano((int)$d['tamano_bytes'])) ?></td>
                            <td class="text-end col-actions">
                                <a href="descargar.php?id=<?= (int)$d['id'] ?>&amp;modo=ver" target="_blank" rel="noopener noreferrer" class="btn btn-soft btn-sm">Ver</a>
                                <a href="descargar.php?id=<?= (int)$d['id'] ?>" class="btn btn-brand btn-sm">Descargar</a>
                                <?php if ($puedeBorrar): ?>
                                    <button type="button" class="btn btn-outline-danger btn-sm"
                                        data-bs-toggle="modal" data-bs-target="#deleteDocModal"
                                        data-delete-id="<?= (int)$d['id'] ?>"
                                        data-delete-label="<?= e($d['titulo']) ?>">Eliminar</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="deleteDocModal" tabindex="-1" aria-hidden="true" data-reusable-delete-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title h6 fw-bold">Eliminar documento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small">¿Deseas eliminar <strong data-modal-delete-label></strong> de forma permanente?</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <form method="post" action="documentos.php" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id" value="" data-modal-delete-id>
                    <button type="submit" class="btn btn-danger btn-sm">Eliminar</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/views/footer.php'; ?>
