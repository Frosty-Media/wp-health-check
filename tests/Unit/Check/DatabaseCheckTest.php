<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Tests\Unit\Check;

use FrostyMedia\WpHealthCheck\Check\DatabaseCheck;
use FrostyMedia\WpHealthCheck\Status;
use PHPUnit\Framework\TestCase;
use wpdb;

/**
 * Class DatabaseCheckTest
 * @package FrostyMedia\WpHealthCheck\Tests\Unit\Check
 */
final class DatabaseCheckTest extends TestCase
{

    public function testOk(): void
    {
        $wpdb = $this->createMock(wpdb::class);
        $wpdb->method('get_var')->with('SELECT 1')->willReturn('1');

        $result = (new DatabaseCheck($wpdb))->run();

        $this->assertSame(Status::OK, $result->status);
        $this->assertNull($result->message);
    }

    public function testFailWithError(): void
    {
        $wpdb = $this->createMock(wpdb::class);
        $wpdb->method('get_var')->willReturn(null);
        $wpdb->last_error = 'MySQL server has gone away';

        $result = (new DatabaseCheck($wpdb))->run();

        $this->assertSame(Status::FAIL, $result->status);
        $this->assertSame('`SELECT 1` failed: MySQL server has gone away', $result->message);
    }

    public function testFailWithoutError(): void
    {
        $wpdb = $this->createMock(wpdb::class);
        $wpdb->method('get_var')->willReturn(null);
        $wpdb->last_error = '';

        $this->assertSame('`SELECT 1` failed: no result', (new DatabaseCheck($wpdb))->run()->message);
    }
}
