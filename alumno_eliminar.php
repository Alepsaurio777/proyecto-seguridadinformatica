<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método no permitido.');
}

verify_csrf();
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    set_flash('danger', 'Identificador inválido.');
    header('Location: index.php');
    exit;
}

try {
    $pdo = get_pdo();
    $stmt = $pdo->prepare('DELETE FROM alumnos WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() > 0) {
        set_flash('success', 'Expediente eliminado correctamente.');
    } else {
        set_flash('warning', 'El expediente indicado no existe o ya fue eliminado.');
    }
} catch (PDOException $e) {
    set_flash('danger', 'No se pudo eliminar el expediente. Intenta nuevamente.');
}

header('Location: index.php');
exit;
