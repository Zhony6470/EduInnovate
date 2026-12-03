<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$professorId = auth_require_role('profesor', true);
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    auth_json_error(405, 'METHOD_NOT_ALLOWED', 'Método no permitido.');
}

$action = $_POST['accion'] ?? '';

if (!is_string($action) || !in_array($action, ['cargar_carreras', 'cargar_cursos', 'agregar_curso', 'eliminar_curso'], true)) {
    auth_json_error(400, 'INVALID_ACTION', 'La operación solicitada no es válida.');
}

require_once __DIR__ . '/connection.php';

try {
    if ($action === 'cargar_carreras') {
        $result = $conn->query('SELECT id, nombre FROM carreras ORDER BY nombre');
        echo json_encode($result->fetch_all(MYSQLI_ASSOC), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'cargar_cursos') {
        $stmt = $conn->prepare('SELECT id, nombre, carrera_id FROM cursos WHERE profesor_id = ? ORDER BY nombre');
        $stmt->bind_param('i', $professorId);
        $stmt->execute();
        echo json_encode($stmt->get_result()->fetch_all(MYSQLI_ASSOC), JSON_UNESCAPED_UNICODE);
        $stmt->close();
        exit;
    }

    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!is_string($csrfToken) || !auth_validate_csrf_token($csrfToken)) {
        auth_json_error(403, 'CSRF_VALIDATION_FAILED', 'Actualiza la página e inténtalo nuevamente.');
    }

    if ($action === 'agregar_curso') {
        $courseName = $_POST['nombre'] ?? null;
        $careerId = filter_var(
            $_POST['carrera_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!is_string($courseName) || trim($courseName) === '' || $careerId === false) {
            auth_json_error(422, 'INVALID_COURSE_DATA', 'Indica un nombre y una carrera válidos.');
        }

        $checkCareer = $conn->prepare('SELECT id FROM carreras WHERE id = ? LIMIT 1');
        $checkCareer->bind_param('i', $careerId);
        $checkCareer->execute();
        $careerExists = $checkCareer->get_result()->fetch_assoc() !== null;
        $checkCareer->close();

        if (!$careerExists) {
            auth_json_error(404, 'CAREER_NOT_FOUND', 'No se encontró la carrera seleccionada.');
        }

        $courseName = trim($courseName);
        $stmt = $conn->prepare('INSERT INTO cursos (nombre, carrera_id, profesor_id) VALUES (?, ?, ?)');
        $stmt->bind_param('sii', $courseName, $careerId, $professorId);
        $stmt->execute();
        $stmt->close();

        echo json_encode(['success' => 'Curso agregado correctamente.']);
        exit;
    }

    $courseId = filter_var(
        $_POST['curso_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($courseId === false) {
        auth_json_error(422, 'INVALID_COURSE_ID', 'El curso indicado no es válido.');
    }

    $stmt = $conn->prepare('DELETE FROM cursos WHERE id = ? AND profesor_id = ?');
    $stmt->bind_param('ii', $courseId, $professorId);
    $stmt->execute();
    $deleted = $stmt->affected_rows > 0;
    $stmt->close();

    if (!$deleted) {
        http_response_code(404);
        echo json_encode(['error' => 'No se encontró el curso o no tienes permiso para eliminarlo.']);
        exit;
    }

    echo json_encode(['success' => 'Curso eliminado correctamente.']);
} catch (mysqli_sql_exception $exception) {
    error_log('Error al gestionar cursos: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo completar la operación.']);
} finally {
    $conn->close();
}
