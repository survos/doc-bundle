<?php

declare(strict_types=1);

namespace Survos\DocBundle\Screenshot;

use Survos\DocBundle\Attribute\Screenshot;
use Symfony\Component\Routing\RouterInterface;

/**
 * Finds every #[Screenshot] on a routed controller action (GET routes only), in route order.
 */
final readonly class ScreenshotCollector
{
    public function __construct(private RouterInterface $router)
    {
    }

    /** @return list<array{route: string, path: string, screenshot: Screenshot}> */
    public function collect(): array
    {
        $found = [];
        $seen = [];
        foreach ($this->router->getRouteCollection() as $routeName => $route) {
            $controller = $route->getDefault('_controller');
            // only a page a browser can open: an action may also carry POST routes (form handlers)
            if (!\is_string($controller) || ([] !== $route->getMethods() && !\in_array('GET', $route->getMethods(), true))) {
                continue;
            }
            [$class, $method] = str_contains($controller, '::') ? explode('::', $controller, 2) : [$controller, '__invoke'];
            if (!method_exists($class, $method)) {
                continue;
            }
            foreach ((new \ReflectionMethod($class, $method))->getAttributes(Screenshot::class) as $attribute) {
                $shot = $attribute->newInstance();
                // a localized route shows up once per locale (name.en, name.es); one shot is enough
                if (isset($seen[$shot->name])) {
                    continue;
                }
                $seen[$shot->name] = true;
                $found[] = [
                    'route' => $route->getDefault('_canonical_route') ?? $routeName,
                    'path' => $this->router->generate($routeName, $shot->params),
                    'screenshot' => $shot,
                ];
            }
        }

        return $found;
    }
}
