<?php

declare(strict_types=1);

namespace Survos\DocBundle\Attribute;

/**
 * Marks a controller action for doc:screenshots. Repeat it for several shots of one route (other
 * parameters, a tab clicked open, a narrow viewport):
 *
 *     #[Route('/{slug}', name: 'app_show')]
 *     #[Screenshot('show', params: ['slug' => 'chijal'], wait: '.custom-list-content')]
 *     #[Screenshot('show-artists', params: ['slug' => 'chijal'], click: ['#tab-artists'], caption: 'Artists tab')]
 *     public function show(string $slug): Response
 *
 * The file is "{name}.{format}" in survos_doc.screenshot_dir, and the gallery at
 * survos_doc_screenshots shows them in the order doc:screenshots took them.
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class Screenshot
{
    /**
     * @param array<string, scalar> $params route parameters
     * @param list<string>          $click  CSS selectors clicked in order before the capture
     */
    public function __construct(
        public string $name,
        public array $params = [],
        public ?string $caption = null,
        public ?string $wait = null,
        public array $click = [],
        public int $width = 1440,
        public int $height = 900,
        public bool $fullPage = true,
        public int $delay = 0,
        public string $format = 'png',
    ) {
    }

    /** @return array{width: int, height: int, fullPage: bool, wait: ?string, click: list<string>, delay: int} */
    public function captureOptions(): array
    {
        return ['width' => $this->width, 'height' => $this->height, 'fullPage' => $this->fullPage, 'wait' => $this->wait, 'click' => $this->click, 'delay' => $this->delay];
    }
}
