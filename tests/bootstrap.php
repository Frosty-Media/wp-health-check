<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

// Core's real `wpdb` class (installed by roots/wordpress), so checks are tested against its actual API.
// Tests mock it, so no database connection is made.
require_once dirname(__DIR__) . '/wordpress/wp-includes/class-wpdb.php';

// Minimal object cache functions for ObjectCacheCheck (WordPress isn't loaded in unit tests).
require_once __DIR__ . '/stubs/object-cache.php';
