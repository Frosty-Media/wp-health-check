# WordPress Health Check

![WordPress Health Check](.github/wp-health-check.jpg?raw=true "WordPress Health Check")

[![PHP from Packagist](https://img.shields.io/packagist/php-v/Frosty-Media/wp-health-check.svg)]()
[![Latest Stable Version](https://img.shields.io/packagist/v/Frosty-Media/wp-health-check.svg)](https://packagist.org/packages/Frosty-Media/wp-health-check)
[![Total Downloads](https://img.shields.io/packagist/dt/Frosty-Media/wp-health-check.svg)](https://packagist.org/packages/Frosty-Media/wp-health-check)
[![License](https://img.shields.io/packagist/l/Frosty-Media/wp-health-check.svg)](https://packagist.org/Frosty-Media/wp-health-check)
![Build Status](https://github.com/Frosty-Media/wp-health-check/actions/workflows/main.yml/badge.svg)

A health check endpoint for WordPress that **doesn't depend on WordPress fully loading**.

It's a single PHP file in your web root, not a plugin. It loads WordPress with
[`SHORTINIT`](https://developer.wordpress.org/reference/files/wp-settings.php/), which stops right after the
database connection (including a `db.php` drop-in such as LudicrousDB or HyperDB) and the object cache (including
an `object-cache.php` drop-in). Plugins, mu-plugins and the theme never load, so:

- a plugin that fatals takes down your pages, but not your health check: it still reports the database and cache;
- a probe costs a database round trip, not a full page load;
- when WordPress *can't* boot (database down, maintenance mode, a broken drop-in), you get a JSON `503` saying why,
  instead of an HTML error page.

## Installation

```bash
composer require frosty-media/wp-health-check
```

Add the installer to your root `composer.json`, so the entry file is (re)written on every install and update:

```json
{
  "scripts": {
    "post-install-cmd": ["FrostyMedia\\WpHealthCheck\\Composer\\Installer::install"],
    "post-update-cmd": ["FrostyMedia\\WpHealthCheck\\Composer\\Installer::install"]
  }
}
```

It writes `health-check.php` into your web root, with paths to `vendor/autoload.php` and `wp-load.php`
worked out for your layout. If your web root isn't the project root, or WordPress lives in a subdirectory
(e.g. [Bedrock](https://roots.io/bedrock/)), say so in `extra` (paths are relative to the project root):

```json
{
  "extra": {
    "wp-health-check": {
      "web-root": "web",
      "wp-load": "web/wp/wp-load.php",
      "filename": "health-check.php"
    }
  }
}
```

| Option | Default |
|---|---|
| `web-root` | `.` |
| `wp-load` | `{web-root}/wp-load.php` |
| `filename` | `health-check.php` |

Prefer not to run Composer scripts? Copy the generated file's pattern by hand: require the autoloader, call
`HealthCheck::fromGlobals()` and `->beforeWordPress()`, require `wp-load.php`, then call `->respond()`.
WordPress must be loaded at file scope (not inside a function), as `wp-load.php` expects.

## Usage

| Request | What runs | Use it for |
|---|---|---|
| `GET /health-check.php?live` | PHP only; WordPress isn't loaded. | Liveness: is PHP answering? |
| `GET /health-check.php` | `SHORTINIT` boot, then the checks below. | Readiness: point your load balancer here. |
| `GET /health-check.php?verbose` + `X-Health-Check-Token` header | Readiness, plus diagnostic `details`. | Debugging. |

Add `?pretty` for indented JSON. `HEAD` requests get headers only. Responses are never cached.

### Checks

| Check | FAIL (503) | WARN (200) |
|---|---|---|
| `database` | `SELECT 1` fails. | |
| `schema` | WordPress isn't installed. | The database needs an upgrade (`db_version` behind the code), or is ahead of it (a rollback). |
| `object_cache` | | An external object cache doesn't return a value that was just set. |
| `response_time` | | The request took over 4 seconds. |
| `bootstrap` | WordPress exited before the checks ran: database connection error, maintenance mode, a fatal error in a drop-in, a multisite redirect. | |

The overall `status` is the worst of the checks. **`FAIL` responds `503`; `OK` and `WARN` respond `200`**, so a
degraded server (say, a shared Redis having a moment) stays in rotation rather than every server dropping out at
once.

```json
{
  "status": "WARN",
  "checks": {
    "database": {"status": "OK", "message": null, "time_ms": 0.31},
    "schema": {"status": "WARN", "message": "Database upgrade required: schema 58975, code expects 60717.", "time_ms": 0.33},
    "object_cache": {"status": "OK", "message": null, "time_ms": 0.05}
  },
  "time_ms": 4.0
}
```

Messages are cleaned before they're sent: HTML, stack traces and backtraces are removed, and file paths are
reduced to file names.

### Verbose details

`?verbose` adds a `details` object (PHP, WordPress, database server, object cache stats, `alloptions` cache
consistency, and build info from an `.info` JSON file in `ABSPATH`, e.g. `{"commit": "…", "version": "…"}`
written by your deploy). It requires a token, set as a constant in `wp-config.php` or an environment variable:

```php
define('WP_HEALTH_CHECK_TOKEN', 'a-long-random-string');
```

```bash
curl -H "X-Health-Check-Token: a-long-random-string" "https://example.com/health-check.php?verbose&pretty"
```

Without a configured token, `verbose` is off. The token is only accepted as a header, so it stays out of access logs.

### Custom checks

If you write the entry file yourself, add checks before `respond()`; they run after the built-in ones:

```php
$health_check->addCheck(new MyQueueCheck()); // implements FrostyMedia\WpHealthCheck\Check\CheckInterface
```

Under `SHORTINIT` you have `$wpdb`, the object cache and core's basic functions, but not plugins or options
helpers like `get_option()`: query `$wpdb` directly.

### Notes

- **Multisite:** `SHORTINIT` still resolves the current site, so probe a hostname that belongs to the network
  (otherwise WordPress redirects, which is reported as a `bootstrap` failure).
- **What it doesn't check:** whether plugins and your theme load. That's deliberate (a broken plugin shouldn't make
  a load balancer pull a server whose PHP and database are fine). Monitor a real page for that.
- **Clean URLs:** to keep the v1 URL, rewrite `/meta/health-check` to `/health-check.php`.

## Upgrading from v1

v2 replaces the v1 design, which booted all of WordPress (`src/check.php` loaded `wp-config.php`) and offered
a REST route through an mu-plugin.

- Remove the `FrostyMedia\WpHealthCheck\Composer\Scripts::postUpdate` script and the copied
  `wp-content/mu-plugins/wp-health-check.php`; add the installer scripts above.
- Point your Nginx/Apache rewrite (or load balancer) at `/health-check.php` instead of
  `/vendor/frosty-media/wp-health-check/src/check.php`, so `vendor/` no longer needs to be web-accessible.
- The `wp-json/health/check` REST route is gone; core's Site Health covers diagnostics inside WordPress.
- Query parameters `mysql`, `php`, `wp`, `object_cache` and `build` are replaced by `?verbose` with a token, and
  the `frosty_media/health_check/response` filter is gone (plugins don't load); use `addCheck()`.
- `symfony/http-foundation` is no longer a dependency.
