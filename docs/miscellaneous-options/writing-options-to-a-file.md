---
title: Writing options to a file
weight: 25
---

Browsershot passes the options to puppeteer through standard input. On Windows, and when you use a custom script with `setBinPath`, the options are passed as a command line argument.

When the amount of options in the command line becomes too big, Browsershot will fail because of an overflow of characters. Other users of the server may also be able to see command line arguments, including cookies and passwords. Browsershot can write the options to a file and pass that file to puppeteer to avoid both. Only the user that runs PHP can open the file.

```php
Browsershot::url('https://example.com')
   ->writeOptionsToFile()
   ...
```
