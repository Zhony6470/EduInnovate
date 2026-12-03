<?php
declare(strict_types=1);

/**
 * Funciones comunes de autenticación y autorización de EduInnovate.
 *
 * Las claves de sesión coinciden con las que establecen los tres inicios
 * de sesión existentes.
 */

/**
 * Inicia la sesión con las mismas protecciones utilizadas en el login.
 */
function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
}

/**
 * Devuelve las claves de sesión válidas para cada rol.
 *
 * @return array<string, string>
 */
function auth_role_session_keys(): array
{
    return [
        'estudiante' => 'estudiante_id',
        'profesor' => 'profesor_id',
        'coordinador' => 'coordinador_id',
    ];
}

/**
 * Obtiene el rol autenticado. Una sesión con más de un rol se considera inválida.
 */
function auth_current_role(): ?string
{
    auth_start_session();

    $activeRoles = [];

    foreach (auth_role_session_keys() as $role => $sessionKey) {
        $userId = $_SESSION[$sessionKey] ?? null;

        if (is_int($userId) && $userId > 0) {
            $activeRoles[] = $role;
        } elseif (is_string($userId) && ctype_digit($userId) && (int) $userId > 0) {
            $activeRoles[] = $role;
        }
    }

    return count($activeRoles) === 1 ? $activeRoles[0] : null;
}

/**
 * Devuelve el identificador del usuario autenticado.
 */
function auth_current_user_id(): ?int
{
    $role = auth_current_role();

    if ($role === null) {
        return null;
    }

    $sessionKey = auth_role_session_keys()[$role];
    $userId = $_SESSION[$sessionKey] ?? null;

    return (int) $userId;
}

/**
 * Envía un error JSON uniforme y termina la solicitud.
 */
function auth_json_error(int $status, string $code, string $message): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'error' => [
            'code' => $code,
            'message' => $message,
        ],
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

/**
 * Exige que la solicitud pertenezca al rol indicado.
 *
 * En endpoints AJAX/API se debe pasar $jsonResponse = true para responder
 * con JSON en lugar de redirigir al navegador.
 */
function auth_require_role(string $requiredRole, bool $jsonResponse = false): int
{
    $sessionKeys = auth_role_session_keys();

    if (!array_key_exists($requiredRole, $sessionKeys)) {
        throw new InvalidArgumentException('Rol de acceso no válido.');
    }

    auth_start_session();

    $currentRole = auth_current_role();
    $userId = auth_current_user_id();

    if ($currentRole === null || $userId === null) {
        if ($jsonResponse) {
            auth_json_error(401, 'UNAUTHENTICATED', 'Debes iniciar sesión para continuar.');
        }

        header('Location: ../Login/login-' . $requiredRole . '.html');
        exit;
    }

    if ($currentRole !== $requiredRole) {
        if ($jsonResponse) {
            auth_json_error(403, 'FORBIDDEN', 'No tienes permiso para realizar esta operación.');
        }

        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('No tienes permiso para acceder a este recurso.');
    }

    return $userId;
}

/**
 * Genera y conserva un token CSRF para formularios y solicitudes POST.
 */
function auth_csrf_token(): string
{
    auth_start_session();

    if (
        !isset($_SESSION['csrf_token'])
        || !is_string($_SESSION['csrf_token'])
        || strlen($_SESSION['csrf_token']) !== 64
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Comprueba un token CSRF usando comparación de tiempo constante.
 */
function auth_validate_csrf_token(?string $token): bool
{
    auth_start_session();

    $sessionToken = $_SESSION['csrf_token'] ?? null;

    return is_string($token)
        && is_string($sessionToken)
        && $token !== ''
        && hash_equals($sessionToken, $token);
}
