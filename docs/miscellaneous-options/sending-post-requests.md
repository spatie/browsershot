---
title: Sending POST requests
weight: 14
---

By default, all requests sent using GET method. You can make POST request to the given url by using the `post` method.
Note: POST request sent using `application/x-www-form-urlencoded` content type.

```php
Browsershot::url('https://example.com')
    ->post(['foo' => 'bar'])
   ...
```

Browsershot encodes the names and values, so pass them as they are. Only the first request is a POST request. Images, scripts and frames on the page are requested as usual. When the site answers with a redirect that repeats the POST request on another domain, the request is blocked.
