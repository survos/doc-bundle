<?php

declare(strict_types=1);

namespace Survos\DocBundle\Controller;

use Survos\DocBundle\Screenshot\ScreenshotManifest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * The gallery of what doc:screenshots last took (screenshots.json in survos_doc.screenshot_dir).
 * Override templates/bundles/SurvosDocBundle/screenshots.html.twig to restyle it.
 */
final readonly class ScreenshotController
{
    public function __construct(private ScreenshotManifest $manifest, private Environment $twig)
    {
    }

    #[Route('/screenshots', name: 'survos_doc_screenshots', methods: ['GET'])]
    public function __invoke(): Response
    {
        $shots = array_map(fn (array $entry): array => $entry + ['src' => $this->manifest->webPath($entry['file'])], $this->manifest->read());

        return new Response($this->twig->render('@SurvosDoc/screenshots.html.twig', ['shots' => $shots]));
    }
}
