<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Check;

use FrostyMedia\WpHealthCheck\CheckResult;

/**
 * A readiness check. Runs after a SHORTINIT boot: `$wpdb` and the object cache are loaded, plugins and themes aren't.
 * @package FrostyMedia\WpHealthCheck\Check
 * @psalm-api
 */
interface CheckInterface
{

    /**
     * The key this check is reported under, e.g. "database".
     * @return string
     */
    public function getName(): string;

    /**
     * Run the check. Implementations should not throw; report problems in the result.
     * @return CheckResult
     */
    public function run(): CheckResult;
}
