<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/academico.php';
$user = require_login();
$pdo = get_pdo();
$esAdmin = ($user['rol'] === 'admin');

if (!isset($_SESSION['verificar_historial']) || !is_array($_SESSION['verificar_historial'])) {
    $_SESSION['verificar_historial'] = [];
}

$campo = 'matricula';
$valor = '';
$emailExtra = '';
$resultados = [];
$avisoFormato = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $accion = (string)($_POST['accion'] ?? 'verificar');

    if ($accion === 'limpiar_historial') {
        $_SESSION['verificar_historial'] = [];
        set_flash('info', 'Historial de verificaciones limpiado.');
        header('Location: verificar.php');
        exit;
    }

    $campo = (string)($_POST['campo'] ?? 'matricula');
    if (!in_array($campo, ['matricula', 'email', 'ambos'], true)) {
        $campo = 'matricula';
    }
    $valor = trim((string)($_POST['valor'] ?? ''));
    $emailExtra = trim((string)($_POST['email_extra'] ?? ''));

    $consultas = [];
    if ($campo === 'matricula') {
        $mat = mb_strtoupper($valor, 'UTF-8');
        $valor = $mat;
        if (!preg_match('/^[A-Z0-9-]{4,20}$/', $mat)) {
            $avisoFormato = 'Ingresa una matrícula válida (4 a 20 caracteres alfanuméricos, por ejemplo 20260001).';
        } else {
            $consultas[] = ['tipo' => 'matricula', 'etiqueta' => 'Matrícula', 'col' => 'matricula', 'val' => $mat];
        }
    } elseif ($campo === 'email') {
        $em = mb_strtolower($valor, 'UTF-8');
        $valor = $em;
        if (mb_strlen($em, 'UTF-8') > 120 || !filter_var($em, FILTER_VALIDATE_EMAIL)) {
            $avisoFormato = 'Ingresa un correo electrónico con formato válido (por ejemplo nombre@dominio.mx).';
        } else {
            $consultas[] = ['tipo' => 'email', 'etiqueta' => 'Correo', 'col' => 'email', 'val' => $em];
        }
    } else {
        $mat = mb_strtoupper($valor, 'UTF-8');
        $em = mb_strtolower($emailExtra, 'UTF-8');
        $valor = $mat;
        $emailExtra = $em;
        if (!preg_match('/^[A-Z0-9-]{4,20}$/', $mat)) {
            $avisoFormato = 'La matrícula debe tener entre 4 y 20 caracteres alfanuméricos.';
        } elseif (mb_strlen($em, 'UTF-8') > 120 || !filter_var($em, FILTER_VALIDATE_EMAIL)) {
            $avisoFormato = 'Ingresa un correo electrónico válido para completar la verificación de pre-alta.';
        } else {
            $consultas[] = ['tipo' => 'matricula', 'etiqueta' => 'Matrícula', 'col' => 'matricula', 'val' => $mat];
            $consultas[] = ['tipo' => 'email', 'etiqueta' => 'Correo', 'col' => 'email', 'val' => $em];
        }
    }

    if ($avisoFormato === null && $consultas) {
        try {
            foreach ($consultas as $c) {
                $sql = $c['col'] === 'email'
                    ? 'SELECT 1 FROM alumnos WHERE email = ? LIMIT 1'
                    : 'SELECT 1 FROM alumnos WHERE matricula = ? LIMIT 1';
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$c['val']]);
                $existe = (bool)$stmt->fetchColumn();
                $estadoBool = $existe ? 'REGISTRADO' : 'DISPONIBLE';
                $resultados[] = [
                    'tipo'     => $c['tipo'],
                    'etiqueta' => $c['etiqueta'],
                    'valor'    => $c['val'],
                    'existe'   => $existe,
                    'estado'   => $estadoBool,
                ];
                array_unshift($_SESSION['verificar_historial'], [
                    'tipo'   => $c['tipo'],
                    'valor'  => $c['val'],
                    'estado' => $estadoBool,
                    'hora'   => date('H:i'),
                ]);
            }
            $_SESSION['verificar_historial'] = array_slice($_SESSION['verificar_historial'], 0, 6);
        } catch (Throwable $e) {
            error_log('verificar.php error: ' . $e->getMessage());
            $avisoFormato = 'No fue posible completar la verificación en este momento.';
            $resultados = [];
        }
    }
}

$siguienteMatricula = null;
if ($esAdmin) {
    try {
        $maxNum = $pdo->query("SELECT MAX(CAST(matricula AS UNSIGNED)) FROM alumnos WHERE matricula REGEXP '^[0-9]+$'")->fetchColumn();
        $siguienteMatricula = $maxNum ? (string)((int)$maxNum + 1) : (date('Y') . '0001');
    } catch (Throwable $e) {
        $siguienteMatricula = null;
    }
}

$todosDisponibles = !empty($resultados) && count(array_filter($resultados, static fn($r) => $r['existe'])) === 0;
$prefillParams = [];
foreach ($resultados as $r) {
    if (!$r['existe']) {
        $prefillParams[$r['tipo']] = $r['valor'];
    }
}
$historial = $_SESSION['verificar_historial'];

$pageTitle = 'Verificador · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="page-header">
    <h1 class="h3 page-title mb-1">Verificador de disponibilidad</h1>
    <p class="text-muted small mb-0">Confirma si una matrícula o correo ya existen en el padrón antes de registrar un nuevo expediente.</p>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card app-card card-body">
            <h2 class="h6 fw-semibold mb-3">Consultar padrón</h2>
            <form method="post" action="verificar.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="accion" value="verificar">
                <div class="mb-3">
                    <label for="verCampo" class="form-label small fw-semibold">Tipo de verificación</label>
                    <select id="verCampo" name="campo" class="form-select form-select-sm">
                        <option value="matricula" <?= $campo === 'matricula' ? 'selected' : '' ?>>Matrícula</option>
                        <option value="email" <?= $campo === 'email' ? 'selected' : '' ?>>Correo institucional</option>
                        <option value="ambos" <?= $campo === 'ambos' ? 'selected' : '' ?>>Pre-alta (Matrícula + Correo)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label id="verValorLabel" for="verValor" class="form-label small fw-semibold"><?= $campo === 'email' ? 'Correo institucional' : 'Matrícula' ?></label>
                    <input type="text" id="verValor" name="valor" class="form-control form-control-sm" value="<?= e($valor) ?>" placeholder="<?= $campo === 'email' ? 'camila.mendoza@demo-itvo.mx' : '20260001' ?>" required maxlength="120">
                </div>
                <div id="verEmailWrap" class="mb-3 <?= $campo === 'ambos' ? '' : 'd-none' ?>">
                    <label for="verEmail" class="form-label small fw-semibold">Correo institucional</label>
                    <input type="email" id="verEmail" name="email_extra" class="form-control form-control-sm" value="<?= e($emailExtra) ?>" placeholder="nuevo.alumno@demo-itvo.mx" maxlength="120">
                </div>
                <button type="submit" class="btn btn-brand btn-sm">Verificar disponibilidad</button>
            </form>

            <?php if ($avisoFormato !== null): ?>
                <div class="alert alert-warning small mt-3 mb-0"><?= e($avisoFormato) ?></div>
            <?php elseif ($resultados): ?>
                <div class="mt-3 pt-3 border-top d-flex flex-column gap-2">
                    <?php foreach ($resultados as $r): ?>
                        <div class="alert <?= $r['existe'] ? 'alert-warning' : 'alert-success' ?> d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-0">
                            <span class="small"><strong><?= e($r['etiqueta']) ?>:</strong> <span class="font-monospace"><?= e($r['valor']) ?></span></span>
                            <span class="badge <?= $r['existe'] ? 'badge-soft-warning' : 'badge-soft-success' ?>"><?= e($r['estado']) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($esAdmin && $todosDisponibles && $prefillParams): ?>
                        <div class="mt-1">
                            <a href="alumno_form.php?<?= e(http_build_query($prefillParams)) ?>" class="btn btn-brand btn-sm">Registrar expediente con estos datos →</a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6 d-flex flex-column gap-4">
        <?php if ($esAdmin && $siguienteMatricula !== null): ?>
        <div class="card app-card card-body">
            <div class="small text-uppercase fw-semibold text-muted mb-1">Sugerencia para nueva alta</div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <div class="h5 font-monospace fw-bold mb-0"><?= e($siguienteMatricula) ?></div>
                    <div class="small text-muted">Siguiente matrícula consecutiva libre</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-soft btn-sm" data-fill-matricula="<?= e($siguienteMatricula) ?>">Usar en verificador</button>
                    <a href="alumno_form.php?matricula=<?= e(rawurlencode($siguienteMatricula)) ?>" class="btn btn-brand btn-sm">Registrar →</a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="card app-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Consultas recientes</span>
                <?php if ($historial): ?>
                <form method="post" action="verificar.php" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="limpiar_historial">
                    <button type="submit" class="btn btn-soft btn-sm">Limpiar</button>
                </form>
                <?php endif; ?>
            </div>
            <div class="list-group list-group-flush">
                <?php if (!$historial): ?>
                    <div class="list-group-item small text-muted py-3">Aún no has verificado matrículas o correos en esta sesión.</div>
                <?php else: ?>
                    <?php foreach ($historial as $h): ?>
                    <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
                        <div class="small">
                            <span class="text-muted"><?= e($h['hora']) ?> · <?= $h['tipo'] === 'email' ? 'Correo' : 'Matrícula' ?>:</span>
                            <span class="font-monospace fw-semibold"><?= e($h['valor']) ?></span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge <?= $h['estado'] === 'REGISTRADO' ? 'badge-soft-warning' : 'badge-soft-success' ?>"><?= e($h['estado']) ?></span>
                            <?php if ($esAdmin && $h['estado'] === 'DISPONIBLE'): ?>
                                <a href="alumno_form.php?<?= e($h['tipo']) ?>=<?= e(rawurlencode($h['valor'])) ?>" class="small text-decoration-none">Registrar</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/views/footer.php'; ?>
