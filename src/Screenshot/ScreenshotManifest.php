<?php

declare(strict_types=1);

namespace Survos\DocBundle\Screenshot;

/**
 * screenshots.json next to the images: what doc:screenshots took, for the gallery page.
 */
final readonly class ScreenshotManifest
{
    public const string FILE = 'screenshots.json';

    public function __construct(private string $dir, private string $publicDir)
    {
    }

    public function dir(): string
    {
        return rtrim($this->dir, '/');
    }

    /** The web path of a file in dir(), or null when dir() is outside the public directory. */
    public function webPath(string $file): ?string
    {
        $public = rtrim($this->publicDir, '/').'/';

        return str_starts_with($this->dir().'/', $public) ? '/'.substr($this->dir().'/'.$file, \strlen($public)) : null;
    }

    /** @return list<array{name: string, file: string, route: ?string, url: string, caption: ?string, width: int, height: int, takenAt: string}> */
    public function read(): array
    {
        $path = $this->dir().'/'.self::FILE;

        return is_file($path) ? json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR) : [];
    }

    /** @param list<array{name: string, file: string, route: ?string, url: string, caption: ?string, width: int, height: int, takenAt: string}> $entries */
    public function write(array $entries): void
    {
        if (!is_dir($this->dir())) {
            mkdir($this->dir(), 0777, true);
        }
        file_put_contents($this->dir().'/'.self::FILE, json_encode($entries, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)."\n");
    }
}
