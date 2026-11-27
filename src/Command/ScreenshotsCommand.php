<?php

declare(strict_types=1);

namespace Survos\DocBundle\Command;

use Survos\DocBundle\Screenshot\LocalServer;
use Survos\DocBundle\Screenshot\ScreenshotCollector;
use Survos\DocBundle\Screenshot\ScreenshotManifest;
use Survos\DocBundle\Screenshot\Screenshotter;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RouterInterface;

#[AsCommand('doc:screenshots', 'Screenshot every route marked #[Screenshot] for the gallery')]
final readonly class ScreenshotsCommand
{
    public function __construct(
        private ScreenshotCollector $collector,
        private ScreenshotManifest $manifest,
        private Screenshotter $screenshotter,
        private RouterInterface $router,
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
    ) {
    }

    /** @param list<string> $names */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Only these screenshot names (default: all)')] array $names = [],
        #[Option('Base URL (default: this checkout\'s Symfony local server, else DEFAULT_URI)')] ?string $base = null,
        #[Option('List the screenshots without taking them')] bool $list = false,
    ): int {
        $shots = $this->collector->collect();
        if ([] !== $names) {
            $shots = array_values(array_filter($shots, static fn (array $s): bool => \in_array($s['screenshot']->name, $names, true)));
        }
        if ([] === $shots) {
            $io->warning('Nothing to take. Mark controller actions with #[Survos\DocBundle\Attribute\Screenshot(\'name\')].');

            return Command::SUCCESS;
        }

        $context = $this->router->getContext();
        $base = rtrim($base ?? LocalServer::baseUrl($this->projectDir, $context->getScheme().'://'.$context->getHost()), '/');

        if ($list) {
            $io->table(['name', 'route', 'url'], array_map(static fn (array $s): array => [$s['screenshot']->name, $s['route'], $base.$s['path']], $shots));

            return Command::SUCCESS;
        }

        // keep earlier entries this run does not retake (a run limited to some names)
        $entries = [];
        foreach ($this->manifest->read() as $entry) {
            $entries[$entry['name']] = $entry;
        }
        $failed = 0;
        foreach ($shots as ['route' => $route, 'path' => $path, 'screenshot' => $shot]) {
            $url = $base.$path;
            $file = $shot->name.'.'.$shot->format;
            $started = microtime(true);
            try {
                $size = $this->screenshotter->capture($url, $this->manifest->dir().'/'.$file, $shot->captureOptions());
                if (($size['status'] ?? 200) >= 400) {
                    throw new \RuntimeException(sprintf('HTTP %d', $size['status']));
                }
            } catch (\Throwable $e) {
                ++$failed;
                $io->error(sprintf('%s (%s): %s', $shot->name, $url, $e->getMessage()));
                continue;
            }
            $entries[$shot->name] = [
                'name' => $shot->name,
                'file' => $file,
                'route' => $route,
                'url' => $url,
                'caption' => $shot->caption,
                'width' => $size['width'],
                'height' => $size['height'],
                'takenAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            ];
            $io->writeln(sprintf('  <info>%s</info> %s  %dx%d  %.1fs', $shot->name, $url, $size['width'], $size['height'], microtime(true) - $started));
        }
        $this->screenshotter->close();

        // gallery order follows the routes, then anything older
        $order = array_flip(array_map(static fn (array $s): string => $s['screenshot']->name, $this->collector->collect()));
        uasort($entries, static fn (array $a, array $b): int => ($order[$a['name']] ?? \PHP_INT_MAX) <=> ($order[$b['name']] ?? \PHP_INT_MAX));
        $this->manifest->write(array_values($entries));

        $io->success(sprintf('%d of %d screenshot(s) in %s.', \count($shots) - $failed, \count($shots), $this->manifest->dir()));

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
