<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Tests\Unit;

use FrostyMedia\WpHealthCheck\Message;
use PHPUnit\Framework\TestCase;
use function mb_strlen;
use function str_repeat;

/**
 * Class MessageTest
 * @package FrostyMedia\WpHealthCheck\Tests\Unit
 */
final class MessageTest extends TestCase
{

    public function testStripsHtmlAndBacktrace(): void
    {
        // The shape of an error from the SQLite drop-in, as seen in `$wpdb->last_error`.
        $error = "<div class=\"error_message\">\nSQLSTATE[HY000]: General error: 26 file is not a database\n</div>\n" .
            "<p>Backtrace:</p>\n<pre>#0 /var/www/wp-content/db.php(40): require_once('...')\n#1 {main}</pre>";

        $this->assertSame('SQLSTATE[HY000]: General error: 26 file is not a database', Message::clean($error));
    }

    public function testDropsStackTraceAndServerPaths(): void
    {
        $error = "Uncaught Error: Call to undefined function nope() in /var/www/html/wp-content/db.php:12\n" .
            "Stack trace:\n#0 /var/www/html/wp-includes/load.php(719): require_once()\n#1 {main}\n  thrown";

        $this->assertSame('Uncaught Error: Call to undefined function nope() in db.php:12', Message::clean($error));
    }

    public function testWindowsPaths(): void
    {
        $this->assertSame('Failed in object-cache.php', Message::clean('Failed in C:\\inetpub\\wp-content\\object-cache.php'));
    }

    public function testDecodesEntitiesAndCollapsesWhitespace(): void
    {
        $this->assertSame("Error establishing a database connection & more", Message::clean("<h1>Error   establishing\na database connection &amp; more</h1>"));
    }

    public function testTruncates(): void
    {
        $clean = Message::clean(str_repeat('a', Message::MAX_LENGTH + 50));

        $this->assertSame(Message::MAX_LENGTH, mb_strlen($clean));
        $this->assertStringEndsWith('…', $clean);
    }
}
