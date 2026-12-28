<?php

declare(strict_types=1);

namespace MjmlPHP\Layout;

use MjmlPHP\Context\RenderContext;
use MjmlPHP\Helper\WidthParser;

/**
 * @internal
 */
final readonly class GroupLayout
{
    /** @param array<string, string|null> $attributes */
    public function __construct(
        private array $attributes,
        private RenderContext $renderContext,
        private int|float $horizontalPadding = 0,
    ) {}

    public function getChildContainerWidth(): string
    {
        $parentWidth = $this->renderContext->containerWidth;
        $nonRawSiblings = $this->renderContext->nonRawSiblings;
        $width = $this->attributes['width'] ?? null;
        $containerWidth = $width === null
            ? ((float) $parentWidth / max($nonRawSiblings, 1)) . 'px'
            : $width;
        $parsed = WidthParser::parse($containerWidth);

        if ($parsed['unit'] === '%') {
            return ((float) $parentWidth * $parsed['value'] / 100 - $this->horizontalPadding) . 'px';
        }

        return ($parsed['value'] - $this->horizontalPadding) . 'px';
    }

    /** @return array{unit: string, parsedWidth: float} */
    private function getParsedWidth(): array
    {
        $nonRawSiblings = $this->renderContext->nonRawSiblings;
        $width = $this->attributes['width'] ?? null;

        if ($width === null) {
            $width = (100 / max($nonRawSiblings, 1)) . '%';
        }

        $parsed = WidthParser::parse($width, parseFloatToInt: false);

        return ['unit' => $parsed['unit'], 'parsedWidth' => $parsed['value']];
    }

    public function getWidthAsPixel(): string
    {
        $containerWidth = $this->renderContext->containerWidth;
        $width = $this->getParsedWidth();
        $parsed = WidthParser::parse($width['parsedWidth'] . $width['unit']);

        if ($parsed['unit'] === '%') {
            return ((float) $containerWidth * $parsed['value'] / 100) . 'px';
        }

        return $parsed['value'] . 'px';
    }

    /** @return array{className: string, width: string, unit: string} */
    public function getWidthClass(): array
    {
        $parsed = $this->getParsedWidth();
        $width = (string) $parsed['parsedWidth'];
        $className = match ($parsed['unit']) {
            '%' => 'mj-column-per-' . str_replace('.', '-', $width),
            default => 'mj-column-px-' . str_replace('.', '-', $width),
        };

        return ['className' => $className, 'width' => $width, 'unit' => $parsed['unit']];
    }

    public function getElementWidth(?string $width): string
    {
        $containerWidth = $this->renderContext->containerWidth;
        $nonRawSiblings = $this->renderContext->nonRawSiblings;
        $groupWidth = (float) $this->getChildContainerWidth();

        if ($width === null) {
            return ((int) ((float) $containerWidth) / max((int) $nonRawSiblings, 1)) . 'px';
        }

        $parsed = WidthParser::parse($width);

        if ($parsed['unit'] === '%') {
            return (100 * $parsed['value'] / max($groupWidth, 1)) . 'px';
        }

        return $parsed['value'] . $parsed['unit'];
    }
}
