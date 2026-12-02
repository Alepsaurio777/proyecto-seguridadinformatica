<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/academico.php';
$user = require_role('admin');
$pdo = get_pdo();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$alumno = [
    'matricula' => trim((string)($_GET['matricula'] ?? '')),
    'nombre' => '',
    'apellidos' => '',
    'email' => trim((string)($_GET['email'] ?? '')),
    'grupo' => '7A',
    'semestre' => 7,
    'carrera' => 'Ingeniería Informática',
    'estado' => 'activo',
    'promedio' => '8.50',
];
$tieneNotas = false;

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM alumnos WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) {
        http_response_code(404);
        exit('Expediente no encontrado.');
    }
    $alumno = $found;
    $chkNotas = $pdo->prepare('SELECT COUNT(*) FROM inscripciones WHERE alumno_id = ? AND calificacion IS NOT NULL');
    $chkNotas->execute([$id]);
    $tieneNotas = ((int)$chkNotas->fetchColumn()) > 0;
}

$gruposSugeridos = array_values(array_unique(array_merge(['5A', '7A', '7B'], obtener_grupos_disponibles($pdo))));
sort($gruposSugeridos);
$carrerasSugeridas = array_values(array_unique(array_merge(['Ingeniería Informática', 'Ingeniería en Sistemas Computacionales'], obtener_carreras_disponibles($pdo))));
sort($carrerasSugeridas);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $alumno['matricula'] = trim((string)($_POST['matricula'] ?? ''));
    $alumno['nombre'] = trim((string)($_POST['nombre'] ?? ''));
    $alumno['apellidos'] = trim((string)($_POST['apellidos'] ?? ''));
    $alumno['email'] = trim((string)($_POST['email'] ?? ''));
    $alumno['grupo'] = normalizar_grupo((string)($_POST['grupo'] ?? ''));
    $alumno['semestre'] = (int)($_POST['semestre'] ?? 7);
    $alumno['carrera'] = normalizar_carrera((string)($_POST['carrera'] ?? ''));
    $alumno['estado'] = (string)($_POST['estado'] ?? 'activo');
    if (!$tieneNotas) {
        $alumno['promedio'] = (float)($_POST['promedio'] ?? 0);
    }

    if ($alumno['matricula'] === '' || $alumno['nombre'] === '' || $alumno['apellidos'] === '') {
        $errors[] = 'Matrícula, nombre y apellidos son obligatorios.';
    }
    if (!filter_var($alumno['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Ingresa un correo electrónico válido.';
    }
    if (!validar_grupo($alumno['grupo'])) {
        $errors[] = 'El grupo debe tener entre 2 y 10 caracteres alfanuméricos (ej. 5A, 7B, 8A).';
    }
    if (!validar_carrera($alumno['carrera'])) {
        $errors[] = 'La carrera debe tener entre 3 y 100 caracteres válidos.';
    }
    if (!in_array($alumno['estado'], ['activo', 'baja_temporal', 'egresado'], true)) {
        $errors[] = 'Estatus inválido.';
    }
    if ($alumno['semestre'] < 1 || $alumno['semestre'] > 12) {
        $errors[] = 'El semestre debe estar entre 1 y 12.';
    }
    if (!$tieneNotas && ($alumno['promedio'] < 0 || $alumno['promedio'] > 10)) {
        $errors[] = 'El promedio debe estar entre 0 y 10.';
    }

    if (!$errors) {
        try {
            if ($id) {
                $stmt = $pdo->prepare('UPDATE alumnos SET matricula=?, nombre=?, apellidos=?, email=?, grupo=?, semestre=?, carrera=?, estado=?, promedio=? WHERE id=?');
                $stmt->execute([$alumno['matricula'], $alumno['nombre'], $alumno['apellidos'], $alumno['email'], $alumno['grupo'], $alumno['semestre'], $alumno['carrera'], $alumno['estado'], $alumno['promedio'], $id]);
                set_flash('success', 'Expediente actualizado.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO alumnos (matricula, nombre, apellidos, email, grupo, semestre, carrera, estado, promedio, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$alumno['matricula'], $alumno['nombre'], $alumno['apellidos'], $alumno['email'], $alumno['grupo'], $alumno['semestre'], $alumno['carrera'], $alumno['estado'], $alumno['promedio'], $user['id']]);
                set_flash('success', 'Estudiante registrado.');
            }
            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'No se pudo guardar: verifica que la matrícula y el correo no estén duplicados.';
        }
    }
}

$pageTitle = ($id ? 'Editar' : 'Nuevo') . ' alumno · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h1 class="h3 page-title mb-0"><?= $id ? 'Editar expediente' : 'Registrar estudiante' ?></h1>
    <a href="index.php" class="btn btn-soft btn-sm">Volver</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger small">
        <ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-8">
        <form method="post" class="card app-card card-body">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Matrícula</label>
                    <input type="text" name="matricula" class="form-control" placeholder="20260021" required maxlength="20" value="<?= e($alumno['matricula']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Nombre(s)</label>
                    <input type="text" name="nombre" class="form-control" data-preview-source="titulo" placeholder="Mariana" required maxlength="80" value="<?= e($alumno['nombre']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Apellidos</label>
                    <input type="text" name="apellidos" class="form-control" data-preview-source="contenido" placeholder="López Velasco" required maxlength="100" value="<?= e($alumno['apellidos']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Correo</label>
                    <input type="email" name="email" class="form-control" placeholder="nombre.apellido@correo.edu.mx" required maxlength="120" value="<?= e($alumno['email']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Carrera</label>
                    <input type="text" name="carrera" list="listaCarreras" class="form-control" required maxlength="100" value="<?= e($alumno['carrera']) ?>" placeholder="Ingeniería Informática">
                    <datalist id="listaCarreras">
                        <?php foreach ($carrerasSugeridas as $c): ?><option value="<?= e($c) ?>"></option><?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Grupo</label>
                    <input type="text" name="grupo" list="listaGrupos" class="form-control" required maxlength="10" value="<?= e($alumno['grupo']) ?>" placeholder="7A">
                    <datalist id="listaGrupos">
                        <?php foreach ($gruposSugeridos as $g): ?><option value="<?= e($g) ?>"></option><?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Semestre</label>
                    <input type="number" name="semestre" class="form-control" min="1" max="12" value="<?= (int)$alumno['semestre'] ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Promedio</label>
                    <input type="number" step="0.01" name="promedio" class="form-control" min="0" max="10" value="<?= e($alumno['promedio']) ?>" <?= $tieneNotas ? 'readonly' : '' ?>>
                    <?php if ($tieneNotas): ?><div class="form-text" style="font-size:11px;">Calculado desde calificaciones.</div><?php endif; ?>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Estatus</label>
                    <select name="estado" class="form-select">
                        <option value="activo" <?= $alumno['estado'] === 'activo' ? 'selected' : '' ?>>Activo</option>
                        <option value="baja_temporal" <?= $alumno['estado'] === 'baja_temporal' ? 'selected' : '' ?>>Baja temporal</option>
                        <option value="egresado" <?= $alumno['estado'] === 'egresado' ? 'selected' : '' ?>>Egresado</option>
                    </select>
                </div>
            </div>
            <div class="mt-4 form-actions d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-brand"><?= $id ? 'Guardar cambios' : 'Registrar' ?></button>
                <a href="index.php" class="btn btn-soft">Cancelar</a>
            </div>
        </form>
    </div>
    <div class="col-lg-4">
        <div class="card app-card card-body">
            <h2 class="h6 fw-semibold mb-3">Resumen</h2>
            <div class="preview-box">
                <div class="small text-muted mb-1"><?= e($alumno['carrera'] ?: 'Control Escolar') ?></div>
                <div class="fw-bold text-dark" data-preview-target="titulo" data-placeholder="Nombre del estudiante">Nombre del estudiante</div>
                <div class="small text-secondary" data-preview-target="contenido" data-placeholder="Apellidos del estudiante">Apellidos del estudiante</div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/views/footer.php'; ?>
