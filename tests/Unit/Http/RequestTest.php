<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Tests\Unit\Http;

use FrostyMedia\WpHealthCheck\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class RequestTest
 * @package FrostyMedia\WpHealthCheck\Tests\Unit\Http
 */
final class RequestTest extends TestCase
{

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function flagProvider(): array
    {
        return [
            'absent' => [[], false],
            'bare (?live)' => [['live' => ''], true],
            'one' => [['live' => '1'], true],
            'true' => [['live' => 'true'], true],
            'zero' => [['live' => '0'], false],
            'false (any case)' => [['live' => 'FALSE'], false],
            'off' => [['live' => 'off'], false],
            'array (?live[]=)' => [['live' => ['']], true],
        ];
    }

    /**
     * @param array<string, mixed> $query
     * @param bool $expected
     */
    #[DataProvider('flagProvider')]
    public function testHasFlag(array $query, bool $expected): void
    {
        $this->assertSame($expected, (new Request($query))->hasFlag(Request::FLAG_LIVE));
    }

    public function testIsHead(): void
    {
        $this->assertTrue((new Request([], 'HEAD'))->isHead());
        $this->assertFalse((new Request([], 'GET'))->isHead());
    }

    public function testToken(): void
    {
        $request = new Request([], 'GET', 's3cret');

        $this->assertTrue($request->hasValidToken('s3cret'));
        $this->assertFalse($request->hasValidToken('other'));
        $this->assertFalse($request->hasValidToken(null), 'No configured token: verbose is off.');
        $this->assertFalse($request->hasValidToken(''), 'An empty configured token never matches.');
        $this->assertFalse((new Request())->hasValidToken('s3cret'), 'No token sent.');
    }
}
