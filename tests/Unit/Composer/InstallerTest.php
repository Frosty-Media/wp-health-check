<?php

declare(strict_types=1);

namespace FrostyMedia\WpHealthCheck\Tests\Unit\Composer;

use FrostyMedia\WpHealthCheck\Composer\Installer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * Class InstallerTest
 * @package FrostyMedia\WpHealthCheck\Tests\Unit\Composer
 */
final class InstallerTest extends TestCase
{

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/' . uniqid('wp-health-check-', true);
        mkdir($this->root . '/public/wp', 0777, true);
        mkdir($this->root . '/vendor', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function relativePathProvider(): array
    {
        return [
            'vendor next to web root' => ['/app/public', '/app/vendor/autoload.php', '../vendor/autoload.php'],
            'web root is project root' => ['/app', '/app/vendor/autoload.php', 'vendor/autoload.php'],
            'wp in a subdirectory' => ['/app/web', '/app/web/wp/wp-load.php', 'wp/wp-load.php'],
            'deeper' => ['/srv/a/b/web', '/srv/c/vendor/autoload.php', '../../../c/vendor/autoload.php'],
            'dot segments' => ['/app/./public/../public', '/app/vendor/autoload.php', '../vendor/autoload.php'],
            'windows' => ['C:\\app\\public', 'C:\\app\\vendor\\autoload.php', '../vendor/autoload.php'],
        ];
    }

    #[DataProvider('relativePathProvider')]
    public function testRelativePath(string $from, string $to, string $expected): void
    {
        $this->assertSame($expected, Installer::relativePath($from, $to));
    }

    public function testBuildEntryFile(): void
    {
        $php = Installer::buildEntryFile('../vendor/autoload.php', 'wp/wp-load.php');

        $this->assertStringStartsWith('<?php', $php);
        $this->assertStringContainsString("require __DIR__ . '/../vendor/autoload.php';", $php);
        $this->assertStringContainsString("require __DIR__ . '/wp/wp-load.php';", $php);
        // Order matters: the guard must be in place before WordPress loads.
        $this->assertLessThan(
            strpos($php, "/wp/wp-load.php'"),
            strpos($php, '->beforeWordPress();')
        );
    }

    public function testWriteDefaults(): void
    {
        mkdir($this->root . '/web');
        $path = Installer::write($this->root, $this->root . '/vendor', ['web-root' => 'web']);

        $this->assertSame($this->root . '/web/health-check.php', $path);
        $contents = (string)file_get_contents($path);
        $this->assertStringContainsString("'/../vendor/autoload.php'", $contents);
        $this->assertStringContainsString("'/wp-load.php'", $contents);
    }

    public function testWriteWithOptions(): void
    {
        $path = Installer::write(
            $this->root,
            $this->root . '/vendor',
            ['web-root' => 'public', 'wp-load' => 'public/wp/wp-load.php', 'filename' => '_health.php']
        );

        $this->assertSame($this->root . '/public/_health.php', $path);
        $this->assertStringContainsString("'/wp/wp-load.php'", (string)file_get_contents($path));
    }

    public function testWriteReplacesExistingFile(): void
    {
        file_put_contents($this->root . '/public/health-check.php', 'old');
        Installer::write($this->root, $this->root . '/vendor', ['web-root' => 'public']);

        $this->assertStringStartsWith('<?php', (string)file_get_contents($this->root . '/public/health-check.php'));
    }

    public function testMissingWebRootThrows(): void
    {
        $this->expectException(RuntimeException::class);
        Installer::write($this->root, $this->root . '/vendor', ['web-root' => 'missing']);
    }

    /**
     * @param string $path
     */
    private function remove(string $path): void
    {
        if (!is_dir($path)) {
            @unlink($path);
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->remove("$path/$entry");
            }
        }
        rmdir($path);
    }
}
