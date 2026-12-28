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
        $parentWidth = (float) $this->renderContext->containerWidth;
        $width = $this->getWidthAttribute()
            ?? ColumnLayout::jsNumberString($parentWidth / max($this->renderContext->nonRawSiblings, 1)) . 'px';
        $parsed = WidthParser::parse($width, parseFloatToInt: false);
        $pixels = $parsed['unit'] === '%' ? $parentWidth * $parsed['value'] / 100 : $parsed['value'];

        return ColumnLayout::jsNumberString($pixels - $this->horizontalPadding) . 'px';
    }

    /** The width, or null if it is missing or empty. */
    private function getWidthAttribute(): ?string
    {
        $width = $this->attributes['width'] ?? '';

        return $width === '' ? null : $width;
    }

    /** @return array{value: float, unit: string} */
    private function getParsedWidth(): array
    {
        $width = $this->getWidthAttribute()
            ?? ColumnLayout::jsNumberString(100 / max($this->renderContext->nonRawSiblings, 1)) . '%';

        return WidthParser::parse($width, parseFloatToInt: false);
    }

    public function getWidthAsPixel(): string
    {
        $parsed = $this->getParsedWidth();
        $pixels = $parsed['unit'] === '%'
            ? (float) $this->renderContext->containerWidth * $parsed['value'] / 100
            : $parsed['value'];

        return ColumnLayout::jsNumberString($pixels) . 'px';
    }

    /** @return array{className: string, width: string, unit: string} */
    public function getWidthClass(): array
    {
        $parsed = $this->getParsedWidth();

        return [
            'className' => ($parsed['unit'] === '%' ? 'mj-column-per-' : 'mj-column-px-') . (int) $parsed['value'],
            'width' => ColumnLayout::jsNumberString($parsed['value']),
            'unit' => $parsed['unit'],
        ];
    }

    public function getElementWidth(?string $width): string
    {
        if ($width === null || $width === '') {
            $containerWidth = (int) $this->renderContext->containerWidth;

            return ColumnLayout::jsNumberString($containerWidth / max($this->renderContext->nonRawSiblings, 1)) . 'px';
        }

        $parsed = WidthParser::parse($width, parseFloatToInt: false);

        if ($parsed['unit'] === '%') {
            $groupWidth = (float) $this->getChildContainerWidth();

            return ColumnLayout::jsNumberString(100 * $parsed['value'] / max($groupWidth, 1)) . 'px';
        }

        return ColumnLayout::jsNumberString($parsed['value']) . $parsed['unit'];
    }
}
