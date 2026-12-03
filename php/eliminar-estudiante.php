<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

auth_require_role('coordinador', true);
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'DELETE') {
    header('Allow: DELETE');
    auth_json_error(405, 'METHOD_NOT_ALLOWED', 'Método no permitido.');
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

if (!is_string($csrfToken) || !auth_validate_csrf_token($csrfToken)) {
    auth_json_error(403, 'CSRF_VALIDATION_FAILED', 'Actualiza la página e inténtalo nuevamente.');
}

$cedula = $_GET['cedula'] ?? null;

if (!is_string($cedula) || trim($cedula) === '') {
    auth_json_error(422, 'INVALID_ID', 'La cédula indicada no es válida.');
}

require_once __DIR__ . '/connection.php';

try {
    $stmt = $conn->prepare('DELETE FROM estudiantes WHERE cedula = ?');
    $cedula = trim($cedula);
    $stmt->bind_param('s', $cedula);
    $stmt->execute();
    $deleted = $stmt->affected_rows > 0;
    $stmt->close();

    if (!$deleted) {
        http_response_code(404);
        echo json_encode(['error' => 'No se encontró el estudiante.']);
        exit;
    }

    echo json_encode(['success' => true, 'message' => 'Estudiante eliminado exitosamente.']);
} catch (mysqli_sql_exception $exception) {
    error_log('Error al eliminar estudiante: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo eliminar el estudiante.']);
} finally {
    $conn->close();
}
