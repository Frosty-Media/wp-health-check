<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Tests\Unit;

use FrostyMedia\WpHealthCheck\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class StatusTest
 * @package FrostyMedia\WpHealthCheck\Tests\Unit
 */
final class StatusTest extends TestCase
{

    /**
     * @return array<string, array{Status[], Status}>
     */
    public static function worstProvider(): array
    {
        return [
            'none is OK' => [[], Status::OK],
            'all OK' => [[Status::OK, Status::OK], Status::OK],
            'WARN beats OK' => [[Status::OK, Status::WARN, Status::OK], Status::WARN],
            'FAIL beats WARN' => [[Status::WARN, Status::FAIL, Status::OK], Status::FAIL],
            'FAIL first' => [[Status::FAIL, Status::WARN], Status::FAIL],
        ];
    }

    /**
     * @param Status[] $statuses
     * @param Status $expected
     */
    #[DataProvider('worstProvider')]
    public function testWorst(array $statuses, Status $expected): void
    {
        $this->assertSame($expected, Status::worst(...$statuses));
    }

    public function testHttpCode(): void
    {
        $this->assertSame(200, Status::OK->httpCode());
        $this->assertSame(200, Status::WARN->httpCode(), 'A degraded server stays in rotation.');
        $this->assertSame(503, Status::FAIL->httpCode());
    }
}
