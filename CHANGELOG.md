## 5.6.0 - 2026-12-26

This release contains security fixes. We recommend everyone to upgrade, especially when you render URLs or HTML that come from visitors.

### What's fixed

- Node is started directly, without a shell, on every platform. On Linux and macOS the options are passed through stdin, and temporary directories are only accessible by the user that runs PHP.
- Navigation headers, POST data and credentials are only sent to the site that is being rendered.
- POST data is URL encoded.
- `disableRedirects()` also covers redirects by scripts and meta tags. `blockDomains()` also covers WebSockets and hostnames with a trailing dot.
- Pages can not open new windows, or save downloads.
- Every render in a remote Chrome uses its own browser context.
- Collected console messages, page errors and requests are limited in size.

### Behavior to be aware of

- Logins that are already present in a remote Chrome are not used anymore. Pass the cookies with `useCookies()`.
- Navigation headers and credentials are not sent after a redirect to another domain, such as from `example.com` to `www.example.com`.
- When using `html()`, navigation headers and credentials need `setContentUrl()`.
- `post()` only applies to the first request. Do not encode the values yourself.
- `window.open()` does not work on a rendered page.
- Downloads can be allowed with `setOption('downloadBehavior', [...])`.
- `setIncludePath()` replaces environment variables such as `$PATH`, but does not support other shell syntax.
- Classes that override the protected methods that build the command may need changes.
- With `newHeadless()` or a remote Chrome, HTML passed to `html()` can be at most around 75 MB.

Denying downloads requires Puppeteer 23.9 or higher. Blocking WebSockets requires Node 24 and Puppeteer 24.42 or higher, and does not work in a remote Chrome.

See https://github.com/spatie/browsershot/pull/1001 for all changes.

**Full changelog**: https://github.com/spatie/browsershot/compare/5.5.5...5.6.0

## 5.5.5 - 2026-12-15

### What's fixed

Passing `0` to `setScreenshotType('jpeg', 0)` or `setScreenshotType('webp', 0)` now sends quality zero to Puppeteer instead of using its default quality.

Switching the same builder to PNG omits the unsupported quality option. Switching back to JPEG or WebP retains the selected quality. Screenshot defaults remain unchanged when no quality is supplied.

Thanks to @manch1915 for the fix in https://github.com/spatie/browsershot/pull/998.

**Full changelog**: https://github.com/spatie/browsershot/compare/5.5.4...5.5.5

## 5.5.4 - 2026-12-07

### What's fixed

Values passed to `setEnvironmentOptions()` now override inherited browser environment variables, including `LANG` and `TZ`. Variables that are not explicitly overridden remain available to the browser.

On Windows, names are matched case-insensitively, so an explicit `PATH` also replaces inherited `Path`. Inherited variables such as `SystemRoot` are preserved. Linux and macOS keep case-sensitive variable names.

Regression coverage checks the environment received by a spawned process and starts a real browser with empty and custom environment options on Windows and macOS, alongside the full Linux test matrix.

Thanks to @manch1915 for the fix in https://github.com/spatie/browsershot/pull/995.

**Full changelog**: https://github.com/spatie/browsershot/compare/5.5.3...5.5.4

## 5.5.3 - 2026-12-07

### What's Changed

* Reject URLs with a single-letter scheme (such as `c://`), which Chrome on Windows treats as a drive letter, by @freekmurze in https://github.com/spatie/browsershot/pull/997

Thanks to kian0417 for reporting this.

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.5.2...5.5.3

## 5.5.2 - 2026-11-30

### What's fixed

On Windows, `setNodeEnv()` now passes custom environment variables to the Node process, and `setNodeModulePath()` sets its `NODE_PATH`.

Custom environment variables take precedence over Browsershot's defaults, including `NODE_PATH`. Windows variable names are matched case-insensitively, so `PATH` overrides `Path`. Other inherited process environment variables remain available. Linux and macOS behavior is unchanged.

Added Windows and macOS CI coverage for environment propagation, inherited variables, custom values containing spaces and quotes, and `NODE_PATH` precedence. The full Linux PHP 8.2–8.6 test matrix also passed before merge.

Thanks to @manch1915 for the fix and regression tests in https://github.com/spatie/browsershot/pull/994.

**Full changelog**: https://github.com/spatie/browsershot/compare/5.5.1...5.5.2

## 5.5.1 - 2026-11-23

### Security fix: constructor URL validation bypass

Non-empty URLs passed to `new Browsershot($url)` now use the same validation as `Browsershot::url($url)` and `setUrl()`. This rejects local-file URLs, `view-source:` URLs, and malformed URLs before browser navigation.

Previously, the constructor assigned its URL without validation. Applications that passed attacker-controlled URLs to the constructor and returned rendered output could expose local files readable by the Chrome process.

Applications using the validated `Browsershot::url()` entry point were not affected by this constructor bypass. Empty construction and valid HTTP(S) URLs remain supported. Intentional local rendering through `htmlFromFilePath()` is unchanged. Browsershot is not a sandbox for untrusted content; applications must still isolate browser filesystem and network access.

Upgrade to 5.5.1 if your application accepts untrusted constructor URLs.

Thanks to Dickson at SEAL & CertiK for privately reporting the issue and proposing the fix.

### Verification

The seven rejection cases fail on the previous implementation and pass with the fix. The local suite passes all 167 tests with 241 assertions, including browser-backed PDF and screenshot tests.

### Changes

* Fix constructor URL validation bypass in https://github.com/spatie/browsershot/pull/992

**Full changelog**: https://github.com/spatie/browsershot/compare/5.5.0...5.5.1

## 5.5.0 - 2026-11-06

### Local file access controls for supplied HTML

Browsershot now blocks local file requests by default when rendering HTML passed to `html()` or `setHtml()`. The restriction is enforced on resolved browser requests, covering absolute filesystem paths, literal file URLs and file URLs constructed by JavaScript.

For trusted HTML that intentionally loads local assets, explicitly opt in:

```php
Browsershot::html($html)
    ->allowLocalFileAccess()
    ->savePdf("invoice.pdf");





```
Use `allowLocalFileAccess(false)` to restore the default restriction.

#### Compatibility and security

- Local images, stylesheets, scripts and iframes previously loaded through `html()` may now be missing from generated output unless local file access is explicitly enabled.
- Literal file URLs are blocked during rendering instead of being rejected by `html()`, allowing the fluent opt-in and plain text mentioning file URLs.
- `htmlFromFilePath()` retains its existing local-resource behavior. HTTP(S) resources and explicit content URLs retain their behavior.
- Only enable local file access for trusted HTML: Chrome can read any local file its process has permission to access. Browsershot is not a sandbox for untrusted content, and these controls do not prevent SSRF.

Includes regression tests for local-file disclosure payloads, plain-text file URLs, the one-time initial-document permission, local assets, opt-in revocation and HTTP resources. The local suite passed 157 tests with 228 assertions, and all PHP 8.2–8.6 CI matrix jobs passed before merge.

### What Changed

* Block local file access from supplied HTML by default in https://github.com/spatie/browsershot/pull/989
* Test PHP 8.6 with compatible Imagick in https://github.com/spatie/browsershot/pull/988

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.4.2...5.5.0

## 5.4.2 - 2026-10-26

Fix loading ESM-only Puppeteer when Node cannot load it with `require()`, including processes using `--no-experimental-require-module`.

Browsershot still prefers CommonJS loading, preserves global installations resolved through `NODE_PATH`, and retains named exports used by device emulation. PHP and Node requirements are unchanged.

The regression generates a real PDF and verifies its rendered text and emulated iPhone user agent. CI also refreshes apt package lists before installing `poppler-utils`.

### What's Changed

* Fall back to import() when Puppeteer can't be required by @MohannadElemary in https://github.com/spatie/browsershot/pull/986
* Update apt package lists before installing poppler-utils by @MohannadElemary in https://github.com/spatie/browsershot/pull/987

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.4.1...5.4.2

## 5.4.1 - 2026-10-19

Fix temporary HTML and options cleanup when browser execution or process setup fails, and clean up intermediate screenshots after failed image manipulations.

Browser integration tests now use deterministic local HTTP fixtures. CI adds Pest 5 on PHP 8.4–8.5 while retaining compatible test tooling for PHP 8.2–8.3; runtime PHP requirements are unchanged.

### What's Changed

* Fix typo in sysctl configuration instructions by @intrepidws in https://github.com/spatie/browsershot/pull/979
* Bump actions/checkout from 6 to 7 by @dependabot\[bot\] in https://github.com/spatie/browsershot/pull/980
* Remove duplicate packages from installation instructions by @stephensamra in https://github.com/spatie/browsershot/pull/981
* Fix temporary file cleanup when browser execution fails by @MohannadElemary in https://github.com/spatie/browsershot/pull/985

### New Contributors

* @stephensamra made their first contribution in https://github.com/spatie/browsershot/pull/981
* @MohannadElemary made their first contribution in https://github.com/spatie/browsershot/pull/985

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.4.0...5.4.1

## 5.4.0 - 2026-05-26

### What's Changed

* feat: Add evaluateOnNewDocument support by @vinitkadam03 in https://github.com/spatie/browsershot/pull/978

### New Contributors

* @vinitkadam03 made their first contribution in https://github.com/spatie/browsershot/pull/978

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.3.0...5.4.0

## 5.3.0 - 2026-04-27

### What's Changed

* Update requirements.md by @colinmackinlay in https://github.com/spatie/browsershot/pull/973
* Bump dependabot/fetch-metadata from 2.5.0 to 3.0.0 by @dependabot\[bot\] in https://github.com/spatie/browsershot/pull/974
* Bump dependabot/fetch-metadata from 3.0.0 to 3.1.0 by @dependabot\[bot\] in https://github.com/spatie/browsershot/pull/976
* feat: Use only request interception when needed by @kissifrot in https://github.com/spatie/browsershot/pull/975

### New Contributors

* @kissifrot made their first contribution in https://github.com/spatie/browsershot/pull/975

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.2.3...5.3.0

## 5.2.3 - 2026-02-18

- Allow http(s) URLs to localhost in HTML (fixes false positive with Vite dev server)

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.2.2...5.2.3

## 5.2.2 - 2026-02-10

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.2.1...5.2.2

## 5.2.1 - 2026-02-09

### What's Changed

* Bump dependabot/fetch-metadata from 2.4.0 to 2.5.0 by @dependabot\[bot\] in https://github.com/spatie/browsershot/pull/968
* Fix #970: Block local file read bypasses via UNC paths and protocol-relative URLs by @freekmurze in https://github.com/spatie/browsershot/pull/972

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.2.0...5.2.1

## 5.2.0 - 2025-12-22

### What's Changed

* Fix installation command for Forge dependencies in requirements.md by @ndeblauw in https://github.com/spatie/browsershot/pull/962
* Fix installation instructions in requirements by @ndeblauw in https://github.com/spatie/browsershot/pull/965
* Ability to set node env variables by @fdemb in https://github.com/spatie/browsershot/pull/964
* fix(bin/browser.cjs): polyfill global ReadableStream using stream/web by @SUXUMI in https://github.com/spatie/browsershot/pull/955

### New Contributors

* @ndeblauw made their first contribution in https://github.com/spatie/browsershot/pull/962
* @fdemb made their first contribution in https://github.com/spatie/browsershot/pull/964
* @SUXUMI made their first contribution in https://github.com/spatie/browsershot/pull/955

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.1.1...5.2.0

## 5.1.1 - 2025-11-26

### What's Changed

* Added Symfony 8 support to all symfony/* packages. by @thecaliskan in https://github.com/spatie/browsershot/pull/959
* Bump actions/checkout from 5 to 6 by @dependabot\[bot\] in https://github.com/spatie/browsershot/pull/960

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.1.0...5.1.1

## 5.1.0 - 2025-11-17

### What's Changed

* Fix: Properly escape Node and NPM binary paths (support paths containing spaces) by @salahhusa9 in https://github.com/spatie/browsershot/pull/958
* Bump stefanzweifel/git-auto-commit-action from 6 to 7 by @dependabot\[bot\] in https://github.com/spatie/browsershot/pull/949
* feat: throwOnRemoteConnectionError  by @damiantw in https://github.com/spatie/browsershot/pull/956
* tests: add tests for PHP 8.5 by @Chris53897 in https://github.com/spatie/browsershot/pull/957

### New Contributors

* @salahhusa9 made their first contribution in https://github.com/spatie/browsershot/pull/958
* @damiantw made their first contribution in https://github.com/spatie/browsershot/pull/956
* @Chris53897 made their first contribution in https://github.com/spatie/browsershot/pull/957

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.11...5.1.0

## 5.0.11 - 2025-10-08

### What's Changed

* Bump aglipanci/laravel-pint-action from 2.5 to 2.6 by @dependabot\[bot\] in https://github.com/spatie/browsershot/pull/942
* Docs: Highlight node/npm binary example correctly by @duncanmcclean in https://github.com/spatie/browsershot/pull/944
* Update issue template by @AlexVanderbist in https://github.com/spatie/browsershot/pull/946
* Enable click with non-CSS selectors by @bessone in https://github.com/spatie/browsershot/pull/948
* Bump actions/checkout from 4 to 5 by @dependabot\[bot\] in https://github.com/spatie/browsershot/pull/945
* Bump stefanzweifel/git-auto-commit-action from 5 to 6 by @dependabot\[bot\] in https://github.com/spatie/browsershot/pull/939

### New Contributors

* @duncanmcclean made their first contribution in https://github.com/spatie/browsershot/pull/944
* @AlexVanderbist made their first contribution in https://github.com/spatie/browsershot/pull/946

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.10...5.0.11

## 5.0.10 - 2025-05-15

### What's Changed

* Fix | Check that response().frame() is not null by @Dan-Hike in https://github.com/spatie/browsershot/pull/924
* Bump dependabot/fetch-metadata from 2.3.0 to 2.4.0 by @dependabot in https://github.com/spatie/browsershot/pull/936
* Fix handling of page errors with value `null` by @rado-h in https://github.com/spatie/browsershot/pull/935

### New Contributors

* @Dan-Hike made their first contribution in https://github.com/spatie/browsershot/pull/924
* @rado-h made their first contribution in https://github.com/spatie/browsershot/pull/935

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.9...5.0.10

## 5.0.9 - 2025-04-28

### What's Changed

* run-tests: disable app armor restrictions by @vintagesucks in https://github.com/spatie/browsershot/pull/923
* Apply selector after wait for selector/function instead of before by @itsgoingd in https://github.com/spatie/browsershot/pull/932

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.8...5.0.9

## 5.0.8 - 2025-02-17

### What's Changed

* support `chrome-headless-shell` (old headless mode) by @vintagesucks in https://github.com/spatie/browsershot/pull/918

### New Contributors

* @vintagesucks made their first contribution in https://github.com/spatie/browsershot/pull/918

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.7...5.0.8

## 5.0.7 - 2025-02-14

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.6...5.0.7

## 5.0.6 - 2025-02-10

### What's Changed

* Bump dependabot/fetch-metadata from 2.2.0 to 2.3.0 by @dependabot in https://github.com/spatie/browsershot/pull/917
* Bump aglipanci/laravel-pint-action from 2.4 to 2.5 by @dependabot in https://github.com/spatie/browsershot/pull/919
* HTML entity decode for setHTML by @Elleuch-x1 in https://github.com/spatie/browsershot/pull/921

### New Contributors

* @Elleuch-x1 made their first contribution in https://github.com/spatie/browsershot/pull/921

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.5...5.0.6

## 5.0.5 - 2024-12-30

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.4...5.0.5

## 5.0.4 - 2024-12-30

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.3...5.0.4

## 5.0.3 - 2024-12-16

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.2...5.0.3

## 5.0.2 - 2024-12-13

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.1...5.0.2

## 5.0.1 - 2024-12-11

**Full Changelog**: https://github.com/spatie/browsershot/compare/5.0.0...5.0.1

## 5.0.0 - 2024-11-25

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.4.0...5.0.0

### Breaking Changes

* **Requires Puppeteer version 23.0 or higher!**

### What's Changed

* Add support for media features by @alexwass-lr in https://github.com/spatie/browsershot/pull/890
* Update obsolete devices API by @alexwass-lr in https://github.com/spatie/browsershot/pull/891
* Fixed `ignoreHttpsErrors()` method by @PHLAK in https://github.com/spatie/browsershot/pull/899

### New Contributors

* @alexwass-lr made their first contribution in https://github.com/spatie/browsershot/pull/890

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.3.1...5.0.0

## 4.3.1 - 2024-11-25

### What's Changed

* Update setting-the-timeout.md by @koernchen02 in https://github.com/spatie/browsershot/pull/889
* Fix await browser close by @clementmas in https://github.com/spatie/browsershot/pull/896
* fix disableCaptureURLS by @ziaratban in https://github.com/spatie/browsershot/pull/873
* Add check for `file:/` URL fetching by @JaredPage in https://github.com/spatie/browsershot/pull/881
* Added the ability to disable redirects via the `disableRedirects` method by @JaredPage in https://github.com/spatie/browsershot/pull/881

### New Contributors

* @koernchen02 made their first contribution in https://github.com/spatie/browsershot/pull/889
* @JaredPage made their first contribution in https://github.com/spatie/browsershot/pull/881

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.3.0...4.3.1

## 4.3.0 - 2024-08-22

### What's Changed

* Fix empty PDF issue with Puppeteer ^23.0.0  by @JeppeKnockaert in https://github.com/spatie/browsershot/pull/876

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.2.1...4.3.0

## 4.2.1 - 2024-08-20

Revert changes of 4.2.1 because PDFs do not render correctly anymore (see https://github.com/spatie/laravel-pdf/issues/175)

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.2.0...4.2.1

## 4.2.0 - 2024-08-20

### What's Changed

* Add options to set protocol timeout by @zarulizham in https://github.com/spatie/browsershot/pull/865
* Update Laravel Forge instructions.md by @mchev in https://github.com/spatie/browsershot/pull/872
* Correctly respond to disableCaptureURLS option by @bluesheep100 in https://github.com/spatie/browsershot/pull/871
* add disableCaptureURLs() document by @ziaratban in https://github.com/spatie/browsershot/pull/864
* Update handling of browser output for Puppeteer ^23.0.0 by @bluesheep100 in https://github.com/spatie/browsershot/pull/870

### New Contributors

* @zarulizham made their first contribution in https://github.com/spatie/browsershot/pull/865
* @mchev made their first contribution in https://github.com/spatie/browsershot/pull/872
* @bluesheep100 made their first contribution in https://github.com/spatie/browsershot/pull/871

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.1.3...4.2.0

## 4.1.3 - 2024-07-15

### What's Changed

* option to disable the capturing request by @ziaratban in https://github.com/spatie/browsershot/pull/861

### New Contributors

* @ziaratban made their first contribution in https://github.com/spatie/browsershot/pull/861

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.1.2...4.1.3

## 4.1.2 - 2024-07-15

### What's Changed

* Bump dependabot/fetch-metadata from 2.1.0 to 2.2.0 by @dependabot in https://github.com/spatie/browsershot/pull/860
* Fix - Clean up the temporary options file when browser was called successfully by @Ardenexal in https://github.com/spatie/browsershot/pull/863

### New Contributors

* @Ardenexal made their first contribution in https://github.com/spatie/browsershot/pull/863

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.1.1...4.1.2

## 4.1.1 - 2024-07-03

### What's Changed

* Issue with Windows temp path fixed by @SyedMuradAliShah in https://github.com/spatie/browsershot/pull/858

### New Contributors

* @SyedMuradAliShah made their first contribution in https://github.com/spatie/browsershot/pull/858

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.1.0...4.1.1

## 4.1.0 - 2024-06-12

### What's Changed

* Prevent taking screenshots twice by @clementmas in https://github.com/spatie/browsershot/pull/849

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.0.5...4.1.0

## 4.0.5 - 2024-06-04

### What's Changed

* Fix save method if there are no image manipulations by @moisish in https://github.com/spatie/browsershot/pull/847

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.0.4...4.0.5

## 4.0.4 - 2024-05-24

### What's Changed

* Fixing `spatie/image`'s dependant bot alerts issues in `composer.lock` by @thanosalexandris in https://github.com/spatie/browsershot/pull/846

### New Contributors

* @thanosalexandris made their first contribution in https://github.com/spatie/browsershot/pull/846

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.0.3...4.0.4

## 4.0.3 - 2024-05-21

### What's Changed

* Fix redirect history test by @niclas-timm in https://github.com/spatie/browsershot/pull/836
* Bump aglipanci/laravel-pint-action from 2.3.1 to 2.4 by @dependabot in https://github.com/spatie/browsershot/pull/838
* Bump dependabot/fetch-metadata from 2.0.0 to 2.1.0 by @dependabot in https://github.com/spatie/browsershot/pull/841
* Update installation instructions for nodejs + Puppeteer by @benholmen in https://github.com/spatie/browsershot/pull/843
* Fix generation of large PDFs by @clementmas in https://github.com/spatie/browsershot/pull/827

### New Contributors

* @benholmen made their first contribution in https://github.com/spatie/browsershot/pull/843

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.0.2...4.0.3

## 4.0.2 - 2024-04-01

### What's Changed

* Update node version by @alnutile in https://github.com/spatie/browsershot/pull/830
* Bump dependabot/fetch-metadata from 1.6.0 to 2.0.0 by @dependabot in https://github.com/spatie/browsershot/pull/832
* Replace waitForTimeout by @niclas-timm in https://github.com/spatie/browsershot/pull/834

### New Contributors

* @alnutile made their first contribution in https://github.com/spatie/browsershot/pull/830
* @niclas-timm made their first contribution in https://github.com/spatie/browsershot/pull/834

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.0.1...4.0.2

## 4.0.1 - 2024-01-02

### What's Changed

* Bump aglipanci/laravel-pint-action from 2.3.0 to 2.3.1 by @dependabot in https://github.com/spatie/browsershot/pull/809
* \[Fix\] Change `screenshotQuality` property type to integer by @orkhanahmadov in https://github.com/spatie/browsershot/pull/810

**Full Changelog**: https://github.com/spatie/browsershot/compare/4.0.0...4.0.1

## 4.0.0 - 2023-12-29

- modernize codebase
- made dependency on spatie/image optional

## 3.61.0 - 2023-12-21

### What's Changed

* Adding a taggedPdf option by @ntaylor-86 in https://github.com/spatie/browsershot/pull/804

### New Contributors

* @ntaylor-86 made their first contribution in https://github.com/spatie/browsershot/pull/804

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.60.2...3.61.0

## 3.60.2 - 2023-12-18

### What's Changed

* Allow symfony/process 7.x by @thecaliskan in https://github.com/spatie/browsershot/pull/803

### New Contributors

* @thecaliskan made their first contribution in https://github.com/spatie/browsershot/pull/803

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.60.1...3.60.2

## 3.60.1 - 2023-11-28

### What's Changed

* fixing ?? syntax with ternary by @Chetanp23 in https://github.com/spatie/browsershot/pull/795

### New Contributors

* @Chetanp23 made their first contribution in https://github.com/spatie/browsershot/pull/795

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.60.0...3.60.1

## 3.60.0 - 2023-11-16

### What's Changed

- Added getOutput method for full output data access on any request by @vitorsemeano in https://github.com/spatie/browsershot/pull/780

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.59.0...3.60.0

## 3.59.0 - 2023-10-09

### What's Changed

- Update return types by @lamberttraccard in https://github.com/spatie/browsershot/pull/766
- Update requirements.md for Forge provisioning by @colinmackinlay in https://github.com/spatie/browsershot/pull/777
- Test against php 8.3 by @sergiy-petrov in https://github.com/spatie/browsershot/pull/781
- Add waitForSelector() by @shadoWalker89 in https://github.com/spatie/browsershot/pull/715
- Drop support for PHP 7

### New Contributors

- @lamberttraccard made their first contribution in https://github.com/spatie/browsershot/pull/766
- @colinmackinlay made their first contribution in https://github.com/spatie/browsershot/pull/777
- @sergiy-petrov made their first contribution in https://github.com/spatie/browsershot/pull/781

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.58.2...3.59.0

## 3.58.2 - 2023-07-27

### What's Changed

- Let Symfony/process handle the command escape on Windows by @EmanueleCoppola in https://github.com/spatie/browsershot/pull/757
- Cleanup temporary html files by @angelej in https://github.com/spatie/browsershot/pull/735

### New Contributors

- @angelej made their first contribution in https://github.com/spatie/browsershot/pull/735

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.58.1...3.58.2

## 3.58.1 - 2023-07-19

### What's Changed

- Redirect History: Update docs by @bessone in https://github.com/spatie/browsershot/pull/748
- Bump dependabot/fetch-metadata from 1.5.1 to 1.6.0 by @dependabot in https://github.com/spatie/browsershot/pull/749
- Fix Windows command escaping by @EmanueleCoppola in https://github.com/spatie/browsershot/pull/756

### New Contributors

- @EmanueleCoppola made their first contribution in https://github.com/spatie/browsershot/pull/756

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.58.0...3.58.1

## 3.58.0 - 2023-06-30

### What's Changed

- Read redirect history by @bessone in https://github.com/spatie/browsershot/pull/747

### New Contributors

- @bessone made their first contribution in https://github.com/spatie/browsershot/pull/747

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.57.8...3.58.0

## 3.57.8 - 2023-06-28

### What's Changed

- Fix node command error caused by type: module in package.json by @osbre in https://github.com/spatie/browsershot/pull/740

### New Contributors

- @osbre made their first contribution in https://github.com/spatie/browsershot/pull/740

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.57.7...3.57.8

## 3.57.7 - 2023-06-09

### What's Changed

- A word was missing by @sdebacker in https://github.com/spatie/browsershot/pull/704
- Devices url for puppeteer has changed by @Skullbock in https://github.com/spatie/browsershot/pull/706
- Bump dependabot/fetch-metadata from 1.3.5 to 1.3.6 by @dependabot in https://github.com/spatie/browsershot/pull/708
- Fix link to Puppeteer devices in creating-images.md by @kriiv in https://github.com/spatie/browsershot/pull/709
- Bump dependabot/fetch-metadata from 1.3.6 to 1.4.0 by @dependabot in https://github.com/spatie/browsershot/pull/726
- Update creating-images.md by @adityadees in https://github.com/spatie/browsershot/pull/732
- Bump dependabot/fetch-metadata from 1.4.0 to 1.5.1 by @dependabot in https://github.com/spatie/browsershot/pull/737

### New Contributors

- @sdebacker made their first contribution in https://github.com/spatie/browsershot/pull/704
- @Skullbock made their first contribution in https://github.com/spatie/browsershot/pull/706
- @kriiv made their first contribution in https://github.com/spatie/browsershot/pull/709
- @adityadees made their first contribution in https://github.com/spatie/browsershot/pull/732

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.57.6...3.57.7

## 3.57.6 - 2023-01-03

### What's Changed

- Docs: Use setEnvironmentOptions to set Browser Language by @stefanzweifel in https://github.com/spatie/browsershot/pull/701

### New Contributors

- @stefanzweifel made their first contribution in https://github.com/spatie/browsershot/pull/701

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.57.5...3.57.6

## 3.57.5 - 2022-12-05

### What's Changed

- Add PHP 8.2 Tests Support by @patinthehat in https://github.com/spatie/browsershot/pull/688
- Add Dependabot Automation by @patinthehat in https://github.com/spatie/browsershot/pull/689
- Bump actions/checkout from 2 to 3 by @dependabot in https://github.com/spatie/browsershot/pull/690
- Fixed exception message by @PHLAK in https://github.com/spatie/browsershot/pull/692

### New Contributors

- @patinthehat made their first contribution in https://github.com/spatie/browsershot/pull/688
- @dependabot made their first contribution in https://github.com/spatie/browsershot/pull/690
- @PHLAK made their first contribution in https://github.com/spatie/browsershot/pull/692

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.57.4...3.57.5

## 3.57.4 - 2022-11-21

### What's Changed

- Allow user to explicitly use a local file for html content. by @daum in https://github.com/spatie/browsershot/pull/687

### New Contributors

- @daum made their first contribution in https://github.com/spatie/browsershot/pull/687

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.57.3...3.57.4

## 3.57.3 - 2022-10-25

- Do not allow `file://` to be used

## 3.57.2 - 2022-08-19

### What's Changed

- Prevent double request interception on POST by @JeppeKnockaert in https://github.com/spatie/browsershot/pull/664

### New Contributors

- @JeppeKnockaert made their first contribution in https://github.com/spatie/browsershot/pull/664

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.57.1...3.57.2

## 3.57.1 - 2022-08-03

### What's Changed

- Enable writeOptionsToFile for Windows by @moisish in https://github.com/spatie/browsershot/pull/660

### New Contributors

- @moisish made their first contribution in https://github.com/spatie/browsershot/pull/660

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.57.0...3.57.1

## 3.57.0 - 2022-06-28

### What's Changed

- Set custom temp path by @mtawil in https://github.com/spatie/browsershot/pull/648

### New Contributors

- @mtawil made their first contribution in https://github.com/spatie/browsershot/pull/648

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.56.0...3.57.0

## 3.56.0 - 2022-06-21

- add `failedRequests` method

## 3.55.0 - 2022-06-13

### What's Changed

- Add console messages method by @freekmurze in https://github.com/spatie/browsershot/pull/641

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.54.0...3.55.0

## 3.54.0 - 2022-05-19

## What's Changed

- Added method setContentUrl to set url when using html method by @vitorsemeano in https://github.com/spatie/browsershot/pull/635

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.53.0...3.54.0

## 3.53.0 - 2022-05-09

## What's Changed

- Add support for `omitBackground` by @Ugoku in https://github.com/spatie/browsershot/pull/629
- Ability to set initial page Number for template Headers by @leonelvsc in https://github.com/spatie/browsershot/pull/632

## New Contributors

- @Ugoku made their first contribution in https://github.com/spatie/browsershot/pull/629
- @leonelvsc made their first contribution in https://github.com/spatie/browsershot/pull/632

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.52.6...3.53.0

## 3.52.6 - 2022-04-06

## What's Changed

- Fixed issue Error: Request is already handled! in NodeJs v17.8.0 by @webaddicto in https://github.com/spatie/browsershot/pull/623

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.52.5...3.52.6

## 3.52.5 - 2022-04-04

## What's Changed

- Update savePdf to comply with 50eae92 by @marksalmon in https://github.com/spatie/browsershot/pull/622

## New Contributors

- @marksalmon made their first contribution in https://github.com/spatie/browsershot/pull/622

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.52.4...3.52.5

## 3.52.4 - 2022-04-01

## What's Changed

- Improve exception output when output file is missing
- Use function arguments for `mobile` and `touch` by @orkhanahmadov in https://github.com/spatie/browsershot/pull/610
- Update Puppeteer GitHub link by @ioanschmitt in https://github.com/spatie/browsershot/pull/598
- Add missing 'to' by @ioanschmitt in https://github.com/spatie/browsershot/pull/599
- Fix typo by @noreason in https://github.com/spatie/browsershot/pull/604
- PHPUnit to Pest Converter by @freekmurze in https://github.com/spatie/browsershot/pull/611

## New Contributors

- @ioanschmitt made their first contribution in https://github.com/spatie/browsershot/pull/598
- @noreason made their first contribution in https://github.com/spatie/browsershot/pull/604
- @orkhanahmadov made their first contribution in https://github.com/spatie/browsershot/pull/610

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.52.3...3.52.4

## 3.52.3 - 2021-12-17

## What's Changed

- Adding compatibility to Symfony 6 by @spackmat in https://github.com/spatie/browsershot/pull/589

## New Contributors

- @spackmat made their first contribution in https://github.com/spatie/browsershot/pull/589

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.52.2...3.52.3

## 3.52.2 - 2021-12-14

- Add debug output to vague `CouldNotTakeBrowsershot` exception

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.52.1...3.52.2

## 3.52.1 - 2021-11-24

## What's Changed

- Fix Apple Silicon Path Issue by @aerni in https://github.com/spatie/browsershot/pull/581

## New Contributors

- @aerni made their first contribution in https://github.com/spatie/browsershot/pull/581

**Full Changelog**: https://github.com/spatie/browsershot/compare/3.52.0...3.52.1

## Changelog

All notable changes to `Browsershot` will be documented in this file

## 3.52.0 - 2021-10-27

- Prevent unsuccessful response by @mikaelpopowicz in https://github.com/spatie/browsershot/pull/576

## 3.51.0 - 2021-10-27

- 🚀 Support PHP 8.1 by @Nielsvanpach in https://github.com/spatie/browsershot/pull/567
- Fix incorrect method reference in README by @intrepidws in https://github.com/spatie/browsershot/pull/570

## 3.50.2 - 2021-09-22

- fix `blockDomains` and `blockUrls` methods (#564)

## 3.50.1 - 2021-08-27

- fix browser.js to only abort or continue the request once (#548)

## 3.50.0 - 2021-08-21

- added functionality to only send headers with navigational requests (#542)

## 3.49.0 - 2021-08-05

- add support for the --user-data-dir flag (#540)

## 3.48.0 - 2021-07-28

- support spatie/image v2

## 3.47.0 - 2021-06-10

- re-add support for symfony/process:^4.2

## 3.46.0 - 2021-05-24

- add `base64pdf` method (#512)

## 3.45.0 - 2021-04-20

- add ability to make POST requests (#496)

## 3.44.1. - 2021-04-09

- bump temporary-directory to version 2.0 (#495)

## 3.44.0 - 2021-02-05

- add scale option (#478)

## 3.43.0 - 2021-01-29

- add support for scale option in PDF (#478)

## 3.42.0 - 2021-01-11

- introduce a selectorIndex to bypass querySelector restrictions (#468)

## 3.41.2 - 2020-12-27

- improve local require for puppeteer (#461)

## 3.41.1 - 2020-12-08

- replace `waitFor` with `waitForTimeout` (#452)

## 3.41.0 - 2020-19-11

- adding ability to pass envars to browser instance (#448)

## 3.40.3 - 2020-11-12

- add support for PHP 8

## 3.40.2 - 2020-11-11

- revert changes from previous version

## 3.40.1 - 2020-11-06

- prevent local files from being rendered

## 3.40.0 - 2020-10-07

- added `base64Screenshot`

## 3.39.0 - 2020-09-24

- add `usePipe` to use pipe instead of WebSocket (#423)

## 3.38.0 - 2020-09-22

- pass puppeteer to `callChrome()` (#399)

## 3.37.2 - 2020-07-22

- Replace emulateMedia call with emulateMediaType (#411)

## 3.37.1 - 2020-07-09

- account for the removal of require('puppeteer/DeviceDescriptors') (#406)

## 3.37.0 - 2020-06-17

- get the list of triggered requests (#402)

## 3.36.0 - 2020-04-19

- add use of WS Endpoint option (#390)

## 3.35.0 - 2020-03-03

- adds `blockUrls` and `blockDomains`

## 3.34.10 - 2020-01-04

- adds disableImages method to prevent images from loading (#362)

## 3.33.1 - 2019-11-24

- allow symfony 5 components

## 3.33.0 - 2019-10-17

- allow to connect to remote chromium instance (#341)

## 3.32.1 - 2019-08-02

- fix screenshots not deleting temporary files on the filesystem

## 3.32.0 - 2019-07-19

- add support for HTTP authentication

## 3.31.1 - 2019-07-19

- fix screenshot image manipulations

## 3.31.0 - 2019-06-20

- allow to specify the cookie domain

## 3.30.0 - 2019-06-07

- allow JavaScript to be disabled

## 3.29.0 - 2019-04-24

- add `addChromiumArguments`

## 3.28.0 - 2019-03-29

- add `selectOption`

## 3.27.0 - 2019-03-11

- `paperSize` and `margins` can now use custom units

## 3.26.3 - 2019-02-06

- add `writeOptionsToFile`

## 3.26.2 - 2019-02-01

- fix for setting cookies

## 3.26.1 - 2019-01-10

- update lower deps

## 3.26.0 - 2018-10-18

- new methods `addStyleTag` and `device` added
- fixed a bug where chrome would not shut down properly

## 3.25.1 - 2018-10-08

- improve compatibilty with W-w-windows

## 3.25.0 - 2018-09-02

- add `type`

## 3.24.0 - 2018-08-05

- add `useCookies`

## 3.23.1 - 2018-07-12

- improve compatibility with Windows

## 3.23.0 - 2018-07-12

- added `waitForFunction`

## 3.22.1 - 2018-04-20

- better handling of timeouts

## 3.22.0 - 2018-04-18

- add `evaluate`

## 3.21.0 - 2018-04-13

- add `setScreenshotType`

## 3.20.1 - 2018-04-13

- fix typehint in `emulateMedia`
- drop PHP 7.0 support

## 3.20.0 - 2018-04-13

- add `click`

## 3.19.0 - 2018-04-03

- add `setExtraHttpHeaders`

### 3.18.0 - 2018-03-28

- add support for taking screenshot of an element using a selector

### 3.17.0 - 2018-02-22

- add support for custom binary/browser script

### 3.16.1 - 2018-02-08

- support symfony ^4.0
- support phpunit ^7.0

### 3.16.0 - 2018-01-28

- add `waitUntilNetworkIdle`

### 3.15.0 - 2018-01-20

- add ability to set sustom header and footer

### 3.14.1 - 2017-12-24

- update dep on `spatie/image`

### 3.14.0 - 2017-12-10

- add `setChromePath`

### 3.13.0 - 2017-12-07

- add ability to set node module path
- add ability to output directory to the browser

### 3.12.0 - 2017-11-20

- add `setDelay`

### 3.11.1 - 2017-11-18

- improve error handling for when no extension is provided

### 3.11.0 - 2017-11-16

- add `setOption`
- refactor internals

### 3.10.0 - 2017-11-13

- add `setProxyServer`

### 3.9.0 - 2017-11-13

- add `dismissDialogs`

### 3.8.1 - 2017-11-10

- move snapshot package to dev-deps

### 3.8.0 - 2017-11-07

- allow the use of the 'omitBackground' option when capturing screenshots

### 3.7.0 - 2017-10-31

- add docblocks for static constructors to support IDE autocompletion

### 3.6.0 - 2017-10-31

- make `paperSize` use floats instead of integers, addressing US paper sizes

### 3.5.0 - 2017-10-28

- add `mobile` and `touch` functions

### 3.4.0 - 2017-10-27

- add `ignoreHttpsErrors`

### 3.3.1 - 2017-10-26

- fix default npm path

### 3.3.0 - 2017-10-25

- add `noSandbox`

### 3.2.1 - 2017-10-25

- fix setting margins

### 3.2.0 - 2017-10-18

- add `setNetworkIdleTimeout`

### 3.1.0 - 2017-10-18

- make node and npm paths configurable
- improved out of the box experience for Laravel Valet users

### 3.0.0 - 2017-10-16

- use Puppeteer to call Chrome
- add various options enabled by using Puppeteer

### 2.4.2 - 2017-12-24

- update dep on `spatie/image`

### 2.4.1 - 2017-09-27

- add the default path for linux Chromium users

### 2.4.0 - 2017-09-21

- add `bodyHtml` method

### 2.3.0 - 2017-09-19

- add high pixel density support

### 2.2.0 - 2017-08-31

- add support for directly converting some html

### 2.1.0 - 2017-08-06

- add support for saving `pdf`s

### 2.0.3 - 2017-07-05

- lower `symfony/process` requirement

### 2.0.2 - 2017-07-05

- security improvements
- clean up unneeded files

### 2.0.1 - 2017-07-04

- add support for urls with special characters

### 2.0.0 - 2017-07-03

- complete rewrite
- ditch PhantomJS is favour of headless Chrome

### 1.9.1 - 2017-06-02

- fix error message

### 1.7.0 - 2017-05-13

- added support MacOS

### 1.8.0 - 2017-04-27

- added support for setting a custom user agent

### 1.8.0 - 2017-04-27

- added support for setting a custom user agent

### 1.7.0 - 2017-03-14

- added support for W w w windows

### 1.6.0 - 2017-01-02

- added support for some more extensions

### 1.5.4 - 2016-12-17

- make `width` protected

### 1.5.3 - 2016-11-12

- Fix width issues

### 1.5.2 - 2016-08-18

- Upgrade `phantomjs` binary

### 1.5.1 - 2016-04-25

- Fixed a bug where phantomjs keeps on rendering until the end of time

### 1.5.0

- Added a method to set the background color

### 1.4.0

- Added timeout parameter

### 1.3.0

- Added quality parameter
