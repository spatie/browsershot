---
title: Passing environment variables to the browser
weight: 12
---

If you want to set custom environment variables which affect the browser instance you can use:

```php
Browsershot::url('https://example.com')
   ->setEnvironmentOptions(['TZ' => 'Pacific/Auckland'])
   ...
```

Values set here take precedence over variables with the same name in the environment of the Node process, such as `LANG` or `TZ` inherited from your server.
