<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

$role = auth_current_role();

if ($role === null) {
    http_response_code(401);
    echo json_encode(['error' => 'Debes iniciar sesión para continuar.']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}

$action = $_POST['accion'] ?? '';

if (!is_string($action) || !in_array($action, ['cargar', 'publicar', 'eliminar'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'La operación solicitada no es válida.']);
    exit;
}

// Todos los roles autenticados pueden consultar anuncios.
if ($action === 'cargar') {
    require_once __DIR__ . '/connection.php';

    try {
        $result = $conn->query(
            'SELECT id, titulo, contenido, fecha_publicacion
             FROM anuncios
             ORDER BY fecha_publicacion DESC'
        );

        $announcements = $result->fetch_all(MYSQLI_ASSOC);
        echo json_encode($announcements, JSON_UNESCAPED_UNICODE);
    } catch (mysqli_sql_exception $exception) {
        error_log('Error al cargar anuncios: ' . $exception->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'No se pudieron cargar los anuncios.']);
    } finally {
        $conn->close();
    }

    exit;
}

// Solo profesores y coordinadores pueden publicar o eliminar anuncios.
if (!in_array($role, ['profesor', 'coordinador'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'No tienes permiso para modificar anuncios.']);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? null;

if (!is_string($csrfToken) || !auth_validate_csrf_token($csrfToken)) {
    http_response_code(403);
    echo json_encode(['error' => 'Actualiza la página e inténtalo nuevamente.']);
    exit;
}

require_once __DIR__ . '/connection.php';

try {
    if ($action === 'publicar') {
        $title = $_POST['titulo'] ?? null;
        $content = $_POST['contenido'] ?? null;

        if (
            !is_string($title) || trim($title) === ''
            || !is_string($content) || trim($content) === ''
        ) {
            http_response_code(422);
            echo json_encode(['error' => 'El título y el contenido son obligatorios.']);
            exit;
        }

        $stmt = $conn->prepare('INSERT INTO anuncios (titulo, contenido) VALUES (?, ?)');
        $title = trim($title);
        $content = trim($content);
        $stmt->bind_param('ss', $title, $content);
        $stmt->execute();
        $stmt->close();

        echo json_encode(['success' => 'Anuncio publicado correctamente.']);
        exit;
    }

    $announcementId = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($announcementId === false) {
        http_response_code(422);
        echo json_encode(['error' => 'El anuncio indicado no es válido.']);
        exit;
    }

    $stmt = $conn->prepare('DELETE FROM anuncios WHERE id = ?');
    $stmt->bind_param('i', $announcementId);
    $stmt->execute();
    $deleted = $stmt->affected_rows > 0;
    $stmt->close();

    if (!$deleted) {
        http_response_code(404);
        echo json_encode(['error' => 'No se encontró el anuncio.']);
        exit;
    }

    echo json_encode(['success' => 'Anuncio eliminado correctamente.']);
} catch (mysqli_sql_exception $exception) {
    error_log('Error al modificar anuncios: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo completar la operación.']);
} finally {
    $conn->close();
}
