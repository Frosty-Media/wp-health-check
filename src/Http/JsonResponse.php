<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Http;

use function header;
use function header_remove;
use function headers_sent;
use function json_encode;
use function sprintf;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

/**
 * Sends the health check JSON. Never cached: a probe must see the current state.
 * @package FrostyMedia\WpHealthCheck\Http
 */
final class JsonResponse
{

    private const array REASONS = [200 => 'OK', 503 => 'Service Unavailable'];

    /**
     * Encode the body. It's served as `application/json`, so it isn't an HTML/XSS sink.
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     * @param array $data
     * @param bool $pretty
     * @return string
     */
    public static function encode(array $data, bool $pretty = false): string
    {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES;
        if ($pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }

        return json_encode($data, $flags);
    }

    /**
     * Replace any headers already queued (e.g. by a WordPress error page) and send the response.
     * @param array $data
     * @param int $status_code
     * @param bool $head Send headers only.
     * @param bool $pretty
     */
    public static function send(array $data, int $status_code, bool $head = false, bool $pretty = false): void
    {
        if (!headers_sent()) {
            header_remove();
            // An explicit status line: after a fatal error PHP has already queued a "500" status line,
            // which `http_response_code()` alone doesn't replace.
            header(sprintf('HTTP/1.1 %d %s', $status_code, self::REASONS[$status_code] ?? ''), true, $status_code);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('X-Robots-Tag: noindex');
        }

        if (!$head) {
            echo self::encode($data, $pretty); // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }
}
