<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Check;

use FrostyMedia\WpHealthCheck\CheckResult;
use FrostyMedia\WpHealthCheck\Status;
use Override;
use function bin2hex;
use function random_bytes;
use function wp_cache_delete;
use function wp_cache_get;
use function wp_cache_set;
use function wp_using_ext_object_cache;

/**
 * Round-trips a value through the external object cache (object-cache.php drop-in), when there is one.
 * A failure is a WARN, not a FAIL: WordPress keeps working without a persistent cache, and a shared cache
 * blip shouldn't pull every server out of a load balancer at once.
 * @package FrostyMedia\WpHealthCheck\Check
 */
final readonly class ObjectCacheCheck implements CheckInterface
{

    public const string NAME = 'object_cache';
    private const string GROUP = 'wp_health_check';
    private const int KEY_BYTES = 8;
    private const int EXPIRE_SECONDS = 30;

    /**
     * @return string
     */
    #[Override]
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @return CheckResult
     */
    #[Override]
    public function run(): CheckResult
    {
        if (!wp_using_ext_object_cache()) {
            return new CheckResult(Status::OK, 'No external object cache in use.');
        }

        $key = bin2hex(random_bytes(self::KEY_BYTES));
        $value = bin2hex(random_bytes(self::KEY_BYTES));

        if (!wp_cache_set($key, $value, self::GROUP, self::EXPIRE_SECONDS)) {
            return new CheckResult(Status::WARN, 'Unable to set a value in the object cache.');
        }

        $found = false;
        $cached = wp_cache_get($key, self::GROUP, true, $found);
        wp_cache_delete($key, self::GROUP);

        if (!$found || $cached !== $value) {
            return new CheckResult(Status::WARN, 'A value set in the object cache could not be read back.');
        }

        return new CheckResult(Status::OK);
    }
}
