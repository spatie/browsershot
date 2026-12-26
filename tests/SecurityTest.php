<?php

use Spatie\Browsershot\Browsershot;
use Spatie\TemporaryDirectory\TemporaryDirectory;
use Symfony\Component\Process\Process;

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

/** A page that embeds a login of the rendered site and a login of another site */
function pageUrlWithLoginFrames(): string
{
    $external = externalUrl('login-external');

    return pageUrl("<iframe src='/login'></iframe><iframe src='{$external}'></iframe>");
}

/** Starts a Chrome that is shared by several renders and passes its WebSocket endpoint */
function withRemoteChrome(Closure $callback): void
{
    $findChrome = 'import("puppeteer").then(p => p.default.executablePath({ headless: "shell" })).then(path => console.log(path))';

    $chromePath = trim((new Process(['node', '-e', $findChrome], __DIR__.'/..'))->mustRun()->getOutput());

    $chrome = new Process([$chromePath, '--remote-debugging-port=0', 'about:blank']);
    $chrome->start();

    try {
        $chrome->waitUntil(fn (string $type, string $output) => str_contains($output, 'DevTools listening on'));

        preg_match('#ws://\S+#', $chrome->getErrorOutput(), $matches);

        $callback($matches[0]);
    } finally {
        $chrome->stop();
    }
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

dataset('headless modes', [
    'headless shell' => [false],
    'new headless' => [true],
]);

dataset('interception', [
    'without interception' => [false],
    'with interception' => [true],
]);

it('does not save downloads of the page', function () {
    $home = (new TemporaryDirectory)->create();

    try {
        Browsershot::url(pageUrl('<iframe src="/download"></iframe><img src="/slow?ms=1500">'))
            ->newHeadless()
            ->setEnvironmentOptions(['HOME' => $home->path()])
            ->bodyHtml();

        expect(receivedRequests('/download'))->toHaveCount(1);
        expect("{$home->path()}/Downloads")->not->toBeDirectory();
    } finally {
        $home->delete();
    }
});

it('only sends navigation headers to the rendered site', function () {
    $external = externalUrl('external');
    $redirect = testUrl('redirect?to='.rawurlencode(externalUrl('external-redirect')));

    Browsershot::url(pageUrl("<iframe src='/internal'></iframe><iframe src='{$external}'></iframe><iframe src='{$redirect}'></iframe>"))
        ->setExtraNavigationHttpHeaders(['X-Secret' => 'secret'])
        ->bodyHtml();

    expect(array_column(receivedRequests('/page'), 'secret'))->toBe(['secret']);
    expect(array_column(receivedRequests('/internal'), 'secret'))->toBe(['secret']);
    expect(array_column(receivedRequests('/external'), 'secret'))->toBe([null, null]);
});

it('only sends post params with the first request', function () {
    Browsershot::url(pageUrl("<iframe src='/internal'></iframe><img src='".externalUrl('external')."'>"))
        ->post(['foo' => 'bar'])
        ->bodyHtml();

    $methodAndBody = fn (string $path) => array_map(fn (array $request) => [$request['method'], $request['body']], receivedRequests($path));

    expect($methodAndBody('/page'))->toBe([['POST', 'foo=bar']]);
    expect($methodAndBody('/internal'))->toBe([['GET', '']]);
    expect($methodAndBody('/external'))->toBe([['GET', '']]);
});

it('does not repeat post params after a redirect to another site', function () {
    $url = fn (string $to) => testUrl('redirect?status=307&to='.rawurlencode($to));

    expect(Browsershot::url($url('/post'))->post(['foo' => 'bar'])->bodyHtml())->toContain('"foo": "bar"');

    expect(fn () => Browsershot::url($url(externalUrl('external')))->post(['foo' => 'bar'])->bodyHtml())->toThrow(Exception::class);
    expect(receivedRequests('/external'))->toBeEmpty();
});

it('encodes post params', function () {
    $params = ['name' => 'a&role=admin', 'sum' => '1 + 1 = 100%', 'é[]' => 'ü'];

    Browsershot::url(testUrl('post'))->post($params)->bodyHtml();

    parse_str(receivedRequests('/post')[0]['body'], $received);

    expect($received)->toBe(['name' => 'a&role=admin', 'sum' => '1 + 1 = 100%', 'é' => ['ü']]);
});

it('only gives credentials to the rendered site', function (bool $newHeadless, bool $intercept) {
    $browsershot = Browsershot::url(pageUrlWithLoginFrames())
        ->authenticate('user', 'secret');

    if ($newHeadless) {
        $browsershot->newHeadless();
    }

    if ($intercept) {
        $browsershot->disableImages();
    }

    expect($browsershot->evaluate('frames[0].document.body.innerText'))->toBe('Logged in as user');
    expect(array_column(receivedRequests('/login'), 'user', 'path'))->toEqual(['/login' => 'user', '/login-external' => null]);
})->with('headless modes')->with('interception');

it('does not follow redirects of the page itself when redirects are disabled', function (string $redirect) {
    $html = Browsershot::url(pageUrl("<p>Original</p>{$redirect}<img src='/slow?ms=500'>"))
        ->disableRedirects()
        ->setDelay(300)
        ->bodyHtml();

    expect($html)->toContain('Original');
    expect(receivedRequests('/target'))->toBeEmpty();
})->with([
    'script' => '<script>location = "/target"</script>',
    'meta tag' => '<meta http-equiv="refresh" content="0;url=/target">',
]);

it('can still click a link when redirects are disabled', function () {
    Browsershot::url(pageUrl('<a href="/target">Link</a>'))
        ->disableRedirects()
        ->click('a')
        ->setDelay(500)
        ->bodyHtml();

    expect(receivedRequests('/target'))->toHaveCount(1);
});

it('blocks every way to reach a blocked domain', function (bool $newHeadless) {
    $url = externalUrl('blocked');
    $urlWithDot = str_replace('localhost', 'localhost.', $url);
    $webSocketUrl = str_replace('http://', 'ws://', $url);

    $browsershot = Browsershot::url(pageUrl("<script>
        fetch('{$url}', { mode: 'no-cors' }).catch(() => {});
        fetch('{$urlWithDot}', { mode: 'no-cors' }).catch(() => {});
        new WebSocket('{$webSocketUrl}');
        open('{$url}');
        fetch('/allowed');
    </script><img src='/slow?ms=500'>"))->blockDomains(['LocalHost']);

    if ($newHeadless) {
        $browsershot->newHeadless();
    }

    $browsershot->bodyHtml();

    expect(receivedRequests('/allowed'))->toHaveCount(1);
    expect(receivedRequests('/blocked'))->toBeEmpty();
})->with('headless modes')->skip(
    fn () => version_compare(ltrim(trim(shell_exec('node -v')), 'v'), '24.0.0', '<'),
    'Blocking WebSockets requires Node 24'
);

it('does not let supplied html open windows', function (bool $newHeadless) {
    file_put_contents(__DIR__.'/temp/local.js', 'fetch("'.externalUrl('local-script').'", { mode: "no-cors" })');

    $localScript = 'file://'.__DIR__.'/temp/local.js';
    $external = externalUrl('window');

    $browsershot = Browsershot::html("<p>Content – é</p><a target='_blank' rel='noopener' href='{$external}'>Link</a><script>
        const load = target => target.write('<script src=\"{$localScript}\"><\\/script>');

        if (opener) {
            load(document);
        } else {
            open(location.href);
            open('{$external}');
            document.querySelector('a').click();
            try { load(open('about:blank').document) } catch {}
        }
    </script><img src='".testUrl('slow?ms=700')."'>");

    if ($newHeadless) {
        $browsershot->newHeadless();
    }

    expect($browsershot->bodyHtml())->toContain('Content – é');
    expect(receivedRequests('/window'))->toBeEmpty();
    expect(receivedRequests('/local-script'))->toBeEmpty();
})->with('headless modes');

it('isolates renders in a remote browser', function () {
    withRemoteChrome(function (string $endpoint) {
        $render = fn (string $url) => Browsershot::url($url)->setWSEndpoint($endpoint)->throwOnRemoteConnectionError();

        $render(testUrl('first'))->useCookies(['session' => 'first'])->bodyHtml();
        $render(testUrl('second'))->bodyHtml();
        $render(pageUrl('<script>open("/left-open")</script><img src="/slow?ms=300">'))->bodyHtml();

        expect(receivedRequests('/first')[0]['cookie'])->toBe('session=first');
        expect(receivedRequests('/second')[0]['cookie'])->toBeNull();

        // Chrome keeps the connection open, so stop reading after a second
        $context = stream_context_create(['http' => ['timeout' => 1]]);
        $targets = json_decode(file_get_contents('http://127.0.0.1:'.parse_url($endpoint, PHP_URL_PORT).'/json/list', false, $context), true);

        expect(array_column($targets, 'url'))->toBe(['about:blank']);
    });
});

it('only gives credentials to the rendered site in a remote browser', function (bool $intercept) {
    withRemoteChrome(function (string $endpoint) use ($intercept) {
        $browsershot = Browsershot::url(pageUrlWithLoginFrames())
            ->setWSEndpoint($endpoint)
            ->throwOnRemoteConnectionError()
            ->authenticate('user', 'secret');

        if ($intercept) {
            $browsershot->disableImages();
        }

        expect($browsershot->evaluate('frames[0].document.body.innerText'))->toBe('Logged in as user');
        expect(array_column(receivedRequests('/login-external'), 'user'))->toBe([null]);
    });
})->with('interception');

it('limits the output that a page can generate', function () {
    $messages = Browsershot::url(pageUrl('<script>
        console.log("a".repeat(99999) + "😀");
        for (let i = 0; i < 70; i++) console.log("b".repeat(1000000));
    </script>'))->consoleMessages();

    expect($messages[0]['message'])->toBe(str_repeat('a', 99999));
    expect(strlen(json_encode($messages)))->toBeLessThan(2.5 * 1024 * 1024);
});
