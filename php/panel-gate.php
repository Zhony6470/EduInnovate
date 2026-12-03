<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$requestedPath = $_GET['path'] ?? '';

if (
    !is_string($requestedPath)
    || !preg_match('/^(estudiante|profesor|coordinador)\/[a-zA-Z0-9_-]+\.html$/D', $requestedPath)
) {
    http_response_code(404);
    exit('Página no encontrada.');
}

[$requiredRole] = explode('/', $requestedPath, 2);

// Las páginas HTML de los paneles se entregan solo al rol correspondiente.
auth_require_role($requiredRole);

$projectRoot = realpath(dirname(__DIR__));
$pagePath = realpath(
    $projectRoot . DIRECTORY_SEPARATOR
    . str_replace('/', DIRECTORY_SEPARATOR, $requestedPath)
);

if (
    $projectRoot === false
    || $pagePath === false
    || !is_file($pagePath)
    || !str_starts_with($pagePath, $projectRoot . DIRECTORY_SEPARATOR)
) {
    http_response_code(404);
    exit('Página no encontrada.');
}

$html = file_get_contents($pagePath);

if ($html === false) {
    http_response_code(500);
    exit('No se pudo cargar la página.');
}

// El token se inserta en el documento para las operaciones que lo requieran.
$csrfToken = htmlspecialchars(auth_csrf_token(), ENT_QUOTES, 'UTF-8');
$csrfMeta = '<meta name="csrf-token" content="' . $csrfToken . '">';

$html = preg_replace('/<\/head>/i', $csrfMeta . '\n</head>', $html, 1) ?? $html;

// El enlace antiguo solo llevaba al inicio; ahora envía una solicitud POST
// para destruir la sesión y después redirige al inicio público.
$logoutScript = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', () => {
    const logoutLink = document.querySelector('nav a[href="../index.html"]');

    if (!logoutLink || logoutLink.textContent.trim().toLowerCase() !== 'cerrar sesión') {
        return;
    }

    logoutLink.addEventListener('click', async (event) => {
        event.preventDefault();

        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const body = new URLSearchParams({ csrf_token: token });

        try {
            const response = await fetch('../php/logout.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body
            });

            if (response.ok) {
                window.location.assign(response.url || '../index.html');
                return;
            }

            alert('No se pudo cerrar la sesión. Actualiza la página e inténtalo nuevamente.');
        } catch (error) {
            console.error('Error al cerrar la sesión:', error);
            alert('No se pudo cerrar la sesión. Comprueba tu conexión e inténtalo nuevamente.');
        }
    });
});
</script>
HTML;

$html = preg_replace('/<\/body>/i', $logoutScript . '\n</body>', $html, 1) ?? ($html . $logoutScript);

header('Content-Type: text/html; charset=utf-8');
echo $html;
