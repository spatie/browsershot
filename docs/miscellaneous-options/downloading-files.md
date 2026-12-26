---
title: Downloading files
weight: 27
---

By default, Chrome is not allowed to save files that a page wants to download. You can allow downloads by setting the `downloadBehavior` option of [Puppeteer](https://pptr.dev/api/puppeteer.downloadbehavior):

```php
Browsershot::url('https://example.com')
    ->setOption('downloadBehavior', ['policy' => 'allow', 'downloadPath' => '/path/to/downloads'])
   ...
```

This requires Puppeteer v23.9 or higher. Older versions ignore this option, and save downloads when you use `newHeadless()`.
