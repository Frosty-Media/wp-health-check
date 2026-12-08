<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Tests\Unit\Http;

use FrostyMedia\WpHealthCheck\Http\JsonResponse;
use PHPUnit\Framework\TestCase;

/**
 * Class JsonResponseTest
 * @package FrostyMedia\WpHealthCheck\Tests\Unit\Http
 */
final class JsonResponseTest extends TestCase
{

    public function testEncode(): void
    {
        $data = ['status' => 'OK', 'checks' => (object)[], 'url' => 'https://example.com/a'];

        $this->assertSame('{"status":"OK","checks":{},"url":"https://example.com/a"}', JsonResponse::encode($data));
        $this->assertStringContainsString("\n", JsonResponse::encode($data, true));
    }
}
