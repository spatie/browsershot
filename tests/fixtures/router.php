<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

file_put_contents(__DIR__.'/../temp/requests.log', json_encode([
    'path' => $path,
    'uri' => $_SERVER['REQUEST_URI'],
    'method' => $_SERVER['REQUEST_METHOD'],
    'host' => $_SERVER['HTTP_HOST'],
    'secret' => $_SERVER['HTTP_X_SECRET'] ?? null,
    'user' => $_SERVER['PHP_AUTH_USER'] ?? null,
    'cookie' => $_SERVER['HTTP_COOKIE'] ?? null,
    'body' => file_get_contents('php://input'),
]).PHP_EOL, FILE_APPEND | LOCK_EX);

if ($path === '/redirect') {
    header('Location: '.($_GET['to'] ?? '/'), true, (int) ($_GET['status'] ?? 302));

    return;
}

if ($path === '/post') {
    header('Content-Type: application/json');
    echo json_encode($_POST, JSON_PRETTY_PRINT);

    return;
}

if ($path === '/page') {
    echo $_GET['html'];

    return;
}

if ($path === '/slow') {
    usleep((int) $_GET['ms'] * 1000);

    return;
}

if ($path === '/login' || $path === '/login-external') {
    if (! isset($_SERVER['PHP_AUTH_USER'])) {
        header('WWW-Authenticate: Basic realm="Test"', true, 401);

        return;
    }

    echo 'Logged in as '.$_SERVER['PHP_AUTH_USER'];

    return;
}

if ($path === '/download') {
    header('Content-Disposition: attachment; filename="download.txt"');
    echo 'Downloaded';

    return;
}

if ($path === '/broken-image') {
    echo '<html><head><link rel="icon" href="data:,"></head><body><img src="/missing.jpg"><script>console.log("Fixture message")</script></body></html>';

    return;
}

if ($path !== '/') {
    http_response_code(404);
    echo 'Not Found';

    return;
}

echo '<!DOCTYPE html><html><head><title>Example Domain</title><link rel="icon" href="data:,"></head><body><div><h1>Example Domain</h1><p>A local page for browser tests.</p></div></body></html>';
