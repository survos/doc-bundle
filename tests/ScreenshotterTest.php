<?php

declare(strict_types=1);

namespace Survos\DocBundle\Tests;

use PHPUnit\Framework\TestCase;
use Survos\DocBundle\Screenshot\Screenshotter;

final class ScreenshotterTest extends TestCase
{
    public function testCapturesALocalPage(): void
    {
        $dir = sys_get_temp_dir().'/survos-doc-screenshot-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/page.html", '<!doctype html><body style="margin:0"><div style="height:1500px">tall</div><p id="late" style="margin:0"></p><script>setTimeout(() => document.getElementById("late").className = "ready", 200)</script>');

        $screenshotter = new Screenshotter(getenv('CHROME_PATH') ?: null);
        try {
            $full = $screenshotter->capture("file://$dir/page.html", "$dir/full.png", ['width' => 800, 'height' => 600, 'wait' => '.ready']);
            $viewport = $screenshotter->capture("file://$dir/page.html", "$dir/top.jpg", ['width' => 800, 'height' => 600, 'fullPage' => false]);
        } catch (\Throwable $e) {
            self::markTestSkipped('No usable Chrome: '.$e->getMessage());
        } finally {
            $screenshotter->close();
        }

        self::assertSame([800, 1500], [$full['width'], $full['height']]);
        self::assertSame([800, 1500], \array_slice(getimagesize("$dir/full.png"), 0, 2));
        self::assertSame(\IMAGETYPE_JPEG, getimagesize("$dir/top.jpg")[2]);
        self::assertSame([800, 600], [$viewport['width'], $viewport['height']]);
    }
}
