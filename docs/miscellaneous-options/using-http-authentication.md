---
title: Using HTTP Authentication
weight: 23
---

You can provide credentials for HTTP authentication:

```php
Browsershot::url('https://example.com')
    ->authenticate('username', 'password')
   ...
```

The credentials are only given to the site of the given url, and to a proxy that asks for them. They are not given to other domains that are embedded in the page, or that the page redirects to. When using `html()`, use `setContentUrl()` to set the site.
