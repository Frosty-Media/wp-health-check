<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Tests\Unit\Check;

use FrostyMedia\WpHealthCheck\Check\SchemaVersionCheck;
use FrostyMedia\WpHealthCheck\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use wpdb;

/**
 * Class SchemaVersionCheckTest
 * @package FrostyMedia\WpHealthCheck\Tests\Unit\Check
 */
final class SchemaVersionCheckTest extends TestCase
{

    private const int CODE_VERSION = 60717;

    /**
     * @return array<string, array{string|null, Status, string|null}>
     */
    public static function versionProvider(): array
    {
        return [
            'matches' => ['60717', Status::OK, null],
            'upgrade pending' => ['58975', Status::WARN, 'Database upgrade required: schema 58975, code expects 60717.'],
            'database ahead (rollback)' => ['61000', Status::WARN, 'Database schema 61000 is newer than the code (60717).'],
            'not installed' => [null, Status::FAIL, 'WordPress is not installed (no `db_version` option).'],
        ];
    }

    #[DataProvider('versionProvider')]
    public function testVersions(?string $database, Status $status, ?string $message): void
    {
        $wpdb = $this->createMock(wpdb::class);
        $wpdb->options = 'wp_options';
        $wpdb->expects($this->once())
            ->method('prepare')
            ->with('SELECT option_value FROM wp_options WHERE option_name = %s', 'db_version')
            ->willReturn("SELECT option_value FROM wp_options WHERE option_name = 'db_version'");
        $wpdb->method('get_var')->willReturn($database);

        $result = (new SchemaVersionCheck($wpdb, self::CODE_VERSION))->run();

        $this->assertSame($status, $result->status);
        $this->assertSame($message, $result->message);
    }
}
