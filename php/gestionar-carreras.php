<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

auth_require_role('coordinador', true);
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

if (!is_string($action) || !in_array($action, ['obtener', 'eliminar'], true)) {
    auth_json_error(400, 'INVALID_ACTION', 'La operación solicitada no es válida.');
}

require_once __DIR__ . '/connection.php';

try {
    if ($action === 'obtener') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            header('Allow: GET');
            auth_json_error(405, 'METHOD_NOT_ALLOWED', 'Método no permitido.');
        }

        $result = $conn->query('SELECT id, nombre FROM carreras ORDER BY nombre');
        echo json_encode($result->fetch_all(MYSQLI_ASSOC), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        auth_json_error(405, 'METHOD_NOT_ALLOWED', 'Método no permitido.');
    }

    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!is_string($csrfToken) || !auth_validate_csrf_token($csrfToken)) {
        auth_json_error(403, 'CSRF_VALIDATION_FAILED', 'Actualiza la página e inténtalo nuevamente.');
    }

    $careerId = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($careerId === false) {
        auth_json_error(422, 'INVALID_ID', 'El grupo indicado no es válido.');
    }

    $conn->begin_transaction();

    $deleteRelations = $conn->prepare('DELETE FROM carrera_estudiantes WHERE carrera_id = ?');
    $deleteRelations->bind_param('i', $careerId);
    $deleteRelations->execute();
    $deleteRelations->close();

    $deleteCareer = $conn->prepare('DELETE FROM carreras WHERE id = ?');
    $deleteCareer->bind_param('i', $careerId);
    $deleteCareer->execute();
    $deleted = $deleteCareer->affected_rows > 0;
    $deleteCareer->close();

    if (!$deleted) {
        $conn->rollback();
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'No se encontró el grupo.']);
        exit;
    }

    $conn->commit();
    echo json_encode(['success' => true]);
} catch (mysqli_sql_exception $exception) {
    $conn->rollback();
    error_log('Error al gestionar carreras: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'No se pudo completar la operación.']);
} finally {
    $conn->close();
}
