<?php

declare(strict_types=1);

namespace Survos\DocBundle\Screenshot;

use Symfony\Component\Process\Process;

/**
 * The base URL screenshots are taken against: the Symfony local server of this checkout when one runs
 * (https preferred), else $fallback (the router's default URI).
 */
final class LocalServer
{
    public static function baseUrl(string $projectDir, string $fallback): string
    {
        if (!class_exists(Process::class)) {
            return rtrim($fallback, '/');
        }
        $process = new Process(['symfony', 'local:server:status', '--no-ansi'], $projectDir);
        try {
            $process->run();
        } catch (\Throwable) {
            return rtrim($fallback, '/');
        }
        if (!$process->isSuccessful() || !preg_match_all('#https?://[A-Za-z0-9.\-_:]+#', $process->getOutput(), $m)) {
            return rtrim($fallback, '/');
        }
        $urls = array_unique($m[0]);
        usort($urls, static fn (string $a, string $b): int => str_starts_with($b, 'https://') <=> str_starts_with($a, 'https://'));

        return rtrim($urls[0], '/');
    }
}
