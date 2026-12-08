<?php
/**
 * E2E helper: set the `db_version` option (no argument restores the code's version).
 * Usage: php tests/e2e/set-db-version.php [version]
 */

declare(strict_types=1);

// phpcs:disable

define('SHORTINIT', true);
$_SERVER['HTTP_HOST'] = '127.0.0.1:8080';
require dirname(__DIR__, 2) . '/wordpress/wp-load.php';

global $wpdb, $wp_db_version;
$version = (string)($argv[1] ?? $wp_db_version);
$wpdb->update($wpdb->options, ['option_value' => $version], ['option_name' => 'db_version']);
echo "db_version set to $version\n";
