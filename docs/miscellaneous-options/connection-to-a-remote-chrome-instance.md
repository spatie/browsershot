---
title: Connection to a remote chromium/chrome instance
weight: 6
---

If you have a remote endpoint for a running chromium/chrome instance, properly configured with the param --remote-debugging-port, you can connect to it using the method `setRemoteInstance`. You only need to specify it's ip and port (defaults are 127.0.0.1 and 9222 accordingly). If no instance is available at the given endpoint (instance crashed, restarting instance, etc), this will fallback to launching a chromium instance.

```php
Browsershot::url('https://example.com')
   ->setRemoteInstance('1.2.3.4', 9222)
   ...
```

## Connect with a browser WebSocket URL

If your browser service gives you a complete browser-level Chrome DevTools Protocol URL, pass it to `setWSEndpoint()`. Keep the path and query string intact. For a Chrome instance you manage, use the `webSocketDebuggerUrl` returned by `http://HOST:PORT/json/version`, as described in the [Puppeteer endpoint reference](https://pptr.dev/api/puppeteer.browser.wsendpoint).

```php
use Spatie\Browsershot\Browsershot;
use Spatie\Browsershot\Exceptions\RemoteConnectionException;
use Symfony\Component\Process\Exception\ProcessFailedException;

$endpoint = getenv('CHROME_CDP_URL');

if ($endpoint === false || $endpoint === '') {
    throw new \RuntimeException('Set CHROME_CDP_URL to a browser WebSocket URL.');
}

try {
    Browsershot::html('<!doctype html><h1>Remote Chrome</h1>')
        ->setContentUrl('https://example.com/')
        ->setWSEndpoint($endpoint)
        ->writeOptionsToFile()
        ->save('remote.png');
} catch (ProcessFailedException | RemoteConnectionException) {
    throw new \RuntimeException('Unable to capture the page with Chrome.');
}
```

The endpoint may contain credentials. `writeOptionsToFile()` keeps it out of the child process arguments on every platform, and the example reports an error without logging the raw connection exception.

`setContentUrl()` lets the remote browser render the supplied HTML without a shared filesystem. Relative assets still need to be reachable from Chrome. Browsershot closes the page it opened and disconnects, leaving the browser running.

Every render uses its own browser context, like an incognito window. Cookies and logins that are already present in the remote browser are not used, and nothing is kept for the next render. Use `useCookies()` to pass the cookies that a page needs.

On Browsershot 5.1 or later, add `throwOnRemoteConnectionError()` to fail the job if the remote connection fails. The default behavior allows Browsershot to fall back to launching Chrome locally.
