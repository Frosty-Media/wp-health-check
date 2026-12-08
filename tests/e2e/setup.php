<?php
/**
 * E2E setup: write wordpress/wp-config.php for the CI MySQL service and install WordPress.
 * Usage: php tests/e2e/setup.php http://127.0.0.1:8080
 */

declare(strict_types=1);

// phpcs:disable

$root = dirname(__DIR__, 2) . '/wordpress';
$url = $argv[1] ?? 'http://127.0.0.1:8080';

$config = <<<PHP
<?php
define('DB_NAME', getenv('WORDPRESS_DB_NAME') ?: 'wordpress');
define('DB_USER', getenv('WORDPRESS_DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('WORDPRESS_DB_PASSWORD') ?: 'root');
define('DB_HOST', getenv('WORDPRESS_DB_HOST') ?: '127.0.0.1:3306');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
\$table_prefix = 'wp_';
define('WP_DEBUG', false);
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
require_once ABSPATH . 'wp-settings.php';

PHP;
file_put_contents("$root/wp-config.php", $config);

define('WP_INSTALLING', true);
$_SERVER['HTTP_HOST'] = parse_url($url, PHP_URL_HOST) . ':' . parse_url($url, PHP_URL_PORT);
$_SERVER['REQUEST_URI'] = '/';
require "$root/wp-load.php";
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

$result = wp_install('Health Check E2E', 'admin', 'admin@example.com', true, '', 'password');
update_option('siteurl', $url);
update_option('home', $url);

printf("Installed WordPress %s (db_version %s), user %d.\n", $GLOBALS['wp_version'], get_option('db_version'), $result['user_id']);
