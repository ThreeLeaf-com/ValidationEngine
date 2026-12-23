# Changelog

This file lists the changes that affect applications that install this package.

## Unreleased

### Breaking changes

- PHP 8.2 is not supported. The package requires PHP 8.3.38 or later in the 8.3
  series, 8.4.29 or later in the 8.4 series, 8.5.14 or later in the 8.5 series,
  or 8.6.1 or later. Composer refuses an install on an older release, because the
  older releases do not have the
  [PHP security fixes of 17 December 2026](https://www.php.net/archive/2026.php#2026-12-17-1).
- Laravel 12 is not supported. The package is tested on Laravel 13 only. Composer
  does not check the Laravel version of your application, so upgrade the
  application to Laravel 13 before you update this package.
