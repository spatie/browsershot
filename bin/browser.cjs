const fs = require('fs');
const URL = require('url').URL;

if (typeof global.ReadableStream === 'undefined') {
    const {ReadableStream} = require("stream/web");
    global.ReadableStream = ReadableStream;
}

const [, , ...args] = process.argv;

/**
 * There are three ways for Browsershot to communicate with puppeteer:
 * - By writing an options JSON dump to stdin, the argument is then `-`
 * - By providing a temporary file with the options JSON dump,
 *   the path to this file is then given as an argument with the flag -f
 * - Or by giving an options JSON dump as an argument
 */
const readOptions = () => {
    if (args[0] === '-') return fs.readFileSync(0);
    if (args[0].startsWith('-f ')) return fs.readFileSync(new URL(args[0].substring(3)));

    return args[0];
};

const request = JSON.parse(readOptions());

const requestsList = [];

const redirectHistory = [];

const consoleMessages = [];

const failedRequests = [];

const pageErrors = [];

// The rendered page decides how much ends up in the lists above, and PHP has to
// hold all of it in memory.
const maxListEntries = 10000;
const maxListBytes = 2 * 1024 * 1024;
const listBytes = new Map();

const truncate = (value, maxLength) => {
    if (typeof value !== 'string' || value.length <= maxLength) return value;

    // Do not cut a character in half, PHP cannot decode that.
    return value.slice(0, maxLength).replace(/[\ud800-\udbff]$/, '');
};

// Adds an entry to one of the lists above, unless the list is full.
const collect = (list, entry, maxStringLength = 10000) => {
    const json = JSON.stringify(entry, (key, value) => truncate(value, maxStringLength));
    const bytes = (listBytes.get(list) ?? 0) + Buffer.byteLength(json);

    if (list.length >= maxListEntries || bytes > maxListBytes) return;

    listBytes.set(list, bytes);
    list.push(JSON.parse(json));
};

const getOutput = async (request, page = null) => {
    let output = {
        requestsList,
        consoleMessages,
        failedRequests,
        redirectHistory,
        pageErrors,
    };

    if (
        ![
            'requestsList',
            'consoleMessages',
            'failedRequests',
            'redirectHistory',
            'pageErrors',
        ].includes(request.action) &&
        page
    ) {
        if (request.action == 'evaluate') {
            output.result = await page.evaluate(request.options.pageFunction);
        } else {
            const result = await page[request.action](request.options);

            // Ignore output result when saving to a file
            output.result = request.options.path
                ? ''
                : (result instanceof Uint8Array ? Buffer.from(result) : result).toString('base64');
        }
    }

    if (page) {
        return JSON.stringify(output);
    }

    // this will allow adding additional error info (only reach this point when there's an exception)
    return output;
};

/**
 * Puppeteer 25+ is published as ESM only. Node 20.19+ and 22.12+ can require()
 * it, but older versions (or --no-experimental-require-module) throw
 * ERR_REQUIRE_ESM, so fall back to a dynamic import of the same resolved file.
 * Resolving through require.resolve keeps NODE_PATH (global installs) working.
 */
const loadPuppeteer = async () => {
    try {
        return require('puppeteer');
    } catch (error) {
        if (error.code !== 'ERR_REQUIRE_ESM' && error.code !== 'ERR_REQUIRE_ASYNC_MODULE') {
            throw error;
        }

        const { pathToFileURL } = require('url');

        return import(pathToFileURL(require.resolve('puppeteer')).href);
    }
};

const getBrowserEnv = env => {
    const inherited = { ...process.env };

    // Environment variable names are case-insensitive on Windows, so an
    // inherited variable set again under another case is dropped.
    if (process.platform === 'win32') {
        const names = Object.keys(env).map(name => name.toLowerCase());

        for (const name of Object.keys(inherited)) {
            if (names.includes(name.toLowerCase())) {
                delete inherited[name];
            }
        }
    }

    return { ...inherited, ...env };
};

const parseUrl = url => {
    try {
        return new URL(url);
    } catch {
        return null;
    }
};

const isHttp = url => url?.protocol === 'http:' || url?.protocol === 'https:';

const usesDefaultPort = url => url.port === '';

// Whether a url belongs to the site that is being rendered.
const isSameSite = url => {
    const target = parseUrl(request.url);
    const other = parseUrl(url);

    if (!isHttp(target) || !isHttp(other)) return false;
    if (target.origin === other.origin) return true;

    // A site that redirects from http to https is still the same site.
    const isUpgrade = target.protocol === 'http:' && other.protocol === 'https:';

    return isUpgrade
        && target.hostname === other.hostname
        && usesDefaultPort(target)
        && usesDefaultPort(other);
};

// `Example.com.` and `example.com` are the same host, just like `[::1]` and `::1`.
const normalizeHostname = hostname => hostname
    .toLowerCase()
    .replace(/^\[|\]$/g, '')
    .replace(/\.$/, '');

// Request interception does not see WebSockets, so blocked domains are also
// passed to Puppeteer. It needs the global URLPattern of Node 24 for that.
const getBlocklist = domains => {
    if (typeof URLPattern === 'undefined' || !Array.isArray(domains)) return undefined;

    const isIpv6 = domain => domain.includes(':');

    return domains
        .map(normalizeHostname)
        // Puppeteer does not start when a pattern is invalid.
        .filter(domain => /^[a-z0-9._:-]+$/.test(domain))
        .flatMap(domain => isIpv6(domain) ? [`[${domain}]`] : [domain, `${domain}.`])
        .map(hostname => `*://${hostname}:*/*`);
};

/**
 * `page.authenticate()` gives the credentials to every site that asks for them.
 * This only gives them to the rendered site, and to a proxy.
 */
const authenticate = async (session, { username, password }) => {
    const attempted = new Set();

    // The page can be closed while a request is still being handled.
    const send = (method, params) => session.send(method, params).catch(() => {});

    session.on('Fetch.requestPaused', ({ requestId }) => send('Fetch.continueRequest', { requestId }));

    session.on('Fetch.authRequired', ({ requestId, authChallenge }) => {
        const isAllowed = authChallenge.source === 'Proxy' || isSameSite(authChallenge.origin);

        const authChallengeResponse = isAllowed && !attempted.has(requestId)
            ? { response: 'ProvideCredentials', username, password }
            : { response: 'CancelAuth' };

        attempted.add(requestId);

        send('Fetch.continueWithAuth', { requestId, authChallengeResponse });
    });

    await session.send('Fetch.enable', { handleAuthRequests: true });
};

// The page keeps its origin and can do everything except opening new windows.
const sandboxWithoutPopups = [
    'sandbox',
    'allow-downloads',
    'allow-forms',
    'allow-modals',
    'allow-orientation-lock',
    'allow-pointer-lock',
    'allow-presentation',
    'allow-same-origin',
    'allow-scripts',
    'allow-top-navigation',
].join(' ');

// Chrome closes the connection when a response that we provide is much larger.
const maxResponseBytes = 70 * 1000 * 1000;

const callChrome = async pup => {
    let browser;
    let context;
    let page;
    let remoteInstance;
    const puppet = (pup || await loadPuppeteer());
    const options = request.options ?? {};
    const downloadBehavior = options.downloadBehavior ?? { policy: 'deny' };

    const closeBrowser = async () => {
        if (!browser) return;
        if (context) {
            await context.close();
        }
        await (remoteInstance ? browser.disconnect() : browser.close());
    };

    try {
        if (options.remoteInstanceUrl || options.browserWSEndpoint) {
            // default options
            let connectOptions = {
                acceptInsecureCerts: options.acceptInsecureCerts
            };

            // choose only one method to connect to the browser instance
            if (options.remoteInstanceUrl) {
                connectOptions.browserURL = options.remoteInstanceUrl;
            } else if (options.browserWSEndpoint) {
                connectOptions.browserWSEndpoint = options.browserWSEndpoint;
            }

            try {
                browser = await puppet.connect(connectOptions);

                remoteInstance = true;
            } catch (exception) {

                if (options.throwOnRemoteConnectionError) {
                    console.error(exception.toString());
                    process.exit(4);
                }

                /** fallback to launching a chromium instance */
            }
        }

        if (!browser) {
            browser = await puppet.launch({
                headless: options.newHeadless ? true : 'shell',
                acceptInsecureCerts: options.acceptInsecureCerts,
                executablePath: options.executablePath,
                // A new window is not covered by the rules that are set on the page. Headless
                // shell knows the argument, other builds of Chrome have a popup blocker.
                args: ['--block-new-web-contents', ...(options.args || [])],
                ignoreDefaultArgs: ['--disable-popup-blocking'],
                downloadBehavior,
                blocklist: getBlocklist(options.blockDomains),
                pipe: options.pipe || false,
                env: getBrowserEnv(options.env || {}),
                protocolTimeout: options.protocolTimeout ?? 30000,
            });
        }

        if (remoteInstance) {
            // Do not share cookies, storage and windows with other renders in the same browser.
            context = await browser.createBrowserContext({ downloadBehavior });
        }

        page = await (context ?? browser).newPage();

        if (options.disableJavascript) {
            await page.setJavaScriptEnabled(false);
        }

        const contentUrl = options.contentUrl;
        const parsedContentUrl = contentUrl ? contentUrl.replace(/\/$/, "") : undefined;
        let pageContent;

        if (contentUrl) {
            pageContent = fs.readFileSync(request.url.replace('file://', ''));
            request.url = contentUrl;
        }

        const blockLocalFileAccess = options.blockLocalFileAccess && !options.allowLocalFileAccess;
        let initialFileUrl = blockLocalFileAccess && request.url.startsWith('file:')
            ? new URL(request.url).href
            : null;
        const initialFileContent = initialFileUrl ? fs.readFileSync(new URL(initialFileUrl)) : null;

        // The request listener captures URLs unconditionally (backing triggeredRequests()) and,
        // when interception is enabled, walks a set of rules that may abort/respond/continue
        // the request. setRequestInterception(true) is only enabled when needed. Unconditional
        // interception routes every request through the CDP, introducing timing anomalies that
        // anti-bot systems can detect.
        const hasItems = (value) => Array.isArray(value) && value.length > 0;
        const hasKeys = (value) => value && typeof value === 'object' && Object.keys(value).length > 0;

        const needsInterception = !!(
            blockLocalFileAccess ||
            options.disableImages ||
            hasItems(options.blockDomains) ||
            hasItems(options.blockUrls) ||
            options.disableRedirects ||
            hasKeys(options.extraNavigationHTTPHeaders) ||
            pageContent ||
            request.postParams
        );

        const captureUrl = (req) => {
            if (!options.disableCaptureURLS) {
                collect(requestsList, { url: req.url() });
            }
        };

        // The first request of the main frame, so not a redirect or a later navigation.
        let initialRequest;

        // Whether the clicks, typing and scripts of the developer have started.
        let isInteracting = false;

        const isMainFrameNavigation = (req) => req.isNavigationRequest() && req.frame() === page.mainFrame();

        // Each rule below returns true if it terminated the request (via abort/respond/continue).
        // The listener walks them top-to-bottom and stops at the first match.

        // Only the initial main-frame navigation may read the temporary HTML file.
        const respondWithInitialFile = (req) => {
            if (initialFileUrl !== req.url() || !isMainFrameNavigation(req)) return false;

            initialFileUrl = null;

            // Headless shell blocks new windows by itself, so there Chrome can read a large file from disk.
            const isHeadlessShell = !remoteInstance && !options.newHeadless;

            if (isHeadlessShell && initialFileContent.length > maxResponseBytes) {
                req.continue();
                return true;
            }

            req.respond({
                status: 200,
                contentType: 'text/html',
                headers: { 'Content-Security-Policy': sandboxWithoutPopups },
                body: initialFileContent,
            });
            return true;
        };

        const blockLocalFile = (req) => {
            if (!blockLocalFileAccess || !req.url().startsWith('file:')) return false;
            req.abort();
            return true;
        };

        const blockImage = (req) => {
            if (!options.disableImages || req.resourceType() !== 'image') return false;
            req.abort();
            return true;
        };

        const blockDomain = (req) => {
            if (!hasItems(options.blockDomains)) return false;
            const hostname = normalizeHostname(parseUrl(req.url())?.hostname ?? '');
            if (!options.blockDomains.map(normalizeHostname).includes(hostname)) return false;
            req.abort();
            return true;
        };

        const blockUrl = (req) => {
            if (!hasItems(options.blockUrls)) return false;
            const matches = options.blockUrls.some(fragment => req.url().indexOf(fragment) >= 0);
            if (!matches) return false;
            req.abort();
            return true;
        };

        const blockRedirect = (req) => {
            if (!options.disableRedirects || !req.isNavigationRequest()) return false;

            const isHttpRedirect = req.redirectChain().length > 0;

            if (isHttpRedirect) {
                req.abort();
                return true;
            }

            const isRedirectByPage = isMainFrameNavigation(req) && req !== initialRequest && !isInteracting;

            if (isRedirectByPage) {
                // With this reason Chrome keeps showing the current page instead of an error.
                req.abort('aborted');
                return true;
            }

            return false;
        };

        const buildHeaders = (req) => {
            const headers = req.headers();
            if (!hasKeys(options.extraNavigationHTTPHeaders)) return headers;
            if (!req.isNavigationRequest() || !isSameSite(req.url())) return headers;
            return { ...headers, ...options.extraNavigationHTTPHeaders };
        };

        const respondWithPageContent = (req, headers) => {
            if (!pageContent) return false;
            if (req.url().replace(/\/$/, "") !== parsedContentUrl) return false;
            req.respond({ headers, body: pageContent });
            return true;
        };

        // Note: postParams intentionally uses raw req.headers() rather than the merged
        // `headers`. extraNavigationHTTPHeaders does not apply to postParams (pre-existing).
        const continueWithPostParams = (req) => {
            if (!request.postParams) return false;

            // Chrome repeats the POST request itself after a 307 or 308 redirect.
            const isRepeated = req.redirectChain()[0] === initialRequest && req.method() === 'POST';

            if (req !== initialRequest && !isRepeated) return false;

            if (isRepeated && !isSameSite(req.url())) {
                req.abort();
                return true;
            }

            req.continue({
                method: "POST",
                postData: new URLSearchParams(Object.entries(request.postParams)).toString(),
                headers: {
                    ...req.headers(),
                    "Content-Type": "application/x-www-form-urlencoded",
                },
            });
            return true;
        };

        if (needsInterception) {
            await page.setRequestInterception(true);
        }

        page.on('request', (req) => {
            captureUrl(req);

            if (!initialRequest && isMainFrameNavigation(req)) {
                initialRequest = req;
            }

            if (!needsInterception) return;

            if (respondWithInitialFile(req)) return;
            if (blockLocalFile(req)) return;
            if (blockImage(req)) return;
            if (blockDomain(req)) return;
            if (blockUrl(req)) return;
            if (blockRedirect(req)) return;

            const headers = buildHeaders(req);

            if (respondWithPageContent(req, headers)) return;
            if (continueWithPostParams(req)) return;

            req.continue({ headers });
        });

        page.on('console', (message) =>
            collect(consoleMessages, {
                type: message.type(),
                message: message.text(),
                location: message.location(),
                stackTrace: message.stackTrace(),
            }, 100000)
        );

        page.on('pageerror', (msg) => {
            collect(pageErrors, {
                name: msg?.name || 'unknown error',
                message: msg?.message || msg?.toString() || 'null'
            });
        });

        page.on('response', function (response) {
            const frame = response.request().frame();
            if (response.request().isNavigationRequest() && frame && frame.parentFrame() === null) {
                collect(redirectHistory, {
                    url: response.request().url(),
                    status: response.status(),
                    reason: response.statusText(),
                    headers: response.headers()
                })
            }

            if (response.status() >= 200 && response.status() <= 399) {
                return;
            }

            collect(failedRequests, {
                status: response.status(),
                url: response.url(),
            });
        });

        if (options.dismissDialogs) {
            page.on('dialog', async dialog => {
                await dialog.dismiss();
            });
        }

        if (options.userAgent) {
            await page.setUserAgent(options.userAgent);
        }

        if (options.device) {
            const devices = puppet.KnownDevices;
            const device = devices[options.device];
            await page.emulate(device);
        }

        if (options.emulateMedia) {
            await page.emulateMediaType(options.emulateMedia);
        }

        if (options.emulateMediaFeatures) {
            await page.emulateMediaFeatures(JSON.parse(options.emulateMediaFeatures));
        }

        if (options.viewport) {
            await page.setViewport(options.viewport);
        }

        if (options.extraHTTPHeaders) {
            await page.setExtraHTTPHeaders(options.extraHTTPHeaders);
        }

        if (options.authentication) {
            if (needsInterception) {
                // Puppeteer also answers login requests when it intercepts requests. Turn that off,
                // so only our own handler answers them.
                await page._client().send('Fetch.enable', { handleAuthRequests: false, patterns: [{ urlPattern: '*' }] });
            }

            await authenticate(await page.createCDPSession(), options.authentication);
        }

        if (options.cookies) {
            await page.setCookie(...options.cookies);
        }

        if (options.timeout) {
            await page.setDefaultNavigationTimeout(options.timeout);
        }

        if (options.evaluateOnNewDocument) {
            await page.evaluateOnNewDocument(options.evaluateOnNewDocument);
        }

        const requestOptions = {};

        if (options.networkIdleTimeout) {
            requestOptions.waitUntil = 'networkidle';
            requestOptions.networkIdleTimeout = options.networkIdleTimeout;
        } else if (options.waitUntil) {
            requestOptions.waitUntil = options.waitUntil;
        }

        const response = await page.goto(request.url, requestOptions);

        if (options.preventUnsuccessfulResponse) {
            const status = response.status()

            if (status >= 400 && status < 600) {
                throw {type: "UnsuccessfulResponse", status};
            }
        }

        if (options.disableImages) {
            await page.evaluate(() => {
                let images = document.getElementsByTagName('img');
                while (images.length > 0) {
                    images[0].parentNode.removeChild(images[0]);
                }
            });
        }

        // The developer may want to submit a form or follow a link, so that is not seen as a redirect.
        isInteracting = !!(
            options.types ||
            options.selects ||
            options.clicks ||
            options.locatorClicks ||
            options.addScriptTag
        );

        if (options.types) {
            for (const typeOptions of options.types) {
                await page.type(typeOptions.selector, typeOptions.text, {
                    delay: typeOptions.delay,
                });
            }
        }

        if (options.selects) {
            for (const selectOptions of options.selects) {
                await page.select(selectOptions.selector, selectOptions.value);
            }
        }

        if (options.clicks) {
            for (const clickOptions of options.clicks) {
                await page.click(clickOptions.selector, {
                    button: clickOptions.button,
                    clickCount: clickOptions.clickCount,
                    delay: clickOptions.delay,
                });
            }
        }

        if (options.locatorClicks) {
            for (const clickOptions of options.locatorClicks) {
                try {
                    await page.locator(clickOptions.selector).click({
                        button: clickOptions.button,
                        clickCount: clickOptions.clickCount,
                        delay: clickOptions.delay,
                    });
                } catch (error) {
                    console.error('Timeout error:', error);
                }
            }
        }

        if (options.addStyleTag) {
            await page.addStyleTag(JSON.parse(options.addStyleTag));
        }

        if (options.addScriptTag) {
            await page.addScriptTag(JSON.parse(options.addScriptTag));
        }

        if (options.delay) {
            await new Promise(r => setTimeout(r, options.delay));
        }

        if (options.initialPageNumber) {
            await page.evaluate((initialPageNumber) => {
                window.pageStart = initialPageNumber;

                const style = document.createElement('style');
                style.type = 'text/css';
                style.innerHTML = '.empty-page { page-break-after: always; visibility: hidden; }';
                document.getElementsByTagName('head')[0].appendChild(style);

                const emptyPages = Array.from({length: window.pageStart}).map(() => {
                    const emptyPage = document.createElement('div');
                    emptyPage.className = "empty-page";
                    emptyPage.textContent = "empty";
                    return emptyPage;
                });
                document.body.prepend(...emptyPages);
            }, options.initialPageNumber);
        }

        if (options.function) {
            const functionOptions = {
                polling: options.functionPolling,
                timeout: options.functionTimeout || options.timeout
            };
            await page.waitForFunction(options.function, functionOptions);
        }

        if (options.waitForSelector) {
            await page.waitForSelector(options.waitForSelector, options.waitForSelectorOptions ?? undefined);
        }

        if (options.selector) {
            let element;
            const index = options.selectorIndex || 0;
            if (index) {
                element = await page.$$(options.selector);
                if (!element.length || typeof element[index] === 'undefined') {
                    element = null;
                } else {
                    element = element[index];
                }
            } else {
                element = await page.$(options.selector);
            }
            if (element === null) {
                throw {type: 'ElementNotFound'};
            }

            options.clip = await element.boundingBox();
        }

        console.log(await getOutput(request, page));

        await closeBrowser();
    } catch (exception) {
        await closeBrowser();

        const output = await getOutput(request);

        if (exception.type === 'UnsuccessfulResponse') {
            output.exception = exception.toString();
            console.error(exception.status);
            console.log(JSON.stringify(output));
            process.exit(3);
        }

        output.exception = exception.toString();

        console.error(exception);
        console.log(JSON.stringify(output));

        if (exception.type === 'ElementNotFound') {
            process.exit(2);
        }

        process.exit(1);
    }
};

if (require.main === module) {
    callChrome();
}

exports.callChrome = callChrome;
