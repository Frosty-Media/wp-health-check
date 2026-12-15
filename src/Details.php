<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck;

use JsonException;
use wpdb;
use function array_key_exists;
use function array_slice;
use function count;
use function defined;
use function file_exists;
use function file_get_contents;
use function ini_get;
use function is_array;
use function is_multisite;
use function is_object;
use function is_scalar;
use function is_string;
use function json_decode;
use function method_exists;
use function sprintf;
use function substr;
use function wp_cache_get;
use function wp_using_ext_object_cache;
use const ABSPATH;
use const JSON_THROW_ON_ERROR;
use const PHP_SAPI;
use const PHP_VERSION;

/**
 * Diagnostic details for `?verbose` requests with a valid token. Not used for the pass/fail status.
 * @package FrostyMedia\WpHealthCheck
 */
final readonly class Details
{

    private const string BUILD_FILE = '.info';
    private const int COMMIT_LENGTH = 7;
    private const int MAX_ALLOPTIONS_MISMATCHES = 20;

    // `autoload` values WordPress loads into `alloptions` (6.6+ uses on/auto-on/auto; older sites use yes).
    private const string AUTOLOAD_VALUES = "'yes', 'on', 'auto-on', 'auto'";

    /**
     * Details constructor.
     * @param wpdb $wpdb
     * @param object|null $object_cache The `$wp_object_cache` global.
     * @param string $wp_version The `$wp_version` global.
     * @param int $wp_db_version The `$wp_db_version` global.
     */
    public function __construct(
        private wpdb $wpdb,
        private ?object $object_cache,
        private string $wp_version,
        private int $wp_db_version
    ) {
    }

    /**
     * All details.
     * @return array<string, array<string, mixed>|null>
     */
    public function toArray(): array
    {
        return [
            'build' => $this->getBuild(),
            'database' => $this->getDatabase(),
            'object_cache' => $this->getObjectCache(),
            'php' => $this->getPhp(),
            'wordpress' => $this->getWordPress(),
        ];
    }

    /**
     * PHP runtime details.
     * @return array<string, mixed>
     */
    private function getPhp(): array
    {
        return [
            'memory_limit' => ini_get('memory_limit'),
            'opcache' => (bool)ini_get('opcache.enable'),
            'sapi' => PHP_SAPI,
            'version' => PHP_VERSION,
        ];
    }

    /**
     * WordPress details.
     * @return array<string, mixed>
     */
    private function getWordPress(): array
    {
        return [
            'db_version' => $this->wp_db_version,
            'multisite' => is_multisite(),
            'version' => $this->wp_version,
        ];
    }

    /**
     * Database details.
     * @return array<string, mixed>
     */
    private function getDatabase(): array
    {
        return [
            'extension' => is_object($this->wpdb->dbh) ? $this->wpdb->dbh::class : null,
            'instance' => $this->wpdb::class,
            'num_queries' => $this->wpdb->num_queries,
            'server_version' => $this->wpdb->db_version(),
        ];
    }

    /**
     * Object cache details, including whether the cached `alloptions` match the database.
     * @return array<string, mixed>
     */
    private function getObjectCache(): array
    {
        $cache = $this->object_cache;
        $details = [
            'class' => $cache !== null ? $cache::class : null,
            'external' => (bool)wp_using_ext_object_cache(),
            'hits' => $cache->cache_hits ?? null,
            'misses' => $cache->cache_misses ?? null,
        ];

        // Redis Object Cache plugin.
        if ($cache !== null && method_exists($cache, 'redis_status')) {
            $details['redis_connected'] = (bool)$cache->redis_status();
        }

        if ($details['external']) {
            $details['alloptions_mismatches'] = $this->getAlloptionsMismatches();
        }

        return $details;
    }

    /**
     * Autoloaded options whose cached value differs from (or is missing compared to) the database.
     * @return string[]|string The option names (capped), or a message when the cache has no `alloptions`.
     */
    private function getAlloptionsMismatches(): array|string
    {
        $cached = wp_cache_get('alloptions', 'options');
        if (!is_array($cached)) {
            return '`alloptions` is not in the object cache (a normal page load caches it; SHORTINIT does not).';
        }

        $rows = $this->wpdb->get_results(
            sprintf(
                'SELECT option_name, option_value FROM %s WHERE autoload IN (%s)',
                $this->wpdb->options,
                self::AUTOLOAD_VALUES
            )
        );

        $mismatches = [];
        foreach ($rows as $row) {
            if (!array_key_exists($row->option_name, $cached)) {
                $mismatches[] = $row->option_name;
                continue;
            }
            $value = $cached[$row->option_name];
            // Scalars set in the cache keep their type; the database always returns strings.
            if (is_scalar($value) && !is_string($value)) {
                $value = (string)$value;
            }
            if ($value !== $row->option_value) {
                $mismatches[] = $row->option_name;
            }
        }

        return count($mismatches) > self::MAX_ALLOPTIONS_MISMATCHES ?
            [...array_slice($mismatches, 0, self::MAX_ALLOPTIONS_MISMATCHES), '…'] :
            $mismatches;
    }

    /**
     * Build details from an `.info` JSON file in ABSPATH (e.g. written by a deploy), if there is one.
     * @return array<string, mixed>|null
     */
    private function getBuild(): ?array
    {
        if (!defined('ABSPATH') || !file_exists(ABSPATH . self::BUILD_FILE)) {
            return null;
        }

        $contents = file_get_contents(ABSPATH . self::BUILD_FILE);
        try {
            $data = is_string($contents) ? json_decode($contents, true, 512, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException $exception) {
            return ['error' => sprintf('Unable to parse `%s`: %s', self::BUILD_FILE, $exception->getMessage())];
        }

        if (!is_array($data)) {
            return ['error' => sprintf('`%s` is not a JSON object.', self::BUILD_FILE)];
        }

        $commit = $data['commit'] ?? null;

        return [
            'commit' => is_string($commit) ? substr($commit, 0, self::COMMIT_LENGTH) : null,
            'version' => $data['version'] ?? null,
        ];
    }
}
