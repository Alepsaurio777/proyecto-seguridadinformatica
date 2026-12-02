<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit('Identificador inválido.');
}

$pdo = get_pdo();
$stmt = $pdo->prepare('SELECT nombre_original, nombre_fisico, mime_type FROM documentos WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    exit('Documento no encontrado.');
}

$fname = basename((string)$doc['nombre_fisico']);
$baseUploads = realpath(__DIR__ . '/storage/uploads');
if ($baseUploads === false || !preg_match('/^[a-zA-Z0-9_-]+\.dat$/', $fname)) {
    http_response_code(404);
    exit('Documento no disponible.');
}

$realBase = rtrim($baseUploads, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
$filePath = realpath($realBase . $fname);
if ($filePath === false || !str_starts_with($filePath, $realBase) || is_link($filePath) || !is_file($filePath)) {
    http_response_code(404);
    exit('Documento no disponible.');
}

$allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'text/plain'];
$mime = in_array((string)$doc['mime_type'], $allowedMimes, true)
    ? (string)$doc['mime_type']
    : 'application/octet-stream';

$modo = (string)($_GET['modo'] ?? 'descargar');
$inlineAllowed = ($modo === 'ver' && in_array($mime, $allowedMimes, true));
$disposition = $inlineAllowed ? 'inline' : 'attachment';

$orig = basename((string)$doc['nombre_original']);
$safeDownloadName = ltrim((string)preg_replace('/[^a-zA-Z0-9._-]/', '_', $orig), '.');
if ($safeDownloadName === '') {
    $safeDownloadName = 'documento_' . $id;
}

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
if (!$inlineAllowed || $mime !== 'application/pdf') {
    header("Content-Security-Policy: default-src 'none'; sandbox");
}
header('Content-Length: ' . (string)filesize($filePath));
header('Content-Disposition: ' . $disposition . '; filename="' . $safeDownloadName . ""; filename*=UTF-8''" . rawurlencode($orig));

session_write_close();
while (ob_get_level() > 0) {
    ob_end_clean();
}
readfile($filePath);
exit;
