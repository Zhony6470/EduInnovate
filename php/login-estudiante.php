<?php
declare(strict_types=1);

// No mostrar errores internos en las respuestas HTTP.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

/**
 * Mostrar un mensaje genérico y regresar al formulario.
 * El mensaje y el destino son constantes, nunca contienen datos del usuario.
 */
function rechazarInicioSesion(): never
{
    http_response_code(401);
    echo "<script>alert('Correo electrónico o contraseña incorrectos.'); window.location.replace('../Login/login-estudiante.html');</script>";
    exit;
}

// Este archivo solo debe procesar envíos del formulario.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Método no permitido.');
}

// Validar los datos recibidos antes de consultar la base de datos.
$emailInput = $_POST['email'] ?? null;
$password = $_POST['password'] ?? null;

if (!is_string($emailInput) || !is_string($password) || $password === '') {
    rechazarInicioSesion();
}

$email = filter_var(trim($emailInput), FILTER_VALIDATE_EMAIL);

if ($email === false) {
    rechazarInicioSesion();
}

// Endurecer la configuración de la sesión antes de iniciarla.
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

// La ruta absoluta evita depender del directorio de ejecución.
require_once __DIR__ . '/connection.php';

try {
    // Consultar únicamente los campos necesarios.
    $sql = 'SELECT id, password FROM estudiantes WHERE email = ? LIMIT 1';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $email);
    $stmt->execute();

    $result = $stmt->get_result();
    $student = $result->fetch_assoc();

    $stmt->close();
    $conn->close();

    // Usar el mismo mensaje para correo inexistente y contraseña incorrecta.
    if (
        !$student ||
        !is_string($student['password']) ||
        $student['password'] === '' ||
        !password_verify($password, $student['password'])
    ) {
        rechazarInicioSesion();
    }

    // Cambiar el identificador para evitar la fijación de sesión.
    session_regenerate_id(true);

    $_SESSION['estudiante_id'] = (int) $student['id'];

    // Redirigir al panel existente.
    header('Location: ../estudiante/home-estudiante.html');
    exit;

} catch (mysqli_sql_exception $e) {
    // Registrar el detalle técnico solo en el servidor.
    error_log('Error durante el inicio de sesión del estudiante: ' . $e->getMessage());

    http_response_code(500);
    exit('No se pudo completar el inicio de sesión. Inténtalo más tarde.');
}
