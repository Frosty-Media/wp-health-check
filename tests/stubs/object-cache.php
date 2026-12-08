<?php
/**
 * In-memory stand-ins for WordPress' object cache API. `$GLOBALS['wp_health_check_test_cache']` controls them:
 * `external` (bool), `broken` (bool: values are never stored), `store` (array).
 */

declare(strict_types=1);

// phpcs:disable

$GLOBALS['wp_health_check_test_cache'] = ['external' => false, 'broken' => false, 'store' => []];

function wp_using_ext_object_cache($using = null)
{
    return $GLOBALS['wp_health_check_test_cache']['external'];
}

function wp_cache_set($key, $data, $group = '', $expire = 0)
{
    if (!$GLOBALS['wp_health_check_test_cache']['broken']) {
        $GLOBALS['wp_health_check_test_cache']['store']["$group:$key"] = $data;
    }

    return true;
}

function wp_cache_get($key, $group = '', $force = false, &$found = null)
{
    $found = array_key_exists("$group:$key", $GLOBALS['wp_health_check_test_cache']['store']);

    return $found ? $GLOBALS['wp_health_check_test_cache']['store']["$group:$key"] : false;
}

function wp_cache_delete($key, $group = '')
{
    unset($GLOBALS['wp_health_check_test_cache']['store']["$group:$key"]);

    return true;
}
