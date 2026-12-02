<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/academico.php';
$user = require_login();
$pdo = get_pdo();
$esAdmin = ($user['rol'] === 'admin');

$formMat = ['id' => 0, 'clave' => '', 'nombre' => '', 'creditos' => 5, 'semestre' => 7];
$errors = [];

$editId = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
if ($esAdmin && $editId && $editId > 0) {
    $st = $pdo->prepare('SELECT * FROM materias WHERE id = ? LIMIT 1');
    $st->execute([$editId]);
    $row = $st->fetch();
    if ($row) {
        $formMat = [
            'id'       => (int)$row['id'],
            'clave'    => (string)$row['clave'],
            'nombre'   => (string)$row['nombre'],
            'creditos' => (int)$row['creditos'],
            'semestre' => (int)$row['semestre'],
        ];
    } else {
        set_flash('warning', 'La asignatura solicitada no existe.');
        header('Location: materias.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role('admin');
    verify_csrf();
    $accion = (string)($_POST['accion'] ?? 'guardar');

    if ($accion === 'eliminar') {
        $delId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($delId && $delId > 0) {
            $cnt = $pdo->prepare('SELECT COUNT(*) FROM inscripciones WHERE materia_id = ?');
            $cnt->execute([$delId]);
            if ((int)$cnt->fetchColumn() > 0) {
                set_flash('warning', 'No se puede eliminar la materia porque tiene estudiantes inscritos.');
            } else {
                $del = $pdo->prepare('DELETE FROM materias WHERE id = ?');
                $del->execute([$delId]);
                if ($del->rowCount() > 0) {
                    set_flash('success', 'Materia eliminada del catálogo.');
                } else {
                    set_flash('warning', 'La materia indicada ya no existe.');
                }
            }
        }
        header('Location: materias.php');
        exit;
    }

    $matId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
    $clave = mb_strtoupper(trim((string)($_POST['clave'] ?? '')), 'UTF-8');
    $nombre = preg_replace('/\s+/u', ' ', trim((string)($_POST['nombre'] ?? ''))) ?? '';
    $creditos = filter_input(INPUT_POST, 'creditos', FILTER_VALIDATE_INT);
    $semestre = filter_input(INPUT_POST, 'semestre', FILTER_VALIDATE_INT);

    $formMat = [
        'id'       => $matId,
        'clave'    => $clave,
        'nombre'   => $nombre,
        'creditos' => $creditos !== false && $creditos !== null ? $creditos : 0,
        'semestre' => $semestre !== false && $semestre !== null ? $semestre : 0,
    ];

    if (!preg_match('/^[A-Z0-9-]{3,20}$/', $clave)) {
        $errors[] = 'La clave debe tener entre 3 y 20 caracteres alfanuméricos o guion (ej. WEB-801).';
    }
    if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 120) {
        $errors[] = 'El nombre es obligatorio (máximo 120 caracteres).';
    }
    if ($creditos === false || $creditos === null || $creditos < 1 || $creditos > 20) {
        $errors[] = 'Los créditos deben ser un número entero entre 1 y 20.';
    }
    if ($semestre === false || $semestre === null || $semestre < 1 || $semestre > 12) {
        $errors[] = 'El semestre debe ser un número entero entre 1 y 12.';
    }

    if (!$errors) {
        try {
            if ($matId > 0) {
                $upd = $pdo->prepare('UPDATE materias SET clave = ?, nombre = ?, creditos = ?, semestre = ? WHERE id = ?');
                $upd->execute([$clave, $nombre, $creditos, $semestre, $matId]);
                set_flash('success', 'Materia actualizada correctamente.');
            } else {
                $ins = $pdo->prepare('INSERT INTO materias (clave, nombre, creditos, semestre) VALUES (?, ?, ?, ?)');
                $ins->execute([$clave, $nombre, $creditos, $semestre]);
                set_flash('success', 'Materia registrada correctamente.');
            }
            header('Location: materias.php');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Ya existe una materia registrada con esa clave.';
        }
    }
}

$materias = $pdo->query('
    SELECT
        m.id, m.clave, m.nombre, m.creditos, m.semestre,
        COUNT(i.id) AS total_inscritos,
        SUM(CASE WHEN i.calificacion IS NOT NULL AND i.calificacion < 7.00 THEN 1 ELSE 0 END) AS total_reprobadas,
        ROUND(AVG(i.calificacion), 2) AS prom
    FROM materias m
    LEFT JOIN inscripciones i ON i.materia_id = m.id
    GROUP BY m.id, m.clave, m.nombre, m.creditos, m.semestre
    ORDER BY m.semestre ASC, m.clave ASC
')->fetchAll();

$pageTitle = 'Materias · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
    <div>
        <h1 class="h3 page-title mb-1">Materias</h1>
        <p class="text-muted small mb-0">Catálogo de asignaturas, créditos y matrícula acumulada.</p>
    </div>
</div>

<div class="row g-4">
    <?php if ($esAdmin): ?>
    <div class="col-lg-4">
        <div class="card app-card card-body">
            <h2 class="h6 fw-semibold mb-3"><?= $formMat['id'] > 0 ? 'Editar materia' : 'Nueva materia' ?></h2>
            <?php if ($errors): ?>
                <div class="alert alert-danger small py-2">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <form method="post" action="materias.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="accion" value="guardar">
                <input type="hidden" name="id" value="<?= (int)$formMat['id'] ?>">
                <div class="mb-3">
                    <label for="matClave" class="form-label small fw-semibold">Clave</label>
                    <input type="text" id="matClave" name="clave" class="form-control form-control-sm" value="<?= e($formMat['clave']) ?>" placeholder="Ej. WEB-801" required maxlength="20">
                </div>
                <div class="mb-3">
                    <label for="matNombre" class="form-label small fw-semibold">Nombre de la asignatura</label>
                    <input type="text" id="matNombre" name="nombre" class="form-control form-control-sm" value="<?= e($formMat['nombre']) ?>" placeholder="Ej. Desarrollo de Servicios Web" required maxlength="120">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label for="matCred" class="form-label small fw-semibold">Créditos</label>
                        <input type="number" id="matCred" name="creditos" class="form-control form-control-sm" min="1" max="20" value="<?= (int)$formMat['creditos'] ?>" required>
                    </div>
                    <div class="col-6">
                        <label for="matSem" class="form-label small fw-semibold">Semestre</label>
                        <input type="number" id="matSem" name="semestre" class="form-control form-control-sm" min="1" max="12" value="<?= (int)$formMat['semestre'] ?>" required>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-brand btn-sm"><?= $formMat['id'] > 0 ? 'Guardar cambios' : 'Registrar' ?></button>
                    <?php if ($formMat['id'] > 0): ?>
                        <a href="materias.php" class="btn btn-soft btn-sm">Cancelar</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="<?= $esAdmin ? 'col-lg-8' : 'col-12' ?>">
        <div class="card app-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Plan de estudios</span>
                <span class="badge badge-soft-neutral"><?= count($materias) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Clave</th>
                            <th>Asignatura</th>
                            <th class="text-center">Sem.</th>
                            <th class="text-center">Créd.</th>
                            <th class="text-center">Inscritos</th>
                            <th class="text-end">Prom.</th>
                            <?php if ($esAdmin): ?><th class="text-end">Acciones</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$materias): ?>
                        <tr><td colspan="<?= $esAdmin ? 7 : 6 ?>" class="text-center text-muted small py-5">Sin materias registradas.</td></tr>
                    <?php else: ?>
                        <?php foreach ($materias as $m):
                            $insc = (int)$m['total_inscritos'];
                        ?>
                        <tr>
                            <td class="font-monospace small fw-semibold"><?= e($m['clave']) ?></td>
                            <td class="small">
                                <?= e($m['nombre']) ?>
                                <?php if ((int)$m['total_reprobadas'] > 0): ?>
                                    <span class="badge badge-soft-danger ms-1"><?= (int)$m['total_reprobadas'] ?> repr.</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center small"><?= (int)$m['semestre'] ?>.°</td>
                            <td class="text-center small"><?= (int)$m['creditos'] ?></td>
                            <td class="text-center small"><?= $insc ?></td>
                            <td class="text-end small fw-semibold"><?= $m['prom'] !== null ? number_format((float)$m['prom'], 2) : '—' ?></td>
                            <?php if ($esAdmin): ?>
                            <td class="text-end col-actions">
                                <a href="materias.php?editar=<?= (int)$m['id'] ?>" class="btn btn-soft btn-sm">Editar</a>
                                <?php if ($insc > 0): ?>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" disabled title="Tiene estudiantes inscritos">Con inscritos</button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-outline-danger btn-sm"
                                        data-bs-toggle="modal" data-bs-target="#deleteMateriaModal"
                                        data-delete-id="<?= (int)$m['id'] ?>"
                                        data-delete-label="<?= e($m['clave'] . ' · ' . $m['nombre']) ?>">Eliminar</button>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($esAdmin): ?>
<div class="modal fade" id="deleteMateriaModal" tabindex="-1" aria-hidden="true" data-reusable-delete-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title h6 fw-bold">Eliminar materia</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body small">¿Deseas eliminar <strong data-modal-delete-label></strong> del catálogo?</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <form method="post" action="materias.php" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id" value="" data-modal-delete-id>
                    <button type="submit" class="btn btn-danger btn-sm">Eliminar</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/views/footer.php'; ?>
