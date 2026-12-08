<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Http;

use function array_key_exists;
use function hash_equals;
use function in_array;
use function is_string;
use function strtolower;
use function strtoupper;

/**
 * The parts of the request the health check reads. Built from globals once, so the rest of the code doesn't touch them.
 * @package FrostyMedia\WpHealthCheck\Http
 */
final readonly class Request
{

    public const string FLAG_LIVE = 'live';
    public const string FLAG_VERBOSE = 'verbose';
    public const string FLAG_PRETTY = 'pretty';
    public const string TOKEN_HEADER = 'HTTP_X_HEALTH_CHECK_TOKEN';
    private const string METHOD_HEAD = 'HEAD';
    private const array FALSE_VALUES = ['0', 'false', 'no', 'off'];

    /**
     * Request constructor.
     * @param array<string, mixed> $query The query string parameters.
     * @param string $method The HTTP method.
     * @param string|null $token The `X-Health-Check-Token` request header.
     */
    public function __construct(
        private array $query = [],
        private string $method = 'GET',
        private ?string $token = null
    ) {
    }

    /**
     * Build from PHP's request globals.
     * @return self
     */
    public static function fromGlobals(): self
    {
        // phpcs:disable SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $token = $_SERVER[self::TOKEN_HEADER] ?? null;

        return new self(
            $_GET,
            is_string($method) ? strtoupper($method) : 'GET',
            is_string($token) ? $token : null
        );
        // phpcs:enable
    }

    /**
     * Is a flag present (`?live`, `?live=1`) and not switched off (`?live=0`, `?live=false`)?
     * @param string $flag
     * @return bool
     */
    public function hasFlag(string $flag): bool
    {
        if (!array_key_exists($flag, $this->query)) {
            return false;
        }

        $value = $this->query[$flag];

        return !is_string($value) || !in_array(strtolower($value), self::FALSE_VALUES, true);
    }

    /**
     * Is this a HEAD request (send headers, no body)?
     * @return bool
     */
    public function isHead(): bool
    {
        return $this->method === self::METHOD_HEAD;
    }

    /**
     * Does the request's token match the expected one? Always false when no token is configured.
     * @param string|null $expected
     * @return bool
     */
    public function hasValidToken(?string $expected): bool
    {
        if ($expected === null || $expected === '' || $this->token === null) {
            return false;
        }

        return hash_equals($expected, $this->token);
    }
}
