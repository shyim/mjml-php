<?php

declare(strict_types=1);

namespace MjmlPHP\Helper;

/**
 * @internal
 */
final class WidthParser
{
    /**
     * Parse a CSS width value like "300px" or "50%" into its numeric value and unit.
     *
     * Works like MJML's widthParser: everything except percentages is truncated to an integer,
     * and a value without a number, such as "auto", is returned as the unit.
     *
     * @param bool $parseFloatToInt Whether percentages are truncated as well
     * @return array{value: float, unit: string}
     */
    public static function parse(string $width, bool $parseFloatToInt = true): array
    {
        $width = trim($width);
        $unit = preg_match('/[\d.,]*(\D*)$/', $width, $matches) === 1 ? $matches[1] : '';
        $value = (float) $width;

        if ($unit !== '%' || $parseFloatToInt) {
            $value = (float) (int) $value;
        }

        return [
            'value' => $value,
            'unit' => $unit === '' ? 'px' : $unit,
        ];
    }
}
