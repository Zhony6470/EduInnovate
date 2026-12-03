<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$userId = auth_require_role('coordinador', true);

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    auth_json_error(405, 'METHOD_NOT_ALLOWED', 'Método no permitido.');
}

$action = $_POST['accion'] ?? '';
$cedula = $_POST['cedula'] ?? null;

if (!is_string($action) || !in_array($action, ['buscar', 'actualizar_datos'], true)) {
    auth_json_error(400, 'INVALID_ACTION', 'La operación solicitada no es válida.');
}

if (!is_string($cedula) || trim($cedula) === '') {
    auth_json_error(422, 'INVALID_ID', 'Debes indicar tu cédula.');
}

$cedula = trim($cedula);

require_once __DIR__ . '/connection.php';

try {
    if ($action === 'buscar') {
        // La cédula debe corresponder al ID guardado en la sesión.
        $sql = 'SELECT cedula, nombre, apellido, email, telefono
                FROM coordinadores
                WHERE id = ? AND cedula = ?
                LIMIT 1';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('is', $userId, $cedula);
        $stmt->execute();

        $profile = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$profile) {
            http_response_code(404);
            echo json_encode(['error' => 'No se encontró tu perfil.']);
        } else {
            echo json_encode($profile, JSON_UNESCAPED_UNICODE);
        }

        exit;
    }

    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!is_string($csrfToken) || !auth_validate_csrf_token($csrfToken)) {
        auth_json_error(403, 'CSRF_VALIDATION_FAILED', 'Actualiza la página e inténtalo nuevamente.');
    }

    $nombre = $_POST['nombre'] ?? null;
    $apellido = $_POST['apellido'] ?? null;
    $emailInput = $_POST['email'] ?? null;
    $telefono = $_POST['telefono'] ?? null;
    $newPassword = $_POST['new-password'] ?? '';
    $confirmPassword = $_POST['confirm-new-password'] ?? '';

    if (
        !is_string($nombre) || trim($nombre) === ''
        || !is_string($apellido) || trim($apellido) === ''
        || !is_string($emailInput)
        || !is_string($telefono) || trim($telefono) === ''
        || !is_string($newPassword)
        || !is_string($confirmPassword)
    ) {
        auth_json_error(422, 'INVALID_PROFILE_DATA', 'Completa los campos obligatorios correctamente.');
    }

    $nombre = trim($nombre);
    $apellido = trim($apellido);
    $email = filter_var(trim($emailInput), FILTER_VALIDATE_EMAIL);
    $telefono = trim($telefono);

    if ($email === false) {
        auth_json_error(422, 'INVALID_EMAIL', 'El correo electrónico no es válido.');
    }

    if ($newPassword !== '' && (
        strlen($newPassword) < 8
        || !hash_equals($newPassword, $confirmPassword)
    )) {
        auth_json_error(422, 'INVALID_PASSWORD', 'La nueva contraseña debe tener al menos 8 caracteres y coincidir con su confirmación.');
    }

    if ($newPassword !== '') {
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $sql = 'UPDATE coordinadores
                SET nombre = ?, apellido = ?, email = ?, telefono = ?, password = ?
                WHERE id = ? AND cedula = ?';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            'sssssis',
            $nombre,
            $apellido,
            $email,
            $telefono,
            $hashedPassword,
            $userId,
            $cedula
        );
    } else {
        $sql = 'UPDATE coordinadores
                SET nombre = ?, apellido = ?, email = ?, telefono = ?
                WHERE id = ? AND cedula = ?';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            'ssssis',
            $nombre,
            $apellido,
            $email,
            $telefono,
            $userId,
            $cedula
        );
    }

    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => 'Datos actualizados correctamente.'], JSON_UNESCAPED_UNICODE);
} catch (mysqli_sql_exception $exception) {
    error_log('Error al actualizar el perfil de coordinador: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudieron actualizar los datos.'], JSON_UNESCAPED_UNICODE);
} finally {
    $conn->close();
}
