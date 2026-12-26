<?php

use Symfony\Component\Process\Process;

expect()->extend('toHaveMime', function (string $expectedMimeType) {
    $actualMimeType = mime_content_type($this->value);

    expect($actualMimeType)->toBe($expectedMimeType);
});

function testUrl(string $path = ''): string
{
    static $server;
    static $url;

    if (! $server) {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $url = "http://{$address}";
        $server = new Process([PHP_BINARY, '-S', $address, __DIR__.'/fixtures/router.php'], null, ['PHP_CLI_SERVER_WORKERS' => 4]);
        $server->start();

        register_shutdown_function(fn () => $server->stop());

        $server->waitUntil(fn (string $type, string $output) => str_contains($output, 'Development Server'));
    }

    return $url.'/'.ltrim($path, '/');
}

/** The test server on another origin */
function externalUrl(string $path = ''): string
{
    return str_replace('127.0.0.1', 'localhost', testUrl($path));
}

/** A page on the test server with the given html */
function pageUrl(string $html): string
{
    return testUrl('page?html='.rawurlencode($html));
}

/** The requests the test server received for paths that start with the given path */
function receivedRequests(string $path): array
{
    $lines = @file(__DIR__.'/temp/requests.log') ?: [];

    $requests = array_map(fn (string $line) => json_decode($line, true), $lines);

    return array_values(array_filter($requests, fn (array $request) => str_starts_with($request['path'], $path)));
}

function emptyTempDirectory(): void
{
    $tempDirPath = __DIR__.'/temp';

    $files = scandir($tempDirPath);

    foreach ($files as $file) {
        if (! in_array($file, ['.', '..', '.gitignore'])) {
            unlink("{$tempDirPath}/{$file}");
        }
    }
}
