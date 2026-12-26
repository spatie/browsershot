<?php

namespace Spatie\Browsershot;

use Spatie\Browsershot\Enums\Polling;
use Spatie\Browsershot\Exceptions\CouldNotTakeBrowsershot;
use Spatie\Browsershot\Exceptions\ElementNotFound;
use Spatie\Browsershot\Exceptions\FileDoesNotExistException;
use Spatie\Browsershot\Exceptions\FileUrlNotAllowed;
use Spatie\Browsershot\Exceptions\HtmlIsNotAllowedToContainFile;
use Spatie\Browsershot\Exceptions\RemoteConnectionException;
use Spatie\Browsershot\Exceptions\UnsuccessfulResponse;
use Spatie\Image\Image;
use Spatie\TemporaryDirectory\TemporaryDirectory;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/** @mixin Image */
class Browsershot
{
    protected ?string $nodeBinary = null;

    protected ?string $npmBinary = null;

    protected ?string $nodeModulePath = null;

    protected string $includePath = '$PATH:/usr/local/bin:/opt/homebrew/bin';

    protected ?string $binPath = null;

    protected string $html = '';

    protected bool $noSandbox = false;

    protected string $proxyServer = '';

    protected bool $showBackground = false;

    protected bool $showScreenshotBackground = true;

    protected ?float $scale = null;

    protected string $screenshotType = 'png';

    protected ?int $screenshotQuality = null;

    protected bool $taggedPdf = false;

    protected ?TemporaryDirectory $temporaryHtmlDirectory = null;

    protected int $timeout = 60;

    protected bool $transparentBackground = false;

    protected string $url = '';

    protected array $postParams = [];

    protected array $additionalOptions = [];

    protected ?TemporaryDirectory $temporaryOptionsDirectory = null;

    protected string $tempPath = '';

    protected bool $writeOptionsToFile = false;

    protected array $chromiumArguments = [];

    protected ?ChromiumResult $chromiumResult = null;

    protected ImageManipulations $imageManipulations;

    protected array $unsafeProtocols = [
        'file:',
        'file:/',
        'file://',
        'file:\\',
        'file:\\\\',
        'view-source',
    ];

    /** @var array<string,string> */
    protected array $nodeEnvVars = [];

    public static function url(string $url): static
    {
        return (new static)->setUrl($url);
    }

    public static function html(string $html): static
    {
        return (new static)->setHtml($html);
    }

    public static function htmlFromFilePath(string $filePath): static
    {
        return (new static)->setHtmlFromFilePath($filePath);
    }

    public function __construct(string $url = '', bool $deviceEmulate = false)
    {
        if ($url !== '') {
            $this->setUrl($url);
        }

        if (! $deviceEmulate) {
            $this->windowSize(800, 600);
        }

        $this->imageManipulations = new ImageManipulations;
    }

    public function setNodeBinary(string $nodeBinary): static
    {
        $this->nodeBinary = $nodeBinary;

        return $this;
    }

    public function setNpmBinary(string $npmBinary): static
    {
        $this->npmBinary = $npmBinary;

        return $this;
    }

    public function setIncludePath(string $includePath): static
    {
        $this->includePath = $includePath;

        return $this;
    }

    public function setBinPath(string $binPath): static
    {
        $this->binPath = $binPath;

        return $this;
    }

    public function setNodeModulePath(string $nodeModulePath): static
    {
        $this->nodeModulePath = $nodeModulePath;

        return $this;
    }

    public function setChromePath(string $executablePath): static
    {
        $this->setOption('executablePath', $executablePath);

        return $this;
    }

    public function setCustomTempPath(string $tempPath): static
    {
        $this->tempPath = $tempPath;

        return $this;
    }

    public function post(array $postParams = []): static
    {
        $this->postParams = $postParams;

        return $this;
    }

    public function useCookies(array $cookies, ?string $domain = null): static
    {
        if (! count($cookies)) {
            return $this;
        }

        if (is_null($domain)) {
            $domain = parse_url($this->url)['host'];
        }

        $cookies = array_map(function ($value, $name) use ($domain) {
            return compact('name', 'value', 'domain');
        }, $cookies, array_keys($cookies));

        if (isset($this->additionalOptions['cookies'])) {
            $cookies = array_merge($this->additionalOptions['cookies'], $cookies);
        }

        $this->setOption('cookies', $cookies);

        return $this;
    }

    public function setExtraHttpHeaders(array $extraHTTPHeaders): static
    {
        $this->setOption('extraHTTPHeaders', $extraHTTPHeaders);

        return $this;
    }

    public function setExtraNavigationHttpHeaders(array $extraNavigationHTTPHeaders): static
    {
        $this->setOption('extraNavigationHTTPHeaders', $extraNavigationHTTPHeaders);

        return $this;
    }

    public function setNodeEnv(array $envVars): static
    {
        $this->nodeEnvVars = $envVars;

        return $this;
    }

    public function authenticate(string $username, string $password): static
    {
        $this->setOption('authentication', compact('username', 'password'));

        return $this;
    }

    public function click(string $selector, string $button = 'left', int $clickCount = 1, int $delay = 0): static
    {
        $clicks = $this->additionalOptions['clicks'] ?? [];

        $clicks[] = compact('selector', 'button', 'clickCount', 'delay');

        $this->setOption('clicks', $clicks);

        return $this;
    }

    public function locatorClick(string $selector, string $button = 'left', int $clickCount = 1, int $delay = 0): static
    {
        $locatorClicks = $this->additionalOptions['locatorClicks'] ?? [];

        $locatorClicks[] = compact('selector', 'button', 'clickCount', 'delay');

        $this->setOption('locatorClicks', $locatorClicks);

        return $this;
    }

    public function selectOption(string $selector, string $value = ''): static
    {
        $dropdownSelects = $this->additionalOptions['selects'] ?? [];

        $dropdownSelects[] = compact('selector', 'value');

        $this->setOption('selects', $dropdownSelects);

        return $this;
    }

    public function type(string $selector, string $text = '', int $delay = 0): static
    {
        $types = $this->additionalOptions['types'] ?? [];

        $types[] = compact('selector', 'text', 'delay');

        $this->setOption('types', $types);

        return $this;
    }

    public function waitUntilNetworkIdle(bool $strict = true): static
    {
        $this->setOption('waitUntil', $strict ? 'networkidle0' : 'networkidle2');

        return $this;
    }

    public function waitForFunction(string $function, ?Polling $polling = null, int $timeout = 0): static
    {
        $polling ??= Polling::RequestAnimationFrame;

        $this->setOption('functionPolling', $polling->value);
        $this->setOption('functionTimeout', $timeout);

        return $this->setOption('function', $function);
    }

    public function waitForSelector(string $selector, array $options = []): static
    {
        $this->setOption('waitForSelector', $selector);

        if (! empty($options)) {
            $this->setOption('waitForSelectorOptions', $options);
        }

        return $this;
    }

    public function evaluateOnNewDocument(string $pageFunction): static
    {
        return $this->setOption('evaluateOnNewDocument', $pageFunction);
    }

    public function setUrl(string $url): static
    {
        $url = trim($url);

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw FileUrlNotAllowed::urlCannotBeParsed($url);
        }

        foreach ($this->unsafeProtocols as $unsupportedProtocol) {
            if (str_starts_with(strtolower($url), $unsupportedProtocol)) {
                throw FileUrlNotAllowed::make();
            }
        }

        // Chrome on Windows treats a one-letter scheme such as `c://` as a drive letter.
        if (preg_match('/^[a-z][:|]/i', $url)) {
            throw FileUrlNotAllowed::make();
        }

        $this->url = $url;
        $this->html = '';

        return $this;
    }

    public function setHtmlFromFilePath(string $filePath): static
    {

        if (! file_exists($filePath)) {
            throw FileDoesNotExistException::make($filePath);
        }

        $this->url = 'file://'.$filePath;
        $this->html = '';

        return $this;
    }

    public function setProxyServer(string $proxyServer): static
    {
        $this->proxyServer = $proxyServer;

        return $this;
    }

    public function setHtml(string $html): static
    {
        $decodedHtml = html_entity_decode($html, ENT_QUOTES | ENT_HTML5);

        foreach ([$html, $decodedHtml] as $content) {
            if (str_contains(strtolower($content), 'view-source')) {
                throw HtmlIsNotAllowedToContainFile::make();
            }

            if (preg_match('#(?<!:)//\s*(localhost[/:\s]|127\.|0\.0\.0\.0[/:\s]|\[::1][/:\s]|::1[/:\s])#i', $content)) {
                throw HtmlIsNotAllowedToContainFile::make();
            }

            if (preg_match('#\\\\\\\\\s*(localhost[/\\\\\s]|127\.|0\.0\.0\.0[/\\\\\s]|\[::1][/\\\\\s]|::1[/\\\\\s])#i', $content)) {
                throw HtmlIsNotAllowedToContainFile::make();
            }
        }

        $this->html = $html;
        $this->url = '';

        $this->hideBrowserHeaderAndFooter();

        return $this;
    }

    public function allowLocalFileAccess(bool $allow = true): static
    {
        return $this->setOption('allowLocalFileAccess', $allow);
    }

    public function clip(int $x, int $y, int $width, int $height): static
    {
        return $this->setOption('clip', compact('x', 'y', 'width', 'height'));
    }

    public function preventUnsuccessfulResponse(bool $preventUnsuccessfulResponse = true): static
    {
        return $this->setOption('preventUnsuccessfulResponse', $preventUnsuccessfulResponse);
    }

    public function select($selector, $index = 0): static
    {
        $this->selectorIndex($index);

        return $this->setOption('selector', $selector);
    }

    public function selectorIndex(int $index): static
    {
        return $this->setOption('selectorIndex', $index);
    }

    public function showBrowserHeaderAndFooter(): static
    {
        return $this->setOption('displayHeaderFooter', true);
    }

    public function hideBrowserHeaderAndFooter(): static
    {
        return $this->setOption('displayHeaderFooter', false);
    }

    public function hideHeader(): static
    {
        return $this->headerHtml('<p></p>');
    }

    public function hideFooter(): static
    {
        return $this->footerHtml('<p></p>');
    }

    public function headerHtml(string $html): static
    {
        return $this->setOption('headerTemplate', $html);
    }

    public function footerHtml(string $html): static
    {
        return $this->setOption('footerTemplate', $html);
    }

    public function deviceScaleFactor(int $deviceScaleFactor): static
    {
        // Google Chrome currently supports values of 1, 2, and 3.
        return $this->setOption('viewport.deviceScaleFactor', max(1, min(3, $deviceScaleFactor)));
    }

    public function fullPage(): static
    {
        return $this->setOption('fullPage', true);
    }

    public function showBackground(): static
    {
        $this->showBackground = true;
        $this->showScreenshotBackground = true;

        return $this;
    }

    public function hideBackground(): static
    {
        $this->showBackground = false;
        $this->showScreenshotBackground = false;

        return $this;
    }

    public function transparentBackground(): static
    {
        $this->transparentBackground = true;

        return $this;
    }

    public function taggedPdf(): static
    {
        $this->taggedPdf = true;

        return $this;
    }

    public function setScreenshotType(string $type, ?int $quality = null): static
    {
        $this->screenshotType = $type;

        if (! is_null($quality)) {
            $this->screenshotQuality = $quality;
        }

        return $this;
    }

    public function ignoreHttpsErrors(): static
    {
        return $this->setOption('acceptInsecureCerts', true);
    }

    public function mobile(bool $mobile = true): static
    {
        return $this->setOption('viewport.isMobile', $mobile);
    }

    public function touch(bool $touch = true): static
    {
        return $this->setOption('viewport.hasTouch', $touch);
    }

    public function landscape(bool $landscape = true): static
    {
        return $this->setOption('landscape', $landscape);
    }

    public function margins(float $top, float $right, float $bottom, float $left, string $unit = 'mm'): static
    {
        return $this->setOption('margin', [
            'top' => $top.$unit,
            'right' => $right.$unit,
            'bottom' => $bottom.$unit,
            'left' => $left.$unit,
        ]);
    }

    public function noSandbox(): static
    {
        $this->noSandbox = true;

        return $this;
    }

    public function dismissDialogs(): static
    {
        return $this->setOption('dismissDialogs', true);
    }

    public function disableJavascript(): static
    {
        return $this->setOption('disableJavascript', true);
    }

    public function disableImages(): static
    {
        return $this->setOption('disableImages', true);
    }

    public function disableCaptureURLS(): static
    {
        return $this->setOption('disableCaptureURLS', true);
    }

    public function blockUrls($array): static
    {
        return $this->setOption('blockUrls', $array);
    }

    public function blockDomains($array): static
    {
        return $this->setOption('blockDomains', $array);
    }

    public function disableRedirects(): static
    {
        return $this->setOption('disableRedirects', true);
    }

    public function pages(string $pages): static
    {
        return $this->setOption('pageRanges', $pages);
    }

    public function paperSize(float $width, float $height, string $unit = 'mm'): static
    {
        return $this
            ->setOption('width', $width.$unit)
            ->setOption('height', $height.$unit);
    }

    // paper format
    public function format(string $format): static
    {
        return $this->setOption('format', $format);
    }

    public function scale(float $scale): static
    {
        $this->scale = $scale;

        return $this;
    }

    public function timeout(int $timeout): static
    {
        $this->timeout = $timeout;

        return $this->setOption('timeout', $timeout * 1000);
    }

    public function protocolTimeout(int $protocolTimeout): static
    {
        return $this->setOption('protocolTimeout', $protocolTimeout * 1000);
    }

    public function userAgent(string $userAgent): static
    {
        return $this->setOption('userAgent', $userAgent);
    }

    public function device(string $device): static
    {
        return $this->setOption('device', $device);
    }

    public function emulateMedia(?string $media): static
    {
        return $this->setOption('emulateMedia', $media);
    }

    public function emulateMediaFeatures(array $features): static
    {
        return $this->setOption('emulateMediaFeatures', json_encode($features));
    }

    public function newHeadless(): self
    {
        return $this->setOption('newHeadless', true);
    }

    public function windowSize(int $width, int $height): static
    {
        return $this
            ->setOption('viewport.width', $width)
            ->setOption('viewport.height', $height);
    }

    public function setDelay(int $delayInMilliseconds): static
    {
        return $this->setOption('delay', $delayInMilliseconds);
    }

    public function delay(int $delayInMilliseconds): static
    {
        return $this->setDelay($delayInMilliseconds);
    }

    public function setUserDataDir(string $absolutePath): static
    {
        return $this->addChromiumArguments(['user-data-dir' => $absolutePath]);
    }

    public function userDataDir(string $absolutePath): static
    {
        return $this->setUserDataDir($absolutePath);
    }

    public function writeOptionsToFile(): static
    {
        $this->writeOptionsToFile = true;

        return $this;
    }

    public function setOption($key, $value): static
    {
        $this->arraySet($this->additionalOptions, $key, $value);

        return $this;
    }

    public function addChromiumArguments(array $arguments): static
    {
        foreach ($arguments as $argument => $value) {
            if (is_numeric($argument)) {
                $this->chromiumArguments[] = "--$value";
            } else {
                $this->chromiumArguments[] = "--$argument=$value";
            }
        }

        return $this;
    }

    public function __call($name, $arguments)
    {
        $this->imageManipulations->$name(...$arguments);

        return $this;
    }

    public function save(string $targetPath): void
    {
        $extension = strtolower(pathinfo($targetPath, PATHINFO_EXTENSION));

        if ($extension === '') {
            throw CouldNotTakeBrowsershot::outputFileDidNotHaveAnExtension($targetPath);
        }

        if ($extension === 'pdf') {
            $this->savePdf($targetPath);

            return;
        }

        $command = $this->createScreenshotCommand($targetPath);

        $output = $this->callBrowser($command);

        if (! file_exists($targetPath)) {
            throw CouldNotTakeBrowsershot::chromeOutputEmpty($targetPath, $output, $command);
        }

        if (! $this->imageManipulations->isEmpty()) {
            $this->imageManipulations->apply($targetPath);
        }
    }

    public function bodyHtml(): string
    {
        $command = $this->createBodyHtmlCommand();

        $html = $this->callBrowser($command);

        return $html;
    }

    public function base64Screenshot(): string
    {
        $command = $this->createScreenshotCommand();

        $encodedImage = $this->callBrowser($command);

        return $encodedImage;
    }

    public function screenshot(): string
    {
        if ($this->imageManipulations->isEmpty()) {

            $command = $this->createScreenshotCommand();

            $encodedImage = $this->callBrowser($command);

            return base64_decode($encodedImage);
        }

        $temporaryDirectory = $this->createTemporaryDirectory();

        try {
            $this->save($temporaryDirectory->path('screenshot.png'));

            return file_get_contents($temporaryDirectory->path('screenshot.png'));
        } finally {
            $temporaryDirectory->delete();
        }
    }

    public function pdf(): string
    {
        $command = $this->createPdfCommand();

        $encodedPdf = $this->callBrowser($command);

        return base64_decode($encodedPdf);
    }

    public function savePdf(string $targetPath)
    {
        $command = $this->createPdfCommand($targetPath);

        $output = $this->callBrowser($command);

        if (! file_exists($targetPath)) {
            throw CouldNotTakeBrowsershot::chromeOutputEmpty($targetPath, $output);
        }
    }

    public function base64pdf(): string
    {
        $command = $this->createPdfCommand();

        $encodedPdf = $this->callBrowser($command);

        return $encodedPdf;
    }

    public function evaluate(string $pageFunction): string
    {
        $command = $this->createEvaluateCommand($pageFunction);

        $evaluation = $this->callBrowser($command);

        return $evaluation;
    }

    /**
     * @return null|array{url: string}
     */
    public function triggeredRequests(): ?array
    {
        $requests = $this->chromiumResult?->getRequestsList();

        if (! is_null($requests)) {
            return $requests;
        }

        $command = $this->createTriggeredRequestsListCommand();

        $this->callBrowser($command);

        return $this->chromiumResult?->getRequestsList();
    }

    /**
     * @return null|array{
     *     url: string,
     *     status: int,
     *     statusText: string,
     *     headers: array
     * }
     */
    public function redirectHistory(): ?array
    {
        $redirectHistory = $this->chromiumResult?->getRedirectHistory();

        if (! is_null($redirectHistory)) {
            return $redirectHistory;
        }

        $command = $this->createRedirectHistoryCommand();

        $this->callBrowser($command);

        return $this->chromiumResult?->getRedirectHistory();
    }

    /**
     * @return null|array{
     *     type: string,
     *     message: string,
     *     location:array
     * }
     */
    public function consoleMessages(): ?array
    {
        $messages = $this->chromiumResult?->getConsoleMessages();

        if (! is_null($messages)) {
            return $messages;
        }

        $command = $this->createConsoleMessagesCommand();

        $this->callBrowser($command);

        return $this->chromiumResult?->getConsoleMessages();
    }

    /**
     * @return null|array{status: int, url: string}
     */
    public function failedRequests(): ?array
    {
        $requests = $this->chromiumResult?->getFailedRequests();

        if (! is_null($requests)) {
            return $requests;
        }

        $command = $this->createFailedRequestsCommand();

        $this->callBrowser($command);

        return $this->chromiumResult?->getFailedRequests();
    }

    /**
     * @return null|array{name: string, message: string}
     */
    public function pageErrors(): ?array
    {
        $pageErrors = $this->chromiumResult?->getPageErrors();

        if (! is_null($pageErrors)) {
            return $pageErrors;
        }

        $command = $this->createPageErrorsCommand();

        $this->callBrowser($command);

        return $this->chromiumResult?->getPageErrors();
    }

    public function createBodyHtmlCommand(): array
    {
        $url = $this->getFinalContentsUrl();

        return $this->createCommand($url, 'content');
    }

    public function createScreenshotCommand($targetPath = null): array
    {
        $url = $this->getFinalContentsUrl();

        $options = [
            'type' => $this->screenshotType,
        ];
        if ($targetPath) {
            $options['path'] = $targetPath;
        }

        $command = $this->createCommand($url, 'screenshot', $options);

        if (! is_null($this->screenshotQuality) && in_array($this->screenshotType, ['jpeg', 'webp'], true)) {
            $command['options'] += ['quality' => $this->screenshotQuality];
        }

        if (! $this->showScreenshotBackground) {
            $command['options']['omitBackground'] = true;
        }

        return $command;
    }

    public function createPdfCommand($targetPath = null): array
    {
        $url = $this->getFinalContentsUrl();

        $options = [];

        if ($targetPath) {
            $options['path'] = $targetPath;
        }

        $command = $this->createCommand($url, 'pdf', $options);

        if ($this->showBackground) {
            $command['options']['printBackground'] = true;
        }

        if ($this->transparentBackground) {
            $command['options']['omitBackground'] = true;
        }

        if ($this->taggedPdf) {
            $command['options']['tagged'] = true;
        }

        if ($this->scale) {
            $command['options']['scale'] = $this->scale;
        }

        return $command;
    }

    public function createEvaluateCommand(string $pageFunction): array
    {
        $url = $this->getFinalContentsUrl();

        $options = [
            'pageFunction' => $pageFunction,
        ];

        return $this->createCommand($url, 'evaluate', $options);
    }

    public function createTriggeredRequestsListCommand(): array
    {
        $url = $this->html
            ? $this->createTemporaryHtmlFile()
            : $this->url;

        return $this->createCommand($url, 'requestsList');
    }

    public function createRedirectHistoryCommand(): array
    {
        $url = $this->html
            ? $this->createTemporaryHtmlFile()
            : $this->url;

        return $this->createCommand($url, 'redirectHistory');
    }

    public function createConsoleMessagesCommand(): array
    {
        $url = $this->html
            ? $this->createTemporaryHtmlFile()
            : $this->url;

        return $this->createCommand($url, 'consoleMessages');
    }

    public function createFailedRequestsCommand(): array
    {
        $url = $this->html
            ? $this->createTemporaryHtmlFile()
            : $this->url;

        return $this->createCommand($url, 'failedRequests');
    }

    public function createPageErrorsCommand(): array
    {
        $url = $this->html
            ? $this->createTemporaryHtmlFile()
            : $this->url;

        return $this->createCommand($url, 'pageErrors');
    }

    public function setRemoteInstance(string $ip = '127.0.0.1', int $port = 9222): self
    {
        // assuring that ip and port does actually contains a value
        if ($ip && $port) {
            $this->setOption('remoteInstanceUrl', 'http://'.$ip.':'.$port);
        }

        return $this;
    }

    public function setWSEndpoint(string $endpoint): self
    {
        if (! is_null($endpoint)) {
            $this->setOption('browserWSEndpoint', $endpoint);
        }

        return $this;
    }

    public function throwOnRemoteConnectionError(bool $throw = true): self
    {
        $this->setOption('throwOnRemoteConnectionError', $throw);

        return $this;
    }

    public function usePipe(): self
    {
        $this->setOption('pipe', true);

        return $this;
    }

    public function setEnvironmentOptions(array $options = []): self
    {
        return $this->setOption('env', $options);
    }

    public function setContentUrl(string $contentUrl): self
    {
        return $this->html ? $this->setOption('contentUrl', $contentUrl) : $this;
    }

    protected function getOptionArgs(): array
    {
        $args = $this->chromiumArguments;

        if ($this->noSandbox) {
            $args[] = '--no-sandbox';
        }

        if ($this->proxyServer) {
            $args[] = '--proxy-server='.$this->proxyServer;
        }

        return $args;
    }

    protected function createCommand(string $url, string $action, array $options = []): array
    {
        if ($this->html !== '') {
            $options['blockLocalFileAccess'] = true;
        }

        $command = compact('url', 'action', 'options');

        $command['options']['args'] = $this->getOptionArgs();

        if (! empty($this->postParams)) {
            $command['postParams'] = $this->postParams;
        }

        if (! empty($this->additionalOptions)) {
            $command['options'] = array_merge_recursive($command['options'], $this->additionalOptions);
        }

        return $command;
    }

    protected function createTemporaryDirectory(): TemporaryDirectory
    {
        $temporaryDirectory = (new TemporaryDirectory($this->tempPath))->create();

        chmod($temporaryDirectory->path(), 0700);

        return $temporaryDirectory;
    }

    protected function createTemporaryHtmlFile(): string
    {
        $this->temporaryHtmlDirectory = $this->createTemporaryDirectory();

        file_put_contents($temporaryHtmlFile = $this->temporaryHtmlDirectory->path('index.html'), $this->html);

        return "file://{$temporaryHtmlFile}";
    }

    protected function cleanupTemporaryHtmlFile(): void
    {
        if ($this->temporaryHtmlDirectory) {
            $this->temporaryHtmlDirectory->delete();

            $this->temporaryHtmlDirectory = null;
        }
    }

    protected function createTemporaryOptionsFile(string $command): string
    {
        $this->temporaryOptionsDirectory = $this->createTemporaryDirectory();

        file_put_contents($temporaryOptionsFile = $this->temporaryOptionsDirectory->path('command.js'), $command);

        return "file://{$temporaryOptionsFile}";
    }

    protected function cleanupTemporaryOptionsFile(): void
    {
        if ($this->temporaryOptionsDirectory) {
            $this->temporaryOptionsDirectory->delete();

            $this->temporaryOptionsDirectory = null;
        }
    }

    protected function callBrowser(array $command): string
    {
        // clear additional output data fetched on last browser request
        $this->chromiumResult = null;

        try {
            $process = new Process(
                command: $this->getFullCommand($command),
                env: $this->isWindows() ? $this->getWindowsEnv() : $this->getUnixEnv(),
                input: $this->passesOptionsThroughStdin() ? json_encode($command) : null,
            );

            $process->setTimeout($this->timeout);

            $process->run();
        } finally {
            $this->cleanupTemporaryHtmlFile();
            $this->cleanupTemporaryOptionsFile();
        }

        $rawOutput = rtrim($process->getOutput());

        $this->chromiumResult = new ChromiumResult(json_decode($rawOutput, true));

        if ($process->isSuccessful()) {
            return $this->chromiumResult?->getResult();
        }

        $process->clearOutput();
        $exitCode = $process->getExitCode();
        $errorOutput = $process->getErrorOutput();

        if ($exitCode === 4) {
            throw RemoteConnectionException::make(rtrim($errorOutput));
        }

        if ($exitCode === 3) {
            throw UnsuccessfulResponse::make($this->url, $errorOutput ?? '');
        }

        if ($exitCode === 2) {
            throw ElementNotFound::make($this->additionalOptions['selector']);
        }

        throw new ProcessFailedException($process);
    }

    protected function getWindowsEnv(): array
    {
        $env = [
            'LOCALAPPDATA' => getenv('LOCALAPPDATA'),
            'Path' => getenv('Path'),
            'SystemRoot' => getenv('SystemRoot'),
            'USERPROFILE' => getenv('USERPROFILE'),
        ];

        if ($this->nodeModulePath) {
            $env['NODE_PATH'] = $this->nodeModulePath;
        }

        // Windows environment variable names are case-insensitive, so PATH replaces Path
        return array_merge(array_diff_ukey($env, $this->nodeEnvVars, 'strcasecmp'), $this->nodeEnvVars);
    }

    protected function getUnixEnv(): array
    {
        $env = ['PATH' => $this->getExpandedIncludePath()];

        // Asking npm for the global path is slow, so only do that when no path is given
        if (! isset($this->nodeEnvVars['NODE_PATH'])) {
            $env['NODE_PATH'] = $this->nodeModulePath
                ? $this->expandEnvironmentVariables($this->nodeModulePath)
                : $this->getGlobalNodeModulePath($env);
        }

        return array_merge($env, $this->nodeEnvVars);
    }

    protected function getExpandedIncludePath(): string
    {
        $directories = array_map(
            fn (string $directory) => preg_replace('#^~(?=/|$)#', '$HOME', $directory),
            explode(':', $this->includePath),
        );

        return $this->expandEnvironmentVariables(implode(':', $directories));
    }

    protected function getGlobalNodeModulePath(array $env): string
    {
        $npmCommand = $this->npmBinary
            ? [...$this->getNodeCommand(), $this->expandEnvironmentVariables($this->npmBinary)]
            : ['/usr/bin/env', 'npm'];

        $process = new Process(command: [...$npmCommand, 'root', '-g'], env: $env);

        $process->setTimeout($this->timeout);

        $process->run();

        return rtrim($process->getOutput());
    }

    protected function getNodeCommand(): array
    {
        $nodeBinary = $this->nodeBinary ?: 'node';

        if ($this->isWindows()) {
            return [$nodeBinary];
        }

        // PHP itself would look for the binary in its own path, `env` uses the include path
        return ['/usr/bin/env', $this->expandEnvironmentVariables($nodeBinary)];
    }

    /**
     * No shell is involved when starting a process, so variables such as `$PATH`
     * in the configured paths have to be replaced here.
     */
    protected function expandEnvironmentVariables(string $value): string
    {
        // Matches both `$NAME` and `${NAME}`
        return preg_replace_callback('/\$(\w+|\{\w+\})/', function (array $matches) {
            $name = trim($matches[1], '{}');

            $variable = $_ENV[$name] ?? getenv($name);

            // PHP-FPM clears the environment by default, a shell would then use its own default path
            if ($name === 'PATH' && ! $variable) {
                return '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin';
            }

            return (string) $variable;
        }, $value);
    }

    protected function getFullCommand(array $command): array
    {
        return [
            ...$this->getNodeCommand(),
            $this->binPath ?: __DIR__.'/../bin/browser.cjs',
            $this->getOptionsCommand(json_encode($command)),
        ];
    }

    /**
     * Command line arguments are visible to other users of the server. A custom
     * script set with `setBinPath` may not read stdin, so it still gets an argument.
     */
    protected function passesOptionsThroughStdin(): bool
    {
        return ! $this->writeOptionsToFile && ! $this->binPath && ! $this->isWindows();
    }

    protected function getOptionsCommand(string $command): string
    {
        if ($this->writeOptionsToFile) {
            return "-f {$this->createTemporaryOptionsFile($command)}";
        }

        return $this->passesOptionsThroughStdin() ? '-' : $command;
    }

    protected function arraySet(array &$array, string $key, mixed $value): array
    {
        if (is_null($key)) {
            return $array = $value;
        }

        $keys = explode('.', $key);

        while (count($keys) > 1) {
            $key = array_shift($keys);

            // If the key doesn't exist at this depth, we will just create an empty array
            // to hold the next value, allowing us to create the arrays to hold final
            // values at the correct depth. Then we'll keep digging into the array.
            if (! isset($array[$key]) || ! is_array($array[$key])) {
                $array[$key] = [];
            }

            $array = &$array[$key];
        }

        $array[array_shift($keys)] = $value;

        return $array;
    }

    public function initialPageNumber(int $initialPage = 1): static
    {
        return $this
            ->setOption('initialPageNumber', ($initialPage - 1))
            ->pages("{$initialPage}-");
    }

    public function getOutput(): ?ChromiumResult
    {
        return $this->chromiumResult;
    }

    protected function isWindows(): bool
    {
        return strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
    }

    protected function getFinalContentsUrl(): string
    {
        return $this->html
            ? $this->createTemporaryHtmlFile()
            : $this->url;
    }
}
