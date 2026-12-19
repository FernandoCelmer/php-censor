<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Helper;

use Override;
use PHPCensor\Helper\Asset;
use PHPUnit\Framework\TestCase;

use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function preg_quote;
use function rmdir;
use function sys_get_temp_dir;
use function trim;
use function uniqid;
use function unlink;

/**
 * @internal
 */
class AssetTest extends TestCase
{
    private string $dir;

    #[Override]
    protected function setUp(): void
    {
        Asset::reset();

        $this->dir = sys_get_temp_dir() . '/asset-test-' . uniqid() . '/';
        mkdir($this->dir . 'assets/css', 0o777, true);
        mkdir($this->dir . 'assets/vendor/lib', 0o777, true);
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach (['assets/css/a.css', 'assets/vendor/lib/v.js'] as $file) {
            @unlink($this->dir . $file);
        }

        rmdir($this->dir . 'assets/css');
        rmdir($this->dir . 'assets/vendor/lib');
        rmdir($this->dir . 'assets/vendor');
        rmdir($this->dir . 'assets');
        rmdir($this->dir);

        Asset::reset();
    }

    public function testUrlAppendsReleaseAndContentHash(): void
    {
        file_put_contents($this->dir . 'assets/css/a.css', 'body{}');

        $url = Asset::url('css/a.css', 'http://host/', $this->dir);

        $this->assertMatchesRegularExpression(
            '#^http://host/assets/css/a\.css\?v=' . preg_quote($this->release(), '#') . '-[0-9a-f]{8}$#',
            $url
        );
    }

    public function testUrlChangesWhenContentChanges(): void
    {
        $file = $this->dir . 'assets/css/a.css';

        file_put_contents($file, 'body{}');
        $first = Asset::url('css/a.css', 'http://host/', $this->dir);

        Asset::reset();
        file_put_contents($file, 'body{color:red}');
        $second = Asset::url('css/a.css', 'http://host/', $this->dir);

        $this->assertNotSame($first, $second);
    }

    public function testVendorAssetUsesReleaseOnly(): void
    {
        file_put_contents($this->dir . 'assets/vendor/lib/v.js', 'var a;');

        $this->assertSame(
            'http://host/assets/vendor/lib/v.js?v=' . $this->release(),
            Asset::url('vendor/lib/v.js', 'http://host/', $this->dir)
        );
    }

    public function testMissingFileFallsBackToRelease(): void
    {
        $this->assertSame(
            'http://host/assets/css/none.css?v=' . $this->release(),
            Asset::url('css/none.css', 'http://host/', $this->dir)
        );
    }

    public function testVersionIsCachedPerRequest(): void
    {
        $file = $this->dir . 'assets/css/a.css';

        file_put_contents($file, 'one');
        $first = Asset::url('css/a.css', 'http://host/', $this->dir);

        file_put_contents($file, 'two');

        $this->assertSame($first, Asset::url('css/a.css', 'http://host/', $this->dir));
    }

    private function release(): string
    {
        return trim((string) file_get_contents(ROOT_DIR . 'VERSION.md'));
    }
}
