<?php

use Spatie\Browsershot\Browsershot;

beforeEach(function () {
    emptyTempDirectory();
});

/** Runs the callback with an environment variable that would create the marker file in a shell */
function withShellVariable(string $markerPath, Closure $callback): mixed
{
    $value = "$(touch {$markerPath})";

    putenv("BROWSERSHOT_SHELL_VAR={$value}");
    $_SERVER['BROWSERSHOT_SHELL_VAR'] = $value;

    try {
        return $callback();
    } finally {
        putenv('BROWSERSHOT_SHELL_VAR');
        unset($_SERVER['BROWSERSHOT_SHELL_VAR']);
    }
}

function createNodeWrapper(string $directory, string $script): string
{
    $path = "{$directory}/node";

    file_put_contents($path, "#!/bin/sh\n{$script}\n");
    chmod($path, 0755);

    return $path;
}

it('does not replace placeholders in the url', function () {
    $marker = __DIR__.'/temp/marker';

    $url = withShellVariable($marker, fn () => Browsershot::url(testUrl('page?html="${:BROWSERSHOT_SHELL_VAR}'))
        ->evaluate('decodeURIComponent(location.search)'));

    expect($url)->toBe('?html="${:BROWSERSHOT_SHELL_VAR}');
    expect($marker)->not->toBeFile();
});

it('does not replace placeholders in options', function (string $method) {
    $marker = __DIR__.'/temp/marker';

    $browsershot = Browsershot::url(testUrl())->userAgent('${:BROWSERSHOT_SHELL_VAR}');

    if ($method === 'file') {
        $browsershot->writeOptionsToFile();
    }

    if ($method === 'argument') {
        $browsershot->setBinPath(__DIR__.'/../bin/browser.cjs');
    }

    $userAgent = withShellVariable($marker, fn () => $browsershot->evaluate('navigator.userAgent'));

    expect($userAgent)->toBe('${:BROWSERSHOT_SHELL_VAR}');
    expect($marker)->not->toBeFile();
})->with(['stdin', 'file', 'argument']);

it('does not run shell commands in the configured paths', function () {
    $marker = __DIR__.'/temp/marker';

    Browsershot::url(testUrl())
        ->setIncludePath("\$PATH:$(touch {$marker})")
        ->setNodeEnv(["A=$(touch {$marker}) B" => 'value'])
        ->bodyHtml();

    expect($marker)->not->toBeFile();
});

it('finds node in the include path', function (string $includePath) {
    createNodeWrapper(__DIR__.'/temp', 'echo \'{"result":"from the include path"}\'');

    $_ENV['BROWSERSHOT_NODE_DIRECTORY'] = __DIR__.'/temp';

    try {
        $result = Browsershot::url(testUrl())->setIncludePath($includePath)->bodyHtml();
    } finally {
        unset($_ENV['BROWSERSHOT_NODE_DIRECTORY']);
    }

    expect($result)->toBe('from the include path');
})->with([
    'path' => [__DIR__.'/temp:$PATH'],
    'variable' => ['$BROWSERSHOT_NODE_DIRECTORY:$PATH'],
    'variable with braces' => ['${BROWSERSHOT_NODE_DIRECTORY}:${PATH}'],
])->skip(PHP_OS_FAMILY === 'Windows', 'The include path is not used on Windows');

it('does not show the options in the process list', function () {
    $argumentsPath = __DIR__.'/temp/arguments';

    $html = Browsershot::url(testUrl('login'))
        ->setNodeBinary(createNodeWrapper(__DIR__.'/temp', "echo \"\$@\" >> {$argumentsPath}\nexec node \"\$@\""))
        ->authenticate('user', 'top-secret')
        ->bodyHtml();

    expect($html)->toContain('Logged in as user');
    expect(file_get_contents($argumentsPath))->toContain('browser.cjs')->not->toContain('top-secret');
});

it('creates temporary directories that other users can not open', function () {
    $modes = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/print-modes.cjs')
        ->writeOptionsToFile()
        ->bodyHtml();

    expect($modes)->toBe('700 700');
});
