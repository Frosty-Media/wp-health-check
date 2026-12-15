<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck;

use function html_entity_decode;
use function mb_strlen;
use function mb_substr;
use function preg_replace;
use function preg_replace_callback;
use function preg_split;
use function strip_tags;
use function trim;
use const ENT_HTML5;
use const ENT_QUOTES;

/**
 * Makes error text safe for a public response: database drivers and PHP put HTML, backtraces and server
 * paths in their messages.
 * @package FrostyMedia\WpHealthCheck
 */
final class Message
{

    public const int MAX_LENGTH = 300;
    private const string ELLIPSIS = '…';

    // Everything from a trace marker onward is dropped.
    private const string TRACE_MARKERS = '/(?:Stack trace|Backtrace):/i';

    // Absolute paths to PHP files (Unix or Windows), replaced by their basename.
    private const string PHP_PATH = '#(?:[A-Za-z]:)?(?:[\\\\/][^\s\\\\/:\'"()<>]+)+\.php#';

    /**
     * Clean a message for output.
     * @param string $message
     * @return string
     */
    public static function clean(string $message): string
    {
        $text = html_entity_decode(strip_tags($message), ENT_QUOTES | ENT_HTML5);
        $text = (preg_split(self::TRACE_MARKERS, $text, 2) ?: [$text])[0];
        $text = (string)preg_replace_callback(
            self::PHP_PATH,
            // Not basename(): on Linux it only splits on `/`, and these may be Windows paths.
            static fn(array $matches): string => (string)preg_replace('#^.*[\\\\/]#', '', $matches[0]),
            $text
        );
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($text) > self::MAX_LENGTH) {
            $text = mb_substr($text, 0, self::MAX_LENGTH - 1) . self::ELLIPSIS;
        }

        return $text;
    }
}
