<?php
declare(strict_types=1);

// No mostrar errores internos al usuario.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Método no permitido.');
}

$emailInput = $_POST['email'] ?? null;
$password = $_POST['password'] ?? null;

if (!is_string($emailInput) || !is_string($password) || $password === '') {
    header('Location: ../Login/login-profesor.html?error=credenciales');
    exit;
}

$email = filter_var(trim($emailInput), FILTER_VALIDATE_EMAIL);

if ($email === false) {
    header('Location: ../Login/login-profesor.html?error=credenciales');
    exit;
}

// Configurar cookies de sesión antes de iniciarla.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';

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

require_once __DIR__ . '/connection.php';

try {
    // Consultar únicamente los campos necesarios para autenticar.
    $sql = 'SELECT id, password FROM profesores WHERE email = ? LIMIT 1';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $email);
    $stmt->execute();

    $result = $stmt->get_result();
    $teacher = $result->fetch_assoc();

    $stmt->close();
    $conn->close();

    if (
        !$teacher ||
        !is_string($teacher['password']) ||
        $teacher['password'] === '' ||
        !password_verify($password, $teacher['password'])
    ) {
        header('Location: ../Login/login-profesor.html?error=credenciales');
        exit;
    }

    // Renovar el ID para prevenir la fijación de sesión.
    session_regenerate_id(true);
    $_SESSION['profesor_id'] = (int) $teacher['id'];

    header('Location: ../profesor/home-profesor.html');
    exit;
} catch (mysqli_sql_exception $e) {
    error_log('Error durante el inicio de sesión del profesor: ' . $e->getMessage());
    http_response_code(500);
    exit('No se pudo completar el inicio de sesión. Inténtalo más tarde.');
}
