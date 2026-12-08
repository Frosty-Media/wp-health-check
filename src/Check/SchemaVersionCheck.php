<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Check;

use FrostyMedia\WpHealthCheck\CheckResult;
use FrostyMedia\WpHealthCheck\Status;
use Override;
use wpdb;
use function is_numeric;
use function sprintf;

/**
 * Does the database schema version match the code? Catches "deployed, but the database upgrade hasn't run"
 * (and rollbacks onto an older codebase) before visitors hit the upgrade screen.
 * Reads the option with `$wpdb` directly: `get_option()` isn't loaded under SHORTINIT.
 * @package FrostyMedia\WpHealthCheck\Check
 */
final readonly class SchemaVersionCheck implements CheckInterface
{

    public const string NAME = 'schema';
    private const string OPTION = 'db_version';

    /**
     * SchemaVersionCheck constructor.
     * @param wpdb $wpdb
     * @param int $code_db_version The `$wp_db_version` global (the schema version this codebase expects).
     */
    public function __construct(private wpdb $wpdb, private int $code_db_version)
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
        $value = $this->wpdb->get_var(
            $this->wpdb->prepare("SELECT option_value FROM {$this->wpdb->options} WHERE option_name = %s", self::OPTION)
        );

        if (!is_numeric($value)) {
            return new CheckResult(Status::FAIL, 'WordPress is not installed (no `db_version` option).');
        }

        $database = (int)$value;
        if ($database < $this->code_db_version) {
            return new CheckResult(
                Status::WARN,
                sprintf('Database upgrade required: schema %d, code expects %d.', $database, $this->code_db_version)
            );
        }

        if ($database > $this->code_db_version) {
            return new CheckResult(
                Status::WARN,
                sprintf('Database schema %d is newer than the code (%d).', $database, $this->code_db_version)
            );
        }

        return new CheckResult(Status::OK);
    }
}
