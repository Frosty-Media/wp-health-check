<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck;

use FrostyMedia\WpHealthCheck\Check\CheckInterface;
use FrostyMedia\WpHealthCheck\Check\DatabaseCheck;
use FrostyMedia\WpHealthCheck\Check\ObjectCacheCheck;
use FrostyMedia\WpHealthCheck\Check\SchemaVersionCheck;
use FrostyMedia\WpHealthCheck\Http\JsonResponse;
use FrostyMedia\WpHealthCheck\Http\Request;
use Throwable;
use wpdb;
use function array_map;
use function basename;
use function constant;
use function define;
use function defined;
use function error_get_last;
use function function_exists;
use function getenv;
use function headers_list;
use function hrtime;
use function in_array;
use function is_int;
use function is_object;
use function is_string;
use function ob_get_clean;
use function ob_get_level;
use function ob_start;
use function preg_match;
use function register_shutdown_function;
use function round;
use function sprintf;
use function trim;
use function wp_is_maintenance_mode;
use const E_COMPILE_ERROR;
use const E_CORE_ERROR;
use const E_ERROR;
use const E_PARSE;
use const E_USER_ERROR;

/**
 * Health check endpoint for WordPress that doesn't depend on WordPress fully loading.
 *
 * The entry file (written to the web root by the Composer installer) does:
 * ```php
 * $health_check = HealthCheck::fromGlobals();
 * $health_check->beforeWordPress(); // `?live` responds here, without WordPress.
 * require '/path/to/wp-load.php';  // SHORTINIT boot: database + object cache only.
 * $health_check->respond();
 * ```
 * @package FrostyMedia\WpHealthCheck
 * @psalm-api
 */
final class HealthCheck
{

    public const string TOKEN_CONSTANT = 'WP_HEALTH_CHECK_TOKEN';
    public const string BOOTSTRAP = 'bootstrap';
    public const string RESPONSE_TIME = 'response_time';
    private const float SLOW_RESPONSE_MS = 4000.0;
    private const int NANOSECONDS_PER_MILLISECOND = 1_000_000;
    private const int TIME_PRECISION = 2;
    private const array FATAL_ERRORS = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];

    /** @var CheckInterface[] $checks Extra checks, run after the defaults. */
    private array $checks = [];
    private int $buffer_level = 0;
    private bool $responded = false;

    /**
     * HealthCheck constructor.
     * @param Request $request
     * @param int $started Start time from `hrtime(true)`.
     */
    public function __construct(private readonly Request $request, private readonly int $started)
    {
    }

    /**
     * Create from the current request, starting the response timer.
     * @return self
     */
    public static function fromGlobals(): self
    {
        return new self(Request::fromGlobals(), hrtime(true));
    }

    /**
     * Add a readiness check (runs after the database, object cache and schema checks).
     * @param CheckInterface $check
     * @return $this
     */
    public function addCheck(CheckInterface $check): self
    {
        $this->checks[] = $check;

        return $this;
    }

    /**
     * Call before loading WordPress. Answers `?live` without loading WordPress at all; otherwise asks WordPress
     * to stop after the database and object cache (SHORTINIT), and makes sure a failed bootstrap still gets a
     * JSON 503 instead of WordPress' error page.
     */
    public function beforeWordPress(): void
    {
        if ($this->request->hasFlag(Request::FLAG_LIVE)) {
            $this->send(Status::OK, []);
            exit;
        }

        if (!defined('SHORTINIT')) {
            define('SHORTINIT', true);
        }
        // WordPress' own handler would print its "critical error" page after our JSON.
        if (!defined('WP_DISABLE_FATAL_ERROR_HANDLER')) {
            define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
        }

        ob_start();
        $this->buffer_level = ob_get_level();
        register_shutdown_function([$this, 'handleShutdown']);
    }

    /**
     * Call after loading WordPress: run the checks and send the response.
     * @return never
     */
    public function respond(): never
    {
        $this->discardBuffer();

        $results = [];
        foreach ($this->getChecks() as $check) {
            $results[$check->getName()] = $this->runCheck($check);
        }

        $time_ms = $this->elapsedMs();
        if ($time_ms > self::SLOW_RESPONSE_MS) {
            $results[self::RESPONSE_TIME] = new CheckResult(
                Status::WARN,
                sprintf('Slow response: %.0f ms.', $time_ms),
                $time_ms
            );
        }

        $extra = [];
        if ($this->request->hasFlag(Request::FLAG_VERBOSE)) {
            $extra = $this->getVerboseDetails();
        }

        $statuses = array_map(static fn(CheckResult $result): Status => $result->status, $results);
        $this->send(Status::worst(...$statuses), $results, $extra);
        exit;
    }

    /**
     * Shutdown handler: if WordPress exited during bootstrap (database connection error, maintenance mode,
     * a fatal in a drop-in, a multisite redirect), replace whatever it output with a JSON 503.
     * @internal
     */
    public function handleShutdown(): void
    {
        if ($this->responded) {
            return;
        }

        $output = $this->discardBuffer();
        $this->send(
            Status::FAIL,
            [self::BOOTSTRAP => new CheckResult(Status::FAIL, $this->getBootstrapFailure($output), $this->elapsedMs())]
        );
    }

    /**
     * The default checks, plus any added ones.
     * @return CheckInterface[]
     */
    private function getChecks(): array
    {
        global $wpdb, $wp_db_version;

        $checks = [];
        if ($wpdb instanceof wpdb) {
            $checks[] = new DatabaseCheck($wpdb);
            if (is_int($wp_db_version)) {
                $checks[] = new SchemaVersionCheck($wpdb, $wp_db_version);
            }
        }
        $checks[] = new ObjectCacheCheck();

        return [...$checks, ...$this->checks];
    }

    /**
     * Run a check, timing it and turning anything it throws into a FAIL.
     * @param CheckInterface $check
     * @return CheckResult
     */
    private function runCheck(CheckInterface $check): CheckResult
    {
        $start = hrtime(true);
        try {
            $result = $check->run();
        } catch (Throwable $exception) {
            $result = new CheckResult(Status::FAIL, $exception->getMessage());
        }

        return $result->withTime((hrtime(true) - $start) / self::NANOSECONDS_PER_MILLISECOND);
    }

    /**
     * Details for `?verbose`: only with a valid `X-Health-Check-Token` header.
     * @return array<string, mixed>
     */
    private function getVerboseDetails(): array
    {
        global $wpdb, $wp_object_cache, $wp_version, $wp_db_version;

        if (!$this->request->hasValidToken($this->getToken())) {
            return [
                'details' => sprintf(
                    '`verbose` requires a valid `X-Health-Check-Token` header (see %s).',
                    self::TOKEN_CONSTANT
                ),
            ];
        }

        if (!$wpdb instanceof wpdb) {
            return ['details' => null];
        }

        return [
            'details' => (new Details(
                $wpdb,
                is_object($wp_object_cache) ? $wp_object_cache : null,
                is_string($wp_version) ? $wp_version : '',
                is_int($wp_db_version) ? $wp_db_version : 0
            ))->toArray(),
        ];
    }

    /**
     * The token from the `WP_HEALTH_CHECK_TOKEN` constant (e.g. in wp-config.php) or environment variable.
     * @return string|null
     */
    private function getToken(): ?string
    {
        $token = defined(self::TOKEN_CONSTANT) ? constant(self::TOKEN_CONSTANT) : getenv(self::TOKEN_CONSTANT);

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Explain why WordPress exited before the checks ran.
     * @param string $output What WordPress printed.
     * @return string
     */
    private function getBootstrapFailure(string $output): string
    {
        $error = error_get_last();
        if ($error !== null && in_array($error['type'], self::FATAL_ERRORS, true)) {
            return sprintf(
                'Fatal error during bootstrap: %s (%s:%d)',
                $error['message'],
                basename($error['file']),
                $error['line']
            );
        }

        if (function_exists('wp_is_maintenance_mode') && wp_is_maintenance_mode()) {
            return 'WordPress is in maintenance mode.';
        }

        foreach (headers_list() as $header) {
            if (preg_match('/^Location:\s*(.+)$/i', $header, $matches) === 1) {
                return sprintf(
                    'WordPress redirected to %s during bootstrap. %s',
                    trim($matches[1]),
                    'On multisite, request a hostname that belongs to the network.'
                );
            }
        }

        $text = Message::clean($output);

        return $text !== '' ?
            sprintf('WordPress exited during bootstrap: %s', $text) :
            'WordPress exited during bootstrap without output.';
    }

    /**
     * Discard anything printed since `beforeWordPress()` (e.g. a WordPress error page).
     * @return string The discarded output.
     */
    private function discardBuffer(): string
    {
        $output = '';
        while ($this->buffer_level > 0 && ob_get_level() >= $this->buffer_level) {
            $output = (string)ob_get_clean() . $output;
        }

        return $output;
    }

    /**
     * Send the JSON response.
     * @param Status $status
     * @param array<string, CheckResult> $results
     * @param array<string, mixed> $extra
     */
    private function send(Status $status, array $results, array $extra = []): void
    {
        $this->responded = true;
        JsonResponse::send(
            [
                'status' => $status->value,
                // An object, so it's `{}` (not `[]`) in JSON when there are no checks (`?live`).
                'checks' => (object)array_map(static fn(CheckResult $result): array => $result->toArray(), $results),
                'time_ms' => round($this->elapsedMs(), self::TIME_PRECISION),
                ...$extra,
            ],
            $status->httpCode(),
            $this->request->isHead(),
            $this->request->hasFlag(Request::FLAG_PRETTY)
        );
    }

    /**
     * Milliseconds since the request started.
     * @return float
     */
    private function elapsedMs(): float
    {
        return (hrtime(true) - $this->started) / self::NANOSECONDS_PER_MILLISECOND;
    }
}
