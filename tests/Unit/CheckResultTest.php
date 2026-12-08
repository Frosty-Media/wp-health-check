<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Tests\Unit;

use FrostyMedia\WpHealthCheck\CheckResult;
use FrostyMedia\WpHealthCheck\Status;
use PHPUnit\Framework\TestCase;

/**
 * Class CheckResultTest
 * @package FrostyMedia\WpHealthCheck\Tests\Unit
 */
final class CheckResultTest extends TestCase
{

    public function testToArray(): void
    {
        $result = (new CheckResult(Status::WARN, '<b>slow</b> in /srv/www/wp-load.php'))->withTime(1.23456);

        $this->assertSame(
            ['status' => 'WARN', 'message' => 'slow in wp-load.php', 'time_ms' => 1.23],
            $result->toArray()
        );
    }

    public function testNullMessage(): void
    {
        $this->assertNull((new CheckResult(Status::OK))->toArray()['message']);
    }
}
