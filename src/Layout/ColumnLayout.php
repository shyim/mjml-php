<?php

declare(strict_types=1);

namespace MjmlPHP\Layout;

use MjmlPHP\Context\RenderContext;
use MjmlPHP\Helper\WidthParser;

/**
 * @internal
 */
final readonly class ColumnLayout
{
    /** @param array<string, string|null> $attributes */
    public function __construct(
        private array $attributes,
        private RenderContext $renderContext,
        private int|float $horizontalInsets = 0,
    ) {}

    public function getChildContainerWidth(): string
    {
        $parentWidth = $this->renderContext->containerWidth;
        $nonRawSiblings = $this->renderContext->nonRawSiblings;
        $allPaddings = $this->horizontalInsets;

        $width = $this->getAttribute('width');
        if ($width === null || $width === '') {
            $containerWidth = self::jsNumberString((float) $parentWidth / max($nonRawSiblings, 1)) . 'px';
        } else {
            $containerWidth = $width;
        }

        $parsed = WidthParser::parse($containerWidth, parseFloatToInt: false);

        if ($parsed['unit'] === '%') {
            $containerWidth = self::jsNumberString((float) $parentWidth * $parsed['value'] / 100 - $allPaddings) . 'px';
        } else {
            $containerWidth = self::jsNumberString($parsed['value'] - $allPaddings) . 'px';
        }

        return $containerWidth;
    }

    /** @return array{className: string, width: string, unit: string} */
    public function getWidthClass(): array
    {
        $parsed = $this->hasColumnGutter()
            ? $this->getDesktopWidth()
            : $this->getParsedWidth();

        $parsedWidth = $parsed['unit'] === 'px'
            ? self::normalizePxValue($parsed['parsedWidth'])
            : $parsed['parsedWidth'];
        $widthToken = $parsed['unit'] === 'px'
            ? (string) $parsedWidth
            : self::jsNumberString((float) $parsedWidth);
        $formattedClassNb = str_replace('.', '-', $widthToken);

        $className = match ($parsed['unit']) {
            '%' => "mj-column-per-{$formattedClassNb}",
            default => "mj-column-px-{$formattedClassNb}",
        };

        return [
            'className' => $className,
            'width' => $widthToken,
            'unit' => $parsed['unit'],
        ];
    }

    public function getMobileWidth(): string
    {
        $containerWidth = $this->renderContext->containerWidth;
        $nonRawSiblings = $this->renderContext->nonRawSiblings;
        $width = $this->getAttribute('width');
        $mobileWidth = $this->getAttribute('mobileWidth');

        // MJML attribute convention: presence-as-value. The `mobileWidth`
        // attribute opts in by literally having the value "mobileWidth".
        if ($mobileWidth !== 'mobileWidth') {
            return '100%';
        }

        if ($this->renderContext->isInGroup && $this->hasColumnGutter()) {
            $desktop = $this->getDesktopWidth();
            if ($desktop['unit'] === '%') {
                return self::jsNumberString($desktop['parsedWidth']) . '%';
            }

            $percent = $desktop['parsedWidth'] / max((int) ((float) $containerWidth), 1) * 100;

            return self::jsNumberString(self::normalizeUnitValue($percent)) . '%';
        }

        if ($width === null || $width === '') {
            return ((int) (100 / max($nonRawSiblings, 1))) . '%';
        }

        $parsed = WidthParser::parse($width, parseFloatToInt: false);

        if ($parsed['unit'] === '%') {
            return $width;
        }

        $val = $parsed['value'] / max((int) ((float) $containerWidth), 1) * 100;
        return self::jsNumberString(self::normalizeUnitValue($val)) . '%';
    }

    public function getWidthAsPixel(): string
    {
        $containerWidth = $this->renderContext->containerWidth;
        $parsed = WidthParser::parse($this->getParsedWidthString(), parseFloatToInt: false);

        if ($parsed['unit'] === '%') {
            return self::normalizePxValue((float) $containerWidth * $parsed['value'] / 100) . 'px';
        }

        return self::normalizePxValue($parsed['value']) . 'px';
    }

    /** Round to the nearest CSS pixel, matching MJML 5.4.0. */
    private static function normalizePxValue(float $value): int
    {
        return (int) round($value);
    }

    private function getParsedWidthString(): string
    {
        $nonRawSiblings = $this->renderContext->nonRawSiblings;
        $width = $this->getAttribute('width');

        if ($width === null || $width === '') {
            $width = self::jsNumberString(100 / max($nonRawSiblings, 1)) . '%';
        }

        $parsed = WidthParser::parse($width, parseFloatToInt: false);

        return self::jsNumberString($parsed['value']) . $parsed['unit'];
    }

    /**
     * @return array{unit: string, parsedWidth: float}
     */
    private function getParsedWidth(): array
    {
        $nonRawSiblings = $this->renderContext->nonRawSiblings;
        $width = $this->getAttribute('width');

        if ($width === null || $width === '') {
            $width = self::jsNumberString(100 / max($nonRawSiblings, 1)) . '%';
        }

        $parsed = WidthParser::parse($width, parseFloatToInt: false);

        return [
            'unit' => $parsed['unit'],
            'parsedWidth' => $parsed['value'],
        ];
    }

    /**
     * @return array{unit: string, parsedWidth: float}
     */
    private function getDesktopWidth(): array
    {
        $parsed = $this->getParsedWidth();
        $unit = $parsed['unit'];
        $parsedWidth = $parsed['parsedWidth'];

        if (!$this->hasColumnGutter()) {
            return [
                'parsedWidth' => $unit === 'px' ? (float) self::normalizePxValue($parsedWidth) : $parsedWidth,
                'unit' => $unit,
            ];
        }

        $sibling = max($this->renderContext->sibling, 1);
        $gutter = $this->getNormalizedGutterValue($unit);
        $reduction = ($gutter * ($sibling - 1)) / $sibling;
        $reducedWidth = max(0.0, self::normalizeUnitValue($parsedWidth - $reduction));

        if ($unit === 'px') {
            $floorWidth = (int) floor($reducedWidth);
            $fractional = $reducedWidth - $floorWidth;
            $extraPixels = max(0, min($sibling, (int) round($sibling * $fractional)));

            return [
                'parsedWidth' => (float) ($floorWidth + ($this->renderContext->index < $extraPixels ? 1 : 0)),
                'unit' => $unit,
            ];
        }

        return [
            'parsedWidth' => $reducedWidth,
            'unit' => $unit,
        ];
    }

    public function getDesktopGutterClassName(): string
    {
        $gutterUnit = $this->getParsedWidth()['unit'];
        $gutter = $this->getNormalizedGutterValue($gutterUnit);
        $gutterUnitToken = $gutterUnit === '%' ? 'per' : $gutterUnit;
        $directionToken = $this->renderContext->direction === 'rtl' ? '-rtl' : '';
        $normalizedGutter = $gutterUnit === 'px'
            ? self::normalizePxValue($gutter)
            : $gutter;
        $gutterToken = str_replace('.', '-', self::formatUnitValue((float) $normalizedGutter));
        $sibling = max($this->renderContext->sibling, 1);
        $position = $this->renderContext->index + 1;

        return "mj-column-gutter-{$sibling}-{$position}-{$gutterUnitToken}-{$gutterToken}{$directionToken}";
    }

    private function getNormalizedGutterValue(string $targetUnit): float
    {
        $gutter = $this->renderContext->gutter;
        if ($gutter === null || $gutter === '') {
            return 0.0;
        }

        $parsed = WidthParser::parse($gutter, parseFloatToInt: false);
        if ($parsed['unit'] === $targetUnit) {
            return $parsed['value'];
        }

        $containerWidth = (float) $this->renderContext->containerWidth;

        if ($targetUnit === '%' && $parsed['unit'] === 'px') {
            return ($parsed['value'] / max($containerWidth, 1.0)) * 100;
        }

        if ($targetUnit === 'px' && $parsed['unit'] === '%') {
            return $containerWidth * $parsed['value'] / 100;
        }

        return $parsed['value'];
    }

    /**
     * @return array{top: float, right: float, bottom: float, left: float}
     */
    private function getDesktopPaddingValues(string $unit): array
    {
        $zeros = ['top' => 0.0, 'right' => 0.0, 'bottom' => 0.0, 'left' => 0.0];
        $sibling = $this->renderContext->sibling;
        if ($sibling <= 1) {
            return $zeros;
        }

        $gutter = $this->getNormalizedGutterValue($unit);
        $normalizedGutter = $unit === 'px' ? (float) self::normalizePxValue($gutter) : $gutter;
        $halfLeading = $unit === 'px' ? ceil($normalizedGutter / 2) : $normalizedGutter / 2;
        $halfTrailing = $unit === 'px' ? floor($normalizedGutter / 2) : $normalizedGutter / 2;
        $isRtl = $this->renderContext->direction === 'rtl';
        $first = $this->renderContext->first;
        $last = $this->renderContext->last;

        if ($isRtl) {
            return [
                'top' => 0.0,
                'right' => $first ? 0.0 : $halfTrailing,
                'bottom' => 0.0,
                'left' => $last ? 0.0 : $halfLeading,
            ];
        }

        return [
            'top' => 0.0,
            'right' => $last ? 0.0 : $halfLeading,
            'bottom' => 0.0,
            'left' => $first ? 0.0 : $halfTrailing,
        ];
    }

    /**
     * @return array{top: float, right: float, bottom: float, left: float}
     */
    private function getMobilePaddingValues(): array
    {
        $gutter = $this->getNormalizedGutterValue('%');
        $half = $gutter / 2;

        return [
            'top' => $this->renderContext->first ? 0.0 : $half,
            'right' => 0.0,
            'bottom' => $this->renderContext->last ? 0.0 : $half,
            'left' => 0.0,
        ];
    }

    private static function formatPadding(float $top, float $right, float $bottom, float $left, string $unit): string
    {
        if ($unit === 'px') {
            return self::normalizePxValue($top) . 'px '
                . self::normalizePxValue($right) . 'px '
                . self::normalizePxValue($bottom) . 'px '
                . self::normalizePxValue($left) . 'px';
        }

        return self::formatUnitValue($top) . $unit . ' '
            . self::formatUnitValue($right) . $unit . ' '
            . self::formatUnitValue($bottom) . $unit . ' '
            . self::formatUnitValue($left) . $unit;
    }

    public function getDesktopPadding(): string
    {
        $unit = $this->getParsedWidth()['unit'];
        $values = $this->getDesktopPaddingValues($unit);

        return self::formatPadding($values['top'], $values['right'], $values['bottom'], $values['left'], $unit);
    }

    private function getMobilePadding(): string
    {
        $values = $this->getMobilePaddingValues();

        return self::formatPadding($values['top'], $values['right'], $values['bottom'], $values['left'], '%');
    }

    /**
     * @return array<string, string>
     */
    public function getMobileGutterStyles(): array
    {
        if (!$this->hasColumnGutter()) {
            return [];
        }

        if ($this->renderContext->isInGroup) {
            return ['padding' => $this->getDesktopPadding()];
        }

        return ['padding' => $this->getMobilePadding()];
    }

    /**
     * @return array<string, string>
     */
    public function getOutlookGutterStyles(): array
    {
        if (!$this->hasColumnGutter()) {
            return [];
        }

        $values = $this->getDesktopPaddingValues('px');

        return [
            'padding' => self::formatPadding($values['top'], $values['right'], $values['bottom'], $values['left'], 'px'),
        ];
    }

    public function hasColumnGutter(): bool
    {
        $gutter = $this->renderContext->gutter;

        return $gutter !== null && $gutter !== '';
    }

    /** Match MJML 5.4.0 `Number(parseFloat(value).toFixed(6))`. */
    private static function normalizeUnitValue(float $value): float
    {
        return (float) number_format($value, 6, '.', '');
    }

    private static function formatUnitValue(float $value): string
    {
        return self::jsNumberString(self::normalizeUnitValue($value));
    }

    /** Format a float like JavaScript's Number.prototype.toString(). */
    public static function jsNumberString(float $value): string
    {
        if ($value == 0.0) {
            return '0';
        }

        $encoded = json_encode($value);

        return $encoded === false ? (string) $value : $encoded;
    }

    private function getAttribute(string $name): ?string
    {
        return $this->attributes[$name] ?? null;
    }
}
