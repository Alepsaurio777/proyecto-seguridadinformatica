<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    $xfp = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    if ($xfp !== '' && str_contains($xfp, 'https')) {
        return true;
    }
    $cfv = strtolower((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''));
    return $cfv !== '' && str_contains($cfv, 'https');
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; connect-src 'self' https://cdn.jsdelivr.net; style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline'; script-src 'self' https://cdn.jsdelivr.net; img-src 'self' https: data:; font-src 'self' https://cdn.jsdelivr.net; base-uri 'self'; object-src 'none'; form-action 'self'; frame-ancestors 'self';");
    if (is_https_request()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function start_secure_session(): void
{
    send_security_headers();
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    start_secure_session();
    $sent = $_POST['csrf_token'] ?? '';
    $valid = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || !is_string($valid) || $valid === '' || !hash_equals($valid, $sent)) {
        http_response_code(403);
        exit('Solicitud invalida: token CSRF no verificado.');
    }
}

function current_user(): ?array
{
    start_secure_session();
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function require_role(string $role): array
{
    $user = require_login();
    if (($user['rol'] ?? '') !== $role) {
        http_response_code(403);
        exit('Acceso denegado (403): tu rol no tiene permisos para esta accion.');
    }
    return $user;
}

function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    start_secure_session();
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function csv_safe_cell(mixed $value): string
{
    $str = (string)$value;
    $trimmed = ltrim($str, ' ');
    if ($str !== '' && (in_array($str[0], ["	", "
", "
"], true)
        || ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)))) {
        return "'" . $str;
    }
    return $str;
}
