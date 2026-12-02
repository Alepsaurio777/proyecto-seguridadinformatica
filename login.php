<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
start_secure_session();

if (current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $now = time();
    $lockUntil = (int)($_SESSION['login_lock_until'] ?? 0);

    if ($lockUntil > $now) {
        $waitMin = (int)ceil(($lockUntil - $now) / 60);
        $error = "Demasiados intentos fallidos. Espera {$waitMin} minuto(s) antes de volver a intentar.";
    } else {
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')), 'UTF-8');
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            $error = 'Ingresa tu correo y contraseña.';
        } else {
            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT id, nombre, email, password_hash, rol FROM usuarios WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                unset($_SESSION['login_attempts'], $_SESSION['login_lock_until'], $_SESSION['csrf_token']);
                $_SESSION['user'] = [
                    'id' => (int)$user['id'],
                    'nombre' => $user['nombre'],
                    'email' => $user['email'],
                    'rol' => $user['rol'],
                ];
                header('Location: index.php');
                exit;
            }

            $_SESSION['login_attempts'] = (int)($_SESSION['login_attempts'] ?? 0) + 1;
            if ($_SESSION['login_attempts'] >= 5) {
                $_SESSION['login_lock_until'] = $now + 300;
                $_SESSION['login_attempts'] = 0;
                $error = 'Demasiados intentos fallidos. Acceso bloqueado temporalmente por 5 minutos.';
            } else {
                $error = 'Correo o contraseña incorrectos.';
            }
        }
    }
}

$pageTitle = 'Iniciar sesión · Portal Escolar';
require __DIR__ . '/views/header.php';
?>
<div class="row justify-content-center my-2 my-md-4">
    <div class="col-12 col-sm-10 col-md-7 col-lg-5">
        <div class="card auth-card shadow-sm p-4 p-sm-5">
            <div class="mb-4">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="app-brand-mark">PE</span>
                    <span class="small fw-semibold text-muted">Servicios Escolares</span>
                </div>
                <h1 class="h4 page-title mb-1">Iniciar sesión</h1>
                <p class="text-muted small mb-0">Accede al panel de control académico.</p>
            </div>

            <?php if (($_GET['salir'] ?? '') === '1' && !$error): ?>
                <div class="alert alert-info small py-2" role="status">Has cerrado sesión correctamente.</div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger py-2 px-3 small" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="login.php" data-login-form>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="mb-3">
                    <label for="email" class="form-label small fw-semibold">Correo</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        placeholder="admin@itvo-demo.edu.mx"
                        autocomplete="username"
                        required
                        autofocus
                        value="<?= e($_POST['email'] ?? '') ?>"
                    >
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label small fw-semibold">Contraseña</label>
                    <div class="input-group">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="••••••••••••"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            class="btn btn-soft btn-sm px-3"
                            data-toggle-password="#password"
                            aria-pressed="false"
                        >Mostrar</button>
                    </div>
                </div>

                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-brand py-2">Ingresar</button>
                </div>

                <div class="quick-access-box mt-4 pt-3">
                    <div class="small text-muted mb-2">Acceso rápido</div>
                    <div class="d-grid gap-2 d-sm-flex">
                        <button
                            type="button"
                            class="btn btn-soft btn-sm flex-fill py-2"
                            data-role-fill="admin"
                            data-role-label="Coordinación"
                            data-role-email="admin@itvo-demo.edu.mx"
                            data-role-password="AdminItvo2026!"
                            data-target-email="#email"
                            data-target-password="#password"
                        >Coordinación</button>
                        <button
                            type="button"
                            class="btn btn-soft btn-sm flex-fill py-2"
                            data-role-fill="docente"
                            data-role-label="Docente"
                            data-role-email="docente@itvo-demo.edu.mx"
                            data-role-password="DocenteItvo2026!"
                            data-target-email="#email"
                            data-target-password="#password"
                        >Docente</button>
                    </div>
                    <div class="quick-feedback small mt-2" data-quick-feedback role="status" aria-live="polite"></div>
                </div>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/views/footer.php'; ?>
