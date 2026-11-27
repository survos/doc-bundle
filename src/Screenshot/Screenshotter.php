<?php

declare(strict_types=1);

namespace Survos\DocBundle\Screenshot;

use HeadlessChromium\Browser;
use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Exception\OperationTimedOut;
use HeadlessChromium\Page;

/**
 * Screenshots through headless Chrome over the DevTools protocol (chrome-php/chrome): the installed
 * Google Chrome or Chromium (or CHROME_PATH), no Node server and no chromedriver to keep in step.
 *
 * One browser stays open for every capture() until close() or destruction, so a batch pays Chrome's
 * startup once. .wip hosts go through the Symfony local proxy, which also serves their local TLS
 * certificate (hence ignoreCertificateErrors); that needs its own browser, started on first use.
 *
 * By default the app's profiler is off for these requests (see DisableProfilerForScreenshots), so
 * pages render without the web debug toolbar; pass 'profiler' => true to keep it.
 */
final class Screenshotter
{
    public const string WIP_PROXY = '127.0.0.1:7080';
    /** Appended to Chrome's User-Agent; DisableProfilerForScreenshots turns the profiler off when it sees it. */
    public const string USER_AGENT_MARK = 'SurvosScreenshot';

    /** @var array<string, Browser> keyed by proxy ('' for none) */
    private array $browsers = [];

    public function __construct(private readonly ?string $chromeBinary = null)
    {
    }

    /**
     * Saves $url to $file; the extension picks the format (png, jpg/jpeg or webp).
     *
     * @param array{width?: int, height?: int, fullPage?: bool, wait?: ?string, click?: list<string>, delay?: int, quality?: int, timeout?: int, profiler?: bool} $options
     *
     * @return array{width: int, height: int, status: ?int} the captured size and the page's HTTP status (null when the browser does not report one)
     */
    public function capture(string $url, string $file, array $options = []): array
    {
        $width = $options['width'] ?? 1440;
        $height = $options['height'] ?? 900;
        $timeout = $options['timeout'] ?? 30_000;
        $format = match ($ext = strtolower(pathinfo($file, \PATHINFO_EXTENSION))) {
            'png' => 'png',
            'jpg', 'jpeg' => 'jpeg',
            'webp' => 'webp',
            default => throw new \InvalidArgumentException(sprintf('Unsupported screenshot format ".%s" in %s; use .png, .jpg or .webp.', $ext, $file)),
        };

        $page = $this->browserFor($url)->createPage();
        try {
            $page->setViewport($width, $height)->await();
            if (!($options['profiler'] ?? false)) {
                $page->setUserAgent($page->evaluate('navigator.userAgent')->getReturnValue().' '.self::USER_AGENT_MARK)->await();
            }
            $navigation = $page->navigate($url);
            try {
                // network idle catches late XHR/fetch; pages that keep a connection open (SSE, Mercure) never get
                // there, and by then they have loaded anyway
                $navigation->waitForNavigation(Page::NETWORK_IDLE, $timeout);
            } catch (OperationTimedOut) {
            }

            $status = $page->evaluate("performance.getEntriesByType('navigation')[0]?.responseStatus || null")->getReturnValue();

            foreach ($options['click'] ?? [] as $selector) {
                $page->waitUntilContainsElement($selector, $timeout);
                $page->evaluate(sprintf('document.querySelector(%s).click()', json_encode($selector, \JSON_THROW_ON_ERROR)))->getReturnValue();
                usleep(300_000);
            }
            if (null !== ($options['wait'] ?? null)) {
                $page->waitUntilContainsElement($options['wait'], $timeout);
            }
            if (($options['delay'] ?? 0) > 0) {
                usleep($options['delay'] * 1000);
            }

            $shot = ['format' => $format];
            if ('png' !== $format) {
                $shot['quality'] = $options['quality'] ?? 85;
            }
            $size = ['width' => $width, 'height' => $height, 'status' => $status];
            if ($options['fullPage'] ?? true) {
                $clip = $page->getFullPageClip();
                $shot += ['clip' => $clip, 'captureBeyondViewport' => true];
                $size = ['width' => (int) $clip->getWidth(), 'height' => (int) $clip->getHeight(), 'status' => $status];
            }

            if (!is_dir($dir = \dirname($file))) {
                mkdir($dir, 0777, true);
            }
            $page->screenshot($shot)->saveToFile($file, $timeout);

            return $size;
        } finally {
            $page->close();
        }
    }

    public function close(): void
    {
        foreach ($this->browsers as $browser) {
            $browser->close();
        }
        $this->browsers = [];
    }

    public function __destruct()
    {
        $this->close();
    }

    private function browserFor(string $url): Browser
    {
        $proxy = str_ends_with((string) parse_url($url, \PHP_URL_HOST), '.wip') ? self::WIP_PROXY : '';

        return $this->browsers[$proxy] ??= (new BrowserFactory($this->chromeBinary ?: null))->createBrowser(array_filter([
            'headless' => true,
            'ignoreCertificateErrors' => true,
            'proxyServer' => $proxy ?: null,
            // Chrome refuses to sandbox as root, which is how containers usually run
            'noSandbox' => \function_exists('posix_geteuid') && 0 === posix_geteuid(),
            'customFlags' => ['--hide-scrollbars'],
        ], static fn ($v) => null !== $v && false !== $v));
    }
}
