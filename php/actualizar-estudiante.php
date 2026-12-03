<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

auth_require_role('coordinador', true);
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'PUT') {
    header('Allow: PUT');
    auth_json_error(405, 'METHOD_NOT_ALLOWED', 'Método no permitido.');
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

if (!is_string($csrfToken) || !auth_validate_csrf_token($csrfToken)) {
    auth_json_error(403, 'CSRF_VALIDATION_FAILED', 'Actualiza la página e inténtalo nuevamente.');
}

$cedula = $_GET['cedula'] ?? null;
$data = json_decode(file_get_contents('php://input'), true);

if (!is_string($cedula) || trim($cedula) === '' || !is_array($data)) {
    auth_json_error(422, 'INVALID_REQUEST', 'Los datos enviados no son válidos.');
}

$nombre = $data['nombre'] ?? null;
$apellido = $data['apellido'] ?? null;
$emailInput = $data['email'] ?? null;
$telefono = $data['telefono'] ?? null;

if (
    !is_string($nombre) || trim($nombre) === ''
    || !is_string($apellido) || trim($apellido) === ''
    || !is_string($emailInput)
    || !is_string($telefono) || trim($telefono) === ''
) {
    auth_json_error(422, 'INVALID_DATA', 'Completa todos los campos correctamente.');
}

$email = filter_var(trim($emailInput), FILTER_VALIDATE_EMAIL);

if ($email === false) {
    auth_json_error(422, 'INVALID_EMAIL', 'El correo electrónico no es válido.');
}

require_once __DIR__ . '/connection.php';

try {
    $stmt = $conn->prepare(
        'UPDATE estudiantes SET nombre = ?, apellido = ?, email = ?, telefono = ? WHERE cedula = ?'
    );

    $nombre = trim($nombre);
    $apellido = trim($apellido);
    $telefono = trim($telefono);
    $cedula = trim($cedula);

    $stmt->bind_param('sssss', $nombre, $apellido, $email, $telefono, $cedula);
    $stmt->execute();
    $updated = $stmt->affected_rows;
    $stmt->close();

    if ($updated === 0) {
        $check = $conn->prepare('SELECT id FROM estudiantes WHERE cedula = ? LIMIT 1');
        $check->bind_param('s', $cedula);
        $check->execute();
        $exists = $check->get_result()->fetch_assoc() !== null;
        $check->close();

        if (!$exists) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'No se encontró el estudiante.']);
            exit;
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Datos del estudiante actualizados exitosamente.'
    ], JSON_UNESCAPED_UNICODE);
} catch (mysqli_sql_exception $exception) {
    error_log('Error al actualizar estudiante: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudieron actualizar los datos.']);
} finally {
    $conn->close();
}
