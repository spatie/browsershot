---
title: Disabling redirects
weight: 26
---

To avoid redirects to domains that are not allowed in your environment, or for security reasons you can disable HTTP redirects.

```php
Browsershot::url('http://www.spatie.be')
   ->disableRedirects()
   ...
```

This also blocks redirects by a script or a `<meta http-equiv="refresh">` tag. The page can still navigate after you interact with it, for example with `click()` or `type()`.

This option does not protect your internal network. A page can still request internal addresses in other ways, for example with an image or a script. If you render pages that you do not trust, block access to internal addresses in the network of the server that runs Chrome.
