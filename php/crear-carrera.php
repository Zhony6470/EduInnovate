<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

auth_require_role('coordinador', true);
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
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

$careerName = $data['carreraNombre'] ?? null;
$studentIds = $data['estudiantes'] ?? null;

if (
    !is_string($careerName)
    || trim($careerName) === ''
    || strlen(trim($careerName)) > 120
    || !is_array($studentIds)
    || count($studentIds) < 1
    || count($studentIds) > 100
) {
    auth_json_error(422, 'INVALID_CAREER_DATA', 'Indica un nombre válido y selecciona entre 1 y 100 estudiantes.');
}

$normalizedStudentIds = [];

foreach ($studentIds as $studentId) {
    $validId = filter_var($studentId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($validId === false) {
        auth_json_error(422, 'INVALID_STUDENT_ID', 'La lista contiene un estudiante no válido.');
    }

    $normalizedStudentIds[] = $validId;
}

$normalizedStudentIds = array_values(array_unique($normalizedStudentIds));

if (count($normalizedStudentIds) !== count($studentIds)) {
    auth_json_error(422, 'DUPLICATE_STUDENT', 'La lista contiene estudiantes duplicados.');
}

require_once __DIR__ . '/connection.php';

try {
    $checkStudent = $conn->prepare('SELECT id FROM estudiantes WHERE id = ?');
    foreach ($normalizedStudentIds as $studentId) {
        $checkStudent->bind_param('i', $studentId);
        $checkStudent->execute();

        if (!$checkStudent->get_result()->fetch_assoc()) {
            $checkStudent->close();
            auth_json_error(422, 'STUDENT_NOT_FOUND', 'Uno de los estudiantes seleccionados no existe.');
        }
    }
    $checkStudent->close();

    $conn->begin_transaction();

    $insertCareer = $conn->prepare('INSERT INTO carreras (nombre) VALUES (?)');
    $careerName = trim($careerName);
    $insertCareer->bind_param('s', $careerName);
    $insertCareer->execute();
    $careerId = $insertCareer->insert_id;
    $insertCareer->close();

    $insertRelation = $conn->prepare(
        'INSERT INTO carrera_estudiantes (carrera_id, estudiante_id) VALUES (?, ?)'
    );

    foreach ($normalizedStudentIds as $studentId) {
        $insertRelation->bind_param('ii', $careerId, $studentId);
        $insertRelation->execute();
    }

    $insertRelation->close();
    $conn->commit();

    echo json_encode(['success' => true]);
} catch (mysqli_sql_exception $exception) {
    $conn->rollback();
    error_log('Error al crear carrera: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'No se pudo crear el grupo.']);
} finally {
    $conn->close();
}
