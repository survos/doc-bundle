<?php

declare(strict_types=1);

namespace Survos\DocBundle\Screenshot;

use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Profiler\Profiler;

/**
 * Turns the profiler off for requests from the Screenshotter (its User-Agent carries
 * Screenshotter::USER_AGENT_MARK): no profile is written and, without an X-Debug-Token, no web debug
 * toolbar is injected into the page being captured. A no-op where there is no profiler (prod).
 */
final readonly class DisableProfilerForScreenshots
{
    public function __construct(private ?Profiler $profiler = null)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (null !== $this->profiler && str_contains((string) $event->getRequest()->headers->get('User-Agent'), Screenshotter::USER_AGENT_MARK)) {
            $this->profiler->disable();
        }
    }
}
