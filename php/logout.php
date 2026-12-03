<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

auth_start_session();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    auth_json_error(405, 'METHOD_NOT_ALLOWED', 'Método no permitido.');
}

$csrfToken = $_POST['csrf_token'] ?? null;

if (!is_string($csrfToken) || !auth_validate_csrf_token($csrfToken)) {
    auth_json_error(403, 'CSRF_VALIDATION_FAILED', 'La solicitud no pudo ser validada. Actualiza la página e inténtalo nuevamente.');
}

// Conservar los parámetros de la cookie para invalidar la cookie correcta.
$cookieParams = session_get_cookie_params();
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $cookieParams['path'],
        $cookieParams['domain'],
        $cookieParams['secure'],
        $cookieParams['httponly']
    );
}

session_destroy();

header('Location: ../index.html', true, 303);
exit;
