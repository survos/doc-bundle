<?php

declare(strict_types=1);

namespace Survos\DocBundle\Command;

use Survos\DocBundle\Screenshot\LocalServer;
use Survos\DocBundle\Screenshot\Screenshotter;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RouterInterface;

#[AsCommand('doc:screenshot', 'Screenshot one URL, or a path on this app, with headless Chrome')]
final readonly class ScreenshotCommand
{
    public function __construct(
        private Screenshotter $screenshotter,
        private RouterInterface $router,
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('An absolute URL, or a path on this app (/admin)')] string $url,
        #[Argument('File name; the extension picks the format (default: a timestamp.png)')] string $name = '',
        #[Option('Directory')] string $dir = 'public/screenshots',
        #[Option('Base URL for a path (default: this checkout\'s Symfony local server, else DEFAULT_URI)')] ?string $base = null,
        #[Option('Viewport width')] int $width = 1440,
        #[Option('Viewport height')] int $height = 900,
        #[Option('Only the viewport, not the whole page')] bool $viewport = false,
        #[Option('CSS selector to wait for')] ?string $wait = null,
    ): int {
        if (!preg_match('#^https?://#i', $url)) {
            $context = $this->router->getContext();
            $base ??= LocalServer::baseUrl($this->projectDir, $context->getScheme().'://'.$context->getHost());
            $url = rtrim($base, '/').'/'.ltrim($url, '/');
        }
        $name = '' !== $name ? $name : (new \DateTimeImmutable())->format('Y-m-d-H-i-s');
        if ('' === pathinfo($name, \PATHINFO_EXTENSION)) {
            $name .= '.png';
        }
        $file = rtrim($dir, '/').'/'.$name;

        $started = microtime(true);
        try {
            $size = $this->screenshotter->capture($url, $file, ['width' => $width, 'height' => $height, 'fullPage' => !$viewport, 'wait' => $wait]);
        } catch (\Throwable $e) {
            $io->error(sprintf("%s: %s\nChrome or Chromium must be installed; set CHROME_PATH if it is not found.", $url, $e->getMessage()));

            return Command::FAILURE;
        }
        $io->writeln(sprintf('%s → <href=file://%s>%s</> (%dx%d, %.1fs)', $url, realpath($file), $file, $size['width'], $size['height'], microtime(true) - $started));

        return Command::SUCCESS;
    }
}
