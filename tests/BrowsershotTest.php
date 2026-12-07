<?php

use Spatie\Browsershot\Browsershot;
use Spatie\Browsershot\ChromiumResult;
use Spatie\Browsershot\Exceptions\CouldNotTakeBrowsershot;
use Spatie\Browsershot\Exceptions\ElementNotFound;
use Spatie\Browsershot\Exceptions\FileUrlNotAllowed;
use Spatie\Browsershot\Exceptions\HtmlIsNotAllowedToContainFile;
use Spatie\Browsershot\Exceptions\RemoteConnectionException;
use Spatie\Browsershot\Exceptions\UnsuccessfulResponse;
use Spatie\Image\Enums\Fit;
use Spatie\TemporaryDirectory\TemporaryDirectory;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

beforeEach(function () {
    emptyTempDirectory();
});

it('can get the requests list', function () {
    $list = Browsershot::url(testUrl())
        ->triggeredRequests();

    expect($list)->toHaveCount(1);

    $this->assertEquals(
        [['url' => testUrl()]],
        $list
    );
});

it('can get the requests list even when interception options are active', function () {
    $list = Browsershot::url(testUrl())
        ->blockUrls([testUrl('favicon.ico')])
        ->triggeredRequests();

    expect($list)->not->toBeEmpty();

    $urls = array_column($list, 'url');
    expect($urls)->toContain(testUrl());
});

it('can get the redirect history', function () {
    $list = Browsershot::url(testUrl('redirect'))
        ->redirectHistory();

    $list = array_map(function ($item) {
        unset($item['headers']);

        return $item;
    }, $list);

    expect($list)->toHaveCount(2);
    expect($list)->each->toHaveKeys(['url', 'status', 'reason']);
});

it('will not allow a file url', function (string $url) {
    Browsershot::url($url);
})->throws(FileUrlNotAllowed::class)->with([
    'file://test',
    'File://test',
    'file:/test',
    'file:\test',
    'file:',
    'file:\\test',
    'view-source',
    'View-Source',
    'c://Users/Public/x.txt',
    'C://Users/Public/x.txt',
    '  d://data/x.txt',
]);

it('will not allow unsafe constructor urls', function (string $url) {
    new Browsershot($url);
})->throws(FileUrlNotAllowed::class)->with([
    'file:///etc/passwd',
    'FiLe:///etc/passwd',
    '    file:///etc/passwd',
    'file:/etc/passwd',
    'view-source:file:///etc/passwd',
    'VIEW-SOURCE:https://example.com',
    'c://Users/Public/x.txt',
    'not a valid url',
]);

it('preserves valid constructor urls and the empty default', function (string $url) {
    $command = (new Browsershot($url))->createScreenshotCommand('screenshot.png');

    expect($command['url'])->toBe($url);
    expect($command['options']['viewport'])->toBe(['width' => 800, 'height' => 600]);
})->with([
    '',
    'http://example.com/path?foo=bar',
    'https://example.com/path?foo=bar',
]);

it('will not allow a malformed file url with too many slashes', function () {
    Browsershot::url('file:///test');
})->throws(FileUrlNotAllowed::class);

it('will not allow a file url that has leading spaces', function () {
    Browsershot::url('    file://test');
})->throws(FileUrlNotAllowed::class);

it('will not allow html to contain view-source urls even when local files are allowed', function (string $html) {
    (new Browsershot)->allowLocalFileAccess()->setHtml($html);
})->throws(HtmlIsNotAllowedToContainFile::class)->with([
    '<iframe src="view-source:https://example.com">',
    '<iframe src="VIEW-SOURCE:https://example.com">',
    '<iframe src="&#118;iew-source:https://example.com">',
]);

it('will not allow a slightly malformed file url', function () {
    Browsershot::url('file:/test');
})->throws(FileUrlNotAllowed::class);

it('will not allow html to contain UNC paths', function (string $html) {
    Browsershot::html($html);
})->throws(HtmlIsNotAllowedToContainFile::class)->with([
    '<iframe src="\\\\localhost/etc/passwd">',
    '<iframe src="\\\\127.0.0.1/etc/passwd">',
    '<iframe src="\\\\0.0.0.0/etc/passwd">',
    '<iframe src="\\\\[::1]/etc/passwd">',
]);

it('will not allow html to contain protocol-relative urls to local addresses', function (string $html) {
    Browsershot::html($html);
})->throws(HtmlIsNotAllowedToContainFile::class)->with([
    '<iframe src="//localhost/etc/passwd">',
    '<iframe src="//127.0.0.1/etc/passwd">',
    '<iframe src="//127.1.2.3/etc/passwd">',
    '<iframe src="//0.0.0.0/etc/passwd">',
    '<iframe src="//[::1]/etc/passwd">',
]);

it('will allow html with legitimate protocol-relative urls', function () {
    $browsershot = Browsershot::html('<link href="//cdn.example.com/style.css">');

    expect($browsershot)->toBeInstanceOf(Browsershot::class);
});

it('will allow html with http urls to localhost', function (string $html) {
    $browsershot = Browsershot::html($html);

    expect($browsershot)->toBeInstanceOf(Browsershot::class);
})->with([
    '<script type="module" src="http://[::1]:5173/@vite/client"></script>',
    '<link rel="stylesheet" href="http://localhost:5173/resources/css/app.css">',
    '<script type="module" src="http://127.0.0.1:5173/resources/js/app.js"></script>',
    '<script type="module" src="https://localhost:5173/@vite/client"></script>',
]);

it('will allow html containing backslashes in css', function (string $html) {
    $browsershot = Browsershot::html($html);

    expect($browsershot)->toBeInstanceOf(Browsershot::class);
})->with([
    '<style>.hover\:flex { display: flex; }</style>',
    '<style>.md\:grid-cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }</style>',
    '<style>.content::before { content: "\25B6"; }</style>',
]);

it('no redirects - will not follow redirects', function () {
    $targetPath = __DIR__.'/temp/redirect_fail.pdf';

    Browsershot::url(testUrl('redirect'))
        ->disableRedirects()
        ->save($targetPath);

    expect($targetPath)->not->toBeFile();
})->throws(ProcessFailedException::class);

it('no redirects - will still render direct 200 OKs', function () {
    $targetPath = __DIR__.'/temp/redirect_success.pdf';

    Browsershot::url(testUrl())
        ->disableRedirects()
        ->save($targetPath);

    expect($targetPath)->toBeFile();
});

it('can take a high density screenshot', function () {
    $targetPath = __DIR__.'/temp/testScreenshot.png';

    Browsershot::url(testUrl())
        ->deviceScaleFactor(2)
        ->save($targetPath);

    expect($targetPath)->toBeFile();
});

it('cannot save without an extension', function () {
    $this->expectException(CouldNotTakeBrowsershot::class);

    $targetPath = __DIR__.'/temp/testScreenshot';

    Browsershot::url(testUrl())
        ->save($targetPath);
});

it('throws an exception if the selector does not match any elements', function () {
    $this->expectException(ElementNotFound::class);
    $targetPath = __DIR__.'/temp/nodeScreenshot.png';

    Browsershot::url(testUrl())
        ->select('not-a-valid-selector')
        ->save($targetPath);
});

it('can handle a permissions error', function () {
    $targetPath = '/cantWriteThisPdf.png';

    $this->expectException(ProcessFailedException::class);

    Browsershot::url(testUrl())
        ->save($targetPath);
});

it('can set another node binary', function () {
    $this->expectException(ProcessFailedException::class);

    $targetPath = __DIR__.'/temp/testScreenshot.png';

    Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/../browser.js')
        ->save($targetPath);
});

it('can set node environment variables and still works', function () {
    $targetPath = __DIR__.'/temp/testScreenshot.png';

    Browsershot::html('Foo')
        ->setNodeEnv(['NODE_ENV' => 'production'])
        ->save($targetPath);

    expect($targetPath)->toBeFile();
});

it('can set another chrome executable path', function () {
    $this->expectException(ProcessFailedException::class);

    $targetPath = __DIR__.'/temp/testScreenshot.png';

    Browsershot::html('Foo')
        ->setChromePath('non-existant/bin/wich/causes/an/exception')
        ->save($targetPath);
});

it('can set another bin path', function () {
    $this->expectException(ProcessFailedException::class);

    $targetPath = __DIR__.'/temp/testScreenshot.png';

    Browsershot::html('Foo')
        ->setBinPath('non-existant/bin/wich/causes/an/exception')
        ->save($targetPath);
});

it('can set the include path and still works', function () {
    $targetPath = __DIR__.'/temp/testScreenshot.png';

    Browsershot::html('Foo')
        ->setIncludePath('$PATH:/usr/local/bin:/mypath')
        ->save($targetPath);

    expect($targetPath)->toBeFile();
});

it('can run without sandbox', function () {
    $command = Browsershot::url('https://example.com')
        ->noSandbox()
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [
                '--no-sandbox',
            ],
            'type' => 'png',
        ],
    ], $command);
});

it('can dismiss dialogs', function () {
    $command = Browsershot::url('https://example.com')
        ->dismissDialogs()
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'dismissDialogs' => true,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can disable javascript', function () {
    $command = Browsershot::url('https://example.com')
        ->disableJavascript()
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'disableJavascript' => true,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can disable images', function () {
    $command = Browsershot::url('https://example.com')
        ->disableImages()
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'disableImages' => true,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can disable capture urls', function () {
    $command = Browsershot::url('https://example.com')
        ->disableCaptureURLS()
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'disableCaptureURLS' => true,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can block urls', function () {
    $command = Browsershot::url('https://example.com')
        ->blockUrls([
            'example.com/cm-notify?pi=outbrain',
            'sync.outbrain.com/cookie-sync?p=bidswitch',
        ])
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'blockUrls' => [
                'example.com/cm-notify?pi=outbrain',
                'sync.outbrain.com/cookie-sync?p=bidswitch',
            ],
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can block domains', function () {
    $command = Browsershot::url('https://example.com')
        ->blockDomains([
            'googletagmanager.com',
            'google-analytics.com',
        ])
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'blockDomains' => [
                'googletagmanager.com',
                'google-analytics.com',
            ],
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can ignore https errors', function () {
    $command = Browsershot::url('https://example.com')
        ->ignoreHttpsErrors()
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'acceptInsecureCerts' => true,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can use a proxy server', function () {
    $command = Browsershot::url('https://example.com')
        ->setProxyServer('1.2.3.4:8080')
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => ['--proxy-server=1.2.3.4:8080'],
            'type' => 'png',
        ],
    ], $command);
});

it('can set arbitrary options', function () {
    $command = Browsershot::url('https://example.com')
        ->setOption('foo.bar', 100)
        ->setOption('foo.bar', 150)
        ->setOption('foo.baz', 200)
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'foo' => [
                'bar' => 150,
                'baz' => 200,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can get the output of a pdf', function () {
    $output = Browsershot::url(testUrl())
        ->pdf();

    $finfo = finfo_open();

    $mimeType = finfo_buffer($finfo, $output, FILEINFO_MIME_TYPE);

    expect('application/pdf')->toEqual($mimeType);
});

it('can wait until network idle', function () {
    $command = Browsershot::url('https://example.com')
        ->waitUntilNetworkIdle()
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'waitUntil' => 'networkidle0',
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);

    $command = Browsershot::url('https://example.com')
        ->waitUntilNetworkIdle($strict = false)
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'waitUntil' => 'networkidle2',
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can send extra http headers', function () {
    $command = Browsershot::url('https://example.com')
        ->setExtraHttpHeaders(['extra-http-header' => 'extra-http-header'])
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'extraHTTPHeaders' => ['extra-http-header' => 'extra-http-header'],
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can send extra navigation http headers', function () {
    $command = Browsershot::url('https://example.com')
        ->setExtraNavigationHttpHeaders(['extra-http-header' => 'extra-http-header'])
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'extraNavigationHTTPHeaders' => ['extra-http-header' => 'extra-http-header'],
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can authenticate', function () {
    $command = Browsershot::url('https://example.com')
        ->authenticate('username1', 'password1')
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'authentication' => ['username' => 'username1', 'password' => 'password1'],
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can send cookies', function () {
    $command = Browsershot::url('https://example.com')
        ->useCookies(['theme' => 'light', 'sessionToken' => 'abc123'])
        ->useCookies(['theme' => 'dark'], 'ui.example.com')
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'cookies' => [
                [
                    'name' => 'theme',
                    'value' => 'light',
                    'domain' => 'example.com',
                ],
                [
                    'name' => 'sessionToken',
                    'value' => 'abc123',
                    'domain' => 'example.com',
                ],
                [
                    'name' => 'theme',
                    'value' => 'dark',
                    'domain' => 'ui.example.com',
                ],
            ],
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can send post request', function () {
    $command = Browsershot::url('https://example.com')
        ->post(['foo' => 'bar'])
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'postParams' => ['foo' => 'bar'],
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can process post request', function () {
    $html = Browsershot::url(testUrl('post'))
        ->post(['foo' => 'bar'])
        ->bodyHtml();

    expect($html)->toContain('"foo": "bar"');
});

it('can click on the page', function () {
    $command = Browsershot::url('https://example.com')
        ->click('#selector1')
        ->click('#selector2', 'right', 2, 1)
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'clicks' => [
                [
                    'selector' => '#selector1',
                    'button' => 'left',
                    'clickCount' => 1,
                    'delay' => 0,
                ],
                [
                    'selector' => '#selector2',
                    'button' => 'right',
                    'clickCount' => 2,
                    'delay' => 1,
                ],
            ],
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can evaluate page', function () {
    $result = Browsershot::url(testUrl())
        ->evaluate('1 + 1');

    expect($result)->toEqual('2');
});

it('can evaluate script on new document before page loads', function () {
    $result = Browsershot::url(testUrl())
        ->evaluateOnNewDocument('window.__injected = 42')
        ->evaluate('window.__injected');

    expect($result)->toEqual('42');
});

it('can set evaluateOnNewDocument option', function () {
    $command = Browsershot::url('https://example.com')
        ->evaluateOnNewDocument('() => { window.__testVar = true; }')
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
            'evaluateOnNewDocument' => '() => { window.__testVar = true; }',
        ],
    ], $command);
});

it('can add a timeout to puppeteer', function () {
    $command = Browsershot::url('https://example.com')
        ->timeout(123)
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'timeout' => 123000,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can add a wait for function to puppeteer', function () {
    $command = Browsershot::url('https://example.com')
        ->waitForFunction('window.innerWidth < 100')
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'function' => 'window.innerWidth < 100',
            'functionPolling' => 'raf',
            'functionTimeout' => 0,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can add a wait for selector', function () {
    $command = Browsershot::url('https://example.com')
        ->waitForSelector('.wait_for_me')
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'waitForSelector' => '.wait_for_me',
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can add a wait for selector and provide options', function () {
    $command = Browsershot::url('https://example.com')
        ->waitForSelector('.wait_for_me', ['visibile' => true])
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'waitForSelector' => '.wait_for_me',
            'waitForSelectorOptions' => ['visibile' => true],
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can input form fields and post and get the body html', function () {
    $delay = 2000;

    $command = Browsershot::url('http://example.com')
        ->type('#selector1', 'Hello, is it me you are looking for?')
        ->click('#selector2')
        ->setDelay($delay)
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'http://example.com',
        'action' => 'screenshot',
        'options' => [
            'clicks' => [
                [
                    'selector' => '#selector2',
                    'button' => 'left',
                    'clickCount' => 1,
                    'delay' => 0,
                ],
            ],
            'types' => [
                [
                    'selector' => '#selector1',
                    'text' => 'Hello, is it me you are looking for?',
                    'delay' => 0,
                ],
            ],
            'delay' => 2000,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can input form fields and post to ssl and get the body html', function () {
    $delay = 2000;

    $command = Browsershot::url('https://example.com')
        ->type('#selector1', 'Hello, is it me you are looking for?')
        ->click('#selector2')
        ->setDelay($delay)
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'clicks' => [
                [
                    'selector' => '#selector2',
                    'button' => 'left',
                    'clickCount' => 1,
                    'delay' => 0,
                ],
            ],
            'types' => [
                [
                    'selector' => '#selector1',
                    'text' => 'Hello, is it me you are looking for?',
                    'delay' => 0,
                ],
            ],
            'delay' => 2000,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('can change select fields and post and get the body html', function () {
    $delay = 2000;

    $command = Browsershot::url('http://example.com')
        ->selectOption('#selector1', 'option_one')
        ->click('#selector2')
        ->setDelay($delay)
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'http://example.com',
        'action' => 'screenshot',
        'options' => [
            'clicks' => [
                [
                    'selector' => '#selector2',
                    'button' => 'left',
                    'clickCount' => 1,
                    'delay' => 0,
                ],
            ],
            'selects' => [
                [
                    'selector' => '#selector1',
                    'value' => 'option_one',
                ],
            ],
            'delay' => 2000,
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
        ],
    ], $command);
});

it('will auto prefix chromium arguments', function () {
    $command = Browsershot::url('https://example.com')
        ->addChromiumArguments(['please-autoprefix-me'])
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [
                '--please-autoprefix-me',
            ],
            'type' => 'png',
        ],
    ], $command);
});

it('will allow many chromium arguments', function () {
    $command = Browsershot::url('https://example.com')
        ->addChromiumArguments([
            'my-custom-arg',
            'another-argument' => 'some-value',
            'yet-another-arg' => 'foo',
        ])
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [
                '--my-custom-arg',
                '--another-argument=some-value',
                '--yet-another-arg=foo',
            ],
            'type' => 'png',
        ],
    ], $command);
});

it('will set user data dir arg flag', function () {
    $dataDir = __DIR__.'/temp/session';
    $command = Browsershot::url('https://example.com')
        ->userDataDir($dataDir)
        ->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [
                "--user-data-dir={$dataDir}",
            ],
            'type' => 'png',
        ],
    ], $command);
});

it('will allow passing environment variables', function () {
    $instance = Browsershot::url('https://example.com')
        ->setEnvironmentOptions([
            'TZ' => 'Pacific/Auckland',
        ]);

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
            'env' => [
                'TZ' => 'Pacific/Auckland',
            ],
        ],
    ], $instance->createScreenshotCommand('screenshot.png'));
});

it('removes temporary files and rethrows when the browser call fails', function (Closure $call, string $exception) {
    $temporaryDirectory = (new TemporaryDirectory)->create();
    $tempPath = $temporaryDirectory->path();

    try {
        expect(fn () => $call(Browsershot::html('<h1>Hello</h1>')->setCustomTempPath($tempPath)->writeOptionsToFile()))->toThrow($exception);

        expect(glob("{$tempPath}/*"))->toBeEmpty();
    } finally {
        $temporaryDirectory->delete();
    }
})->with([
    'element not found' => [fn (Browsershot $browsershot) => $browsershot->select('#missing')->bodyHtml(), ElementNotFound::class],
    'process timeout' => [fn (Browsershot $browsershot) => $browsershot->writeOptionsToFile()->setDelay(5000)->timeout(1)->bodyHtml(), ProcessTimedOutException::class],
    'chrome fails to start' => [fn (Browsershot $browsershot) => $browsershot->setChromePath('/nonexistent/chrome')->bodyHtml(), ProcessFailedException::class],
    'invalid process timeout' => [fn (Browsershot $browsershot) => $browsershot->timeout(-1)->bodyHtml(), InvalidArgumentException::class],
    'manipulated screenshot fails' => [fn (Browsershot $browsershot) => $browsershot->fit(Fit::Fill, 200, 200)->setChromePath('/nonexistent/chrome')->screenshot(), ProcessFailedException::class],
]);

it('cleans temporary files without deleting other files and can be reused after failure', function () {
    $temporaryDirectory = (new TemporaryDirectory)->create();
    $tempPath = $temporaryDirectory->path();
    file_put_contents($temporaryDirectory->path('keep.txt'), 'keep');

    try {
        $browsershot = Browsershot::html('<h1>Hello</h1>')->setCustomTempPath($tempPath)->writeOptionsToFile()->select('#missing');

        expect(fn () => $browsershot->bodyHtml())->toThrow(ElementNotFound::class);
        expect($browsershot->select('h1')->bodyHtml())->toContain('<h1>Hello</h1>');
        expect($browsershot->bodyHtml())->toContain('<h1>Hello</h1>');
        expect(glob("{$tempPath}/*"))->toBe([$temporaryDirectory->path('keep.txt')]);
        expect(file_get_contents($temporaryDirectory->path('keep.txt')))->toBe('keep');
    } finally {
        $temporaryDirectory->delete();
    }
});

it('can throw an error when response is unsuccessful', function () {
    $url = testUrl('missing');

    $this->expectException(UnsuccessfulResponse::class);
    $this->expectExceptionMessage("The given url `{$url}` responds with code 404");

    $targetPath = __DIR__.'/temp/notExists.pdf';

    Browsershot::url($url)
        ->preventUnsuccessfulResponse()
        ->save($targetPath);

    $this->assertFileDoesNotExist($targetPath);
});

it('will allow passing a content url', function () {
    $instance = Browsershot::html('<h1>Hello world!!</h1>')
        ->setContentUrl('https://example.com');

    $response = $instance->createScreenshotCommand('screenshot.png');

    $responseUrl = $response['url'];
    unset($response['url']);

    $this->assertEquals([
        'action' => 'screenshot',
        'options' => [
            'path' => 'screenshot.png',
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
            'args' => [],
            'type' => 'png',
            'displayHeaderFooter' => false,
            'contentUrl' => 'https://example.com',
            'blockLocalFileAccess' => true,
        ],
    ], $response);

    $this->assertStringContainsString('file://', $responseUrl);
});

it('can get the console messages', function () {
    $consoleMessages = Browsershot::url(testUrl('broken-image'))->consoleMessages();

    expect($consoleMessages)->toBeArray()
        ->and($consoleMessages[0]['type'])->toBeString()
        ->and($consoleMessages[0]['message'])->toBeString()
        ->and($consoleMessages[0]['location']['url'])->toBeString();
});

it('can get the failed requests', function () {
    $failedRequests = Browsershot::url(testUrl('broken-image'))->failedRequests();

    expect($failedRequests)->toBeArray()
        ->and($failedRequests[0]['status'])->toBe(404)
        ->and($failedRequests[0]['url'])->toBe(testUrl('missing.jpg'));
});

it('can set the custom temp path', function () {
    $output = Browsershot::url(testUrl())
        ->setCustomTempPath(__DIR__.'/temp/')
        ->pdf();

    $finfo = finfo_open();

    $mimeType = finfo_buffer($finfo, $output, FILEINFO_MIME_TYPE);

    expect('application/pdf')->toEqual($mimeType);
});

it('should set the new headless flag when using the new method', function () {
    $command = Browsershot::url('https://example.com')->newHeadless()->createScreenshotCommand('screenshot.png');

    $this->assertEquals([
        'url' => 'https://example.com',
        'action' => 'screenshot',
        'options' => [
            'newHeadless' => true,
            'type' => 'png',
            'path' => 'screenshot.png',
            'args' => [],
            'viewport' => [
                'width' => 800,
                'height' => 600,
            ],
        ],
    ], $command);
});

it('can get the body html and full output data', function () {
    $instance = Browsershot::url(testUrl());
    $html = $instance->bodyHtml();

    expect($html)->toContain($expectedContent = '<h1>Example Domain</h1>');

    $output = $instance->getOutput();

    expect($output)->not()->toBeNull();
    expect($output)->toBeInstanceOf(ChromiumResult::class);
    expect($output->getResult())->toContain($expectedContent);
    expect($output->getConsoleMessages())->toBe([]);
    expect($output->getRequestsList())->toMatchArray([[
        'url' => testUrl(),
    ]]);
    expect($output->getFailedRequests())->toBe([]);
    expect($output->getPageErrors())->toBe([]);
});

it('can handle a permissions error with full output', function () {
    $targetPath = '/cantWriteThisPdf.png';

    $this->expectException(ProcessFailedException::class);

    $instance = Browsershot::url(testUrl());

    try {
        $instance->save($targetPath);
    } catch (Throwable $th) {
        $output = $instance->getOutput();

        expect($output)->not()->toBeNull();
        expect($output)->toBeInstanceOf(ChromiumResult::class);
        expect($output->getException())->not()->toBeEmpty();
        expect($output->getRequestsList())->toMatchArray([[
            'url' => testUrl(),
        ]]);
        expect($output->getFailedRequests())->toBe([]);
        expect($output->getPageErrors())->toBe([]);

        throw $th;
    }
});

it('should be able to fetch page errors with pageErrors method', function () {
    $errors = Browsershot::html('<!DOCTYPE html>
    <html lang="en">
      <body>
        <script type="text/javascript">
            throw "this is not right!";
        </script>
      </body>
    </html>')->pageErrors();

    expect($errors)->toBeArray();
    expect(count($errors))->toBe(1);
    expect($errors[0]['name'])->toBeString();
    expect($errors[0]['message'])->toBeString();
});

it('should be able to fetch page errors with pageErrors method when the page throws null', function () {
    $errors = Browsershot::html('<!DOCTYPE html>
    <html lang="en">
      <body>
        <script type="text/javascript">
            throw null;
        </script>
      </body>
    </html>')->pageErrors();

    expect($errors)->toBeArray();
    expect(count($errors))->toBe(1);
    expect($errors[0]['name'])->toBeString();
    expect($errors[0]['message'])->toBeString();
});

it('will apply manipulations when taking screenshots', function () {
    $screenShot = Browsershot::url(testUrl())
        ->windowSize(1920, 1080)
        ->fit(Fit::Fill, 200, 200)
        ->screenshot();

    $targetPath = __DIR__.'/temp/testScreenshot.png';

    file_put_contents($targetPath, $screenShot);

    expect($targetPath)->toBeFile();
    expect(getimagesize($targetPath)[0])->toEqual(200);
    expect(getimagesize($targetPath)[1])->toEqual(200);
});

it('throws on remote connection error', function () {
    $port = parse_url(testUrl(), PHP_URL_PORT);

    expect(fn () => Browsershot::url(testUrl())
        ->setRemoteInstance('127.0.0.1', $port)
        ->throwOnRemoteConnectionError()
        ->pdf())
        ->toThrow(RemoteConnectionException::class, "Failed to connect to remote browser instance: `Error: Failed to fetch browser webSocket URL from http://127.0.0.1:{$port}/json/version: HTTP Not Found`");
});

it('passes the node environment variables to the node process', function (string $expected) {
    $value = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/print-env.cjs')
        ->setNodeEnv(['BROWSERSHOT_TEST_VAR' => $expected])
        ->setOption('envName', 'BROWSERSHOT_TEST_VAR')
        ->bodyHtml();

    expect($value)->toBe($expected);
})->with(['some value', 'spaces & "quotes" = value'])->group('node-environment');

it('passes the node module path to the node process', function () {
    $value = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/print-env.cjs')
        ->setNodeModulePath('/path/to/node_modules')
        ->setOption('envName', 'NODE_PATH')
        ->bodyHtml();

    expect($value)->toBe('/path/to/node_modules');
})->group('node-environment');

it('lets the node environment override the node module path', function () {
    $value = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/print-env.cjs')
        ->setNodeModulePath('/path/to/node_modules')
        ->setNodeEnv(['NODE_PATH' => '/custom/node_modules'])
        ->setOption('envName', 'NODE_PATH')
        ->bodyHtml();

    expect($value)->toBe('/custom/node_modules');
})->group('node-environment');

it('preserves the inherited environment when setting the node environment', function () {
    $original = getenv('BROWSERSHOT_INHERITED_VAR');
    $originalServer = $_SERVER;
    putenv('BROWSERSHOT_INHERITED_VAR=inherited value');
    $_SERVER['BROWSERSHOT_INHERITED_VAR'] = 'inherited value';

    try {
        $value = Browsershot::html('Foo')
            ->setBinPath(__DIR__.'/fixtures/print-env.cjs')
            ->setNodeModulePath('/path/to/node_modules')
            ->setNodeEnv(['BROWSERSHOT_TEST_VAR' => 'custom value'])
            ->setOption('envName', 'BROWSERSHOT_INHERITED_VAR')
            ->bodyHtml();

        expect($value)->toBe('inherited value');
    } finally {
        putenv($original === false ? 'BROWSERSHOT_INHERITED_VAR' : "BROWSERSHOT_INHERITED_VAR={$original}");
        $_SERVER = $originalServer;
    }
})->group('node-environment');

it('lets the browser environment options override the inherited environment', function () {
    $value = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/launch-env.cjs')
        ->setNodeEnv(['BROWSERSHOT_TEST_VAR' => 'inherited value'])
        ->setEnvironmentOptions(['BROWSERSHOT_TEST_VAR' => 'browser value'])
        ->setOption('envName', 'BROWSERSHOT_TEST_VAR')
        ->bodyHtml();

    expect($value)->toBe('browser value');
})->group('node-environment');

it('preserves inherited browser variables with and without environment options', function (array $options) {
    $value = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/launch-env.cjs')
        ->setNodeEnv(['BROWSERSHOT_INHERITED_VAR' => 'inherited value'])
        ->setEnvironmentOptions($options)
        ->setOption('envName', 'BROWSERSHOT_INHERITED_VAR')
        ->bodyHtml();

    expect($value)->toBe('inherited value');
})->with([
    'empty options' => [[]],
    'custom options' => [['BROWSERSHOT_TEST_VAR' => 'browser value']],
])->group('node-environment');

it('preserves case-sensitive inherited browser variables outside windows', function () {
    $value = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/launch-env.cjs')
        ->setNodeEnv(['BROWSERSHOT_TEST_VAR' => 'inherited value'])
        ->setEnvironmentOptions(['browsershot_test_var' => 'browser value'])
        ->setOption('envName', 'BROWSERSHOT_TEST_VAR')
        ->bodyHtml();

    expect($value)->toBe('inherited value');
})->skip(PHP_OS_FAMILY === 'Windows', 'Environment variable names are case-insensitive on Windows')->group('node-environment');

it('lets the browser environment options override an inherited variable of another case on windows', function () {
    $value = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/launch-env.cjs')
        ->setNodeEnv(['BROWSERSHOT_TEST_VAR' => 'inherited value'])
        ->setEnvironmentOptions(['browsershot_test_var' => 'browser value'])
        ->setOption('envName', 'BROWSERSHOT_TEST_VAR')
        ->bodyHtml();

    expect($value)->toBe('browser value');
})->skip(PHP_OS_FAMILY !== 'Windows', 'Environment variable names are case-sensitive outside Windows')->group('node-environment');

it('lets browser PATH override inherited Path on windows', function () {
    $value = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/launch-env.cjs')
        ->setNodeEnv(['Path' => getenv('PATH')])
        ->setEnvironmentOptions(['PATH' => 'C:\\browsershot-browser'])
        ->setOption('envName', 'Path')
        ->bodyHtml();

    expect($value)->toBe('C:\\browsershot-browser');
})->skip(PHP_OS_FAMILY !== 'Windows', 'Environment variable names are case-sensitive outside Windows')->group('node-environment');

it('preserves SystemRoot in the browser environment on windows', function () {
    $value = Browsershot::html('Foo')
        ->setBinPath(__DIR__.'/fixtures/launch-env.cjs')
        ->setEnvironmentOptions(['BROWSERSHOT_TEST_VAR' => 'browser value'])
        ->setOption('envName', 'SystemRoot')
        ->bodyHtml();

    expect($value)->not->toBeEmpty()->toBe(getenv('SystemRoot'));
})->skip(PHP_OS_FAMILY !== 'Windows', 'SystemRoot is a Windows environment variable')->group('node-environment');

it('can launch the browser with and without environment options', function (array $options) {
    $value = Browsershot::html('<p>Browser environment works</p>')
        ->noSandbox()
        ->setEnvironmentOptions($options)
        ->bodyHtml();

    expect($value)->toContain('<p>Browser environment works</p>');
})->with([
    'empty options' => [[]],
    'custom options' => [['BROWSERSHOT_TEST_VAR' => 'browser value']],
])->group('node-environment');

it('adds the node environment to the windows process environment', function () {
    $browsershot = new class extends Browsershot
    {
        public function windowsEnv(): array
        {
            return $this->getWindowsEnv();
        }
    };

    $env = $browsershot
        ->setNodeModulePath('/path/to/node_modules')
        ->setNodeEnv(['PATH' => 'C:\custom', 'NODE_ENV' => 'production'])
        ->windowsEnv();

    expect($env)
        ->not->toHaveKey('Path')
        ->toHaveKey('PATH', 'C:\custom')
        ->toHaveKey('NODE_PATH', '/path/to/node_modules')
        ->toHaveKey('NODE_ENV', 'production');
})->group('node-environment');
