<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Tests\Unit\Check;

use FrostyMedia\WpHealthCheck\Check\ObjectCacheCheck;
use FrostyMedia\WpHealthCheck\Status;
use PHPUnit\Framework\TestCase;

/**
 * Uses the in-memory cache functions from tests/stubs/object-cache.php.
 * @package FrostyMedia\WpHealthCheck\Tests\Unit\Check
 */
final class ObjectCacheCheckTest extends TestCase
{

    protected function tearDown(): void
    {
        $GLOBALS['wp_health_check_test_cache'] = ['external' => false, 'broken' => false, 'store' => []];
    }

    public function testNoExternalCache(): void
    {
        $result = (new ObjectCacheCheck())->run();

        $this->assertSame(Status::OK, $result->status);
        $this->assertSame('No external object cache in use.', $result->message);
    }

    public function testRoundTripCleansUp(): void
    {
        $GLOBALS['wp_health_check_test_cache']['external'] = true;

        $result = (new ObjectCacheCheck())->run();

        $this->assertSame(Status::OK, $result->status);
        $this->assertSame([], $GLOBALS['wp_health_check_test_cache']['store'], 'The test key is deleted.');
    }

    public function testValueNotReadBackIsWarn(): void
    {
        $GLOBALS['wp_health_check_test_cache']['external'] = true;
        $GLOBALS['wp_health_check_test_cache']['broken'] = true;

        $result = (new ObjectCacheCheck())->run();

        $this->assertSame(Status::WARN, $result->status, 'A cache failure must not pull the server from rotation.');
    }
}
