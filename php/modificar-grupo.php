<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

auth_require_role('coordinador', true);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/connection.php';

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if ($method === 'GET') {
        $groupId = filter_var(
            $_GET['grupoId'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($groupId === false) {
            auth_json_error(422, 'INVALID_GROUP_ID', 'El grupo indicado no es válido.');
        }

        $stmt = $conn->prepare(
            'SELECT e.id, e.nombre, e.apellido, e.cedula
             FROM estudiantes e
             INNER JOIN carrera_estudiantes ce ON e.id = ce.estudiante_id
             WHERE ce.carrera_id = ?
             ORDER BY e.apellido, e.nombre'
        );
        $stmt->bind_param('i', $groupId);
        $stmt->execute();

        echo json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC), JSON_UNESCAPED_UNICODE);
        $stmt->close();
        exit;
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        auth_json_error(405, 'METHOD_NOT_ALLOWED', 'Método no permitido.');
    }

    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

    if (!is_string($csrfToken) || !auth_validate_csrf_token($csrfToken)) {
        auth_json_error(403, 'CSRF_VALIDATION_FAILED', 'Actualiza la página e inténtalo nuevamente.');
    }

    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        auth_json_error(400, 'INVALID_JSON', 'Los datos enviados no son válidos.');
    }

    $groupId = filter_var(
        $data['grupoId'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $action = $data['action'] ?? null;

    if ($groupId === false || !is_string($action) || !in_array($action, ['remove', 'save'], true)) {
        auth_json_error(422, 'INVALID_GROUP_DATA', 'Los datos del grupo no son válidos.');
    }

    $checkGroup = $conn->prepare('SELECT id FROM carreras WHERE id = ? LIMIT 1');
    $checkGroup->bind_param('i', $groupId);
    $checkGroup->execute();
    $groupExists = $checkGroup->get_result()->fetch_assoc() !== null;
    $checkGroup->close();

    if (!$groupExists) {
        auth_json_error(404, 'GROUP_NOT_FOUND', 'No se encontró el grupo indicado.');
    }

    if ($action === 'remove') {
        $studentId = filter_var(
            $data['estudianteId'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($studentId === false) {
            auth_json_error(422, 'INVALID_STUDENT_ID', 'El estudiante indicado no es válido.');
        }

        $stmt = $conn->prepare(
            'DELETE FROM carrera_estudiantes WHERE carrera_id = ? AND estudiante_id = ?'
        );
        $stmt->bind_param('ii', $groupId, $studentId);
        $stmt->execute();
        $removed = $stmt->affected_rows > 0;
        $stmt->close();

        echo json_encode(['success' => $removed]);
        exit;
    }

    $studentIds = $data['estudiantes'] ?? null;

    if (!is_array($studentIds) || count($studentIds) > 100) {
        auth_json_error(422, 'INVALID_STUDENT_LIST', 'La lista de estudiantes no es válida.');
    }

    $normalizedIds = [];

    foreach ($studentIds as $studentId) {
        $validId = filter_var($studentId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($validId === false) {
            auth_json_error(422, 'INVALID_STUDENT_ID', 'La lista contiene un estudiante no válido.');
        }

        $normalizedIds[] = $validId;
    }

    $normalizedIds = array_values(array_unique($normalizedIds));

    if (count($normalizedIds) !== count($studentIds)) {
        auth_json_error(422, 'DUPLICATE_STUDENT', 'La lista contiene estudiantes duplicados.');
    }

    $checkStudent = $conn->prepare('SELECT id FROM estudiantes WHERE id = ?');
    foreach ($normalizedIds as $studentId) {
        $checkStudent->bind_param('i', $studentId);
        $checkStudent->execute();

        if (!$checkStudent->get_result()->fetch_assoc()) {
            $checkStudent->close();
            auth_json_error(422, 'STUDENT_NOT_FOUND', 'Uno de los estudiantes seleccionados no existe.');
        }
    }
    $checkStudent->close();

    $conn->begin_transaction();

    $deleteCurrent = $conn->prepare('DELETE FROM carrera_estudiantes WHERE carrera_id = ?');
    $deleteCurrent->bind_param('i', $groupId);
    $deleteCurrent->execute();
    $deleteCurrent->close();

    $insertStudent = $conn->prepare(
        'INSERT INTO carrera_estudiantes (carrera_id, estudiante_id) VALUES (?, ?)'
    );

    foreach ($normalizedIds as $studentId) {
        $insertStudent->bind_param('ii', $groupId, $studentId);
        $insertStudent->execute();
    }

    $insertStudent->close();
    $conn->commit();

    echo json_encode(['success' => true]);
} catch (mysqli_sql_exception $exception) {
    $conn->rollback();
    error_log('Error al modificar grupo: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'No se pudieron guardar los cambios.']);
} finally {
    $conn->close();
}
