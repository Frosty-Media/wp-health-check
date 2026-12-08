<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Check;

use FrostyMedia\WpHealthCheck\CheckResult;
use FrostyMedia\WpHealthCheck\Status;
use Override;
use wpdb;
use function sprintf;

/**
 * Can we run a query? (A failed connection never gets this far: WordPress dies during bootstrap,
 * which the HealthCheck shutdown handler reports instead.)
 * @package FrostyMedia\WpHealthCheck\Check
 */
final readonly class DatabaseCheck implements CheckInterface
{

    public const string NAME = 'database';
    private const string QUERY = 'SELECT 1';
    private const string EXPECTED = '1';

    /**
     * DatabaseCheck constructor.
     * @param wpdb $wpdb
     */
    public function __construct(private wpdb $wpdb)
    {
    }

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
        $this->wpdb->suppress_errors();
        $result = $this->wpdb->get_var(self::QUERY);

        if ((string)$result !== self::EXPECTED) {
            return new CheckResult(
                Status::FAIL,
                sprintf('`%s` failed: %s', self::QUERY, $this->wpdb->last_error ?: 'no result')
            );
        }

        return new CheckResult(Status::OK);
    }
}
