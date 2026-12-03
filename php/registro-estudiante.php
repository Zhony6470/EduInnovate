<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

// Solo un coordinador puede registrar estudiantes.
auth_require_role('coordinador', true);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    auth_json_error(405, 'METHOD_NOT_ALLOWED', 'Método no permitido.');
}

function obtenerCampoRegistro(string $campo): ?string
{
    $valor = $_POST[$campo] ?? null;

    if (!is_string($valor)) {
        return null;
    }

    $valor = trim($valor);

    return $valor !== '' ? $valor : null;
}

$nombre = obtenerCampoRegistro('nombre');
$apellido = obtenerCampoRegistro('apellido');
$cedula = obtenerCampoRegistro('cedula');
$emailInput = obtenerCampoRegistro('email');
$telefono = obtenerCampoRegistro('telefono');

$email = $emailInput !== null
    ? filter_var($emailInput, FILTER_VALIDATE_EMAIL)
    : false;

if (
    $nombre === null
    || $apellido === null
    || $cedula === null
    || $email === false
    || $telefono === null
) {
    http_response_code(422);
    exit('Completa todos los campos con datos válidos.');
}

$csrfToken = $_POST['csrf_token'] ?? null;

if (!is_string($csrfToken) || !auth_validate_csrf_token($csrfToken)) {
    http_response_code(403);
    exit('Actualiza la página e inténtalo nuevamente.');
}

// La contraseña inicial continúa siendo la cédula, como en el sistema actual.
$hashedPassword = password_hash($cedula, PASSWORD_DEFAULT);

require_once __DIR__ . '/connection.php';

try {
    $checkSql = 'SELECT id FROM estudiantes WHERE cedula = ? OR email = ? LIMIT 1';
    $checkStmt = $conn->prepare($checkSql);
    $checkStmt->bind_param('ss', $cedula, $email);
    $checkStmt->execute();

    $existingStudent = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();

    if ($existingStudent) {
        http_response_code(409);
        exit('El estudiante ya está registrado.');
    }

    $insertSql = 'INSERT INTO estudiantes (nombre, apellido, cedula, email, telefono, password)
                  VALUES (?, ?, ?, ?, ?, ?)';
    $insertStmt = $conn->prepare($insertSql);
    $insertStmt->bind_param(
        'ssssss',
        $nombre,
        $apellido,
        $cedula,
        $email,
        $telefono,
        $hashedPassword
    );
    $insertStmt->execute();
    $insertStmt->close();

    echo 'Estudiante registrado exitosamente.';
} catch (mysqli_sql_exception $exception) {
    error_log('Error al registrar estudiante: ' . $exception->getMessage());
    http_response_code(500);
    echo 'No se pudo registrar el estudiante.';
} finally {
    $conn->close();
}
