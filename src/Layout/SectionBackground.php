<?php

declare(strict_types=1);

namespace MjmlPHP\Layout;

use MjmlPHP\Helper\BackgroundParser;

/**
 * @internal
 */
final class SectionBackground
{
    /** @param array{url: string|null, position: string, size: string|null, repeat: string|null}|null $image */
    public static function getCss(?string $color, ?array $image): string
    {
        $parts = array_filter([
            $color,
            ...($image !== null ? [
                "url('" . $image['url'] . "')",
                $image['position'],
                '/ ' . $image['size'],
                $image['repeat'],
            ] : []),
        ], static fn($v) => $v !== null && $v !== '');

        return implode(' ', $parts);
    }

    /** @return array{posX: string, posY: string} */
    public static function getPosition(string $position, ?string $x, ?string $y): array
    {
        $parsed = BackgroundParser::parsePosition($position);

        return ['posX' => $x ?: $parsed['x'], 'posY' => $y ?: $parsed['y']];
    }

    /** @param array{posX: string, posY: string} $position
     * @return array<string, string|null>
     */
    public static function getFillAttributes(array $position, ?string $size, ?string $repeat, ?string $url, ?string $color): array
    {
        $bgPosX = BackgroundParser::positionToPercentage($position['posX'], true);
        $bgPosY = BackgroundParser::positionToPercentage($position['posY'], false);
        $vml = BackgroundParser::calculateVmlPositions($bgPosX, $bgPosY, $repeat === 'repeat');
        $vOriginX = $vml['originX'];
        $vPosX = $vml['posX'];
        $vOriginY = $vml['originY'];
        $vPosY = $vml['posY'];

        $vSizeAttributes = [];
        $backgroundSize = $size ?? 'auto';

        if ($backgroundSize === 'cover' || $backgroundSize === 'contain') {
            $vSizeAttributes = [
                'size' => '1,1',
                'aspect' => $backgroundSize === 'cover' ? 'atleast' : 'atmost',
            ];
        } elseif ($backgroundSize !== 'auto') {
            $bgSplit = preg_split('/\s+/', $backgroundSize);
            if ($bgSplit !== false && \count($bgSplit) === 1) {
                $vSizeAttributes = ['size' => $backgroundSize, 'aspect' => 'atmost'];
            } elseif ($bgSplit !== false) {
                $vSizeAttributes = ['size' => implode(',', $bgSplit)];
            }
        }

        $vmlType = $repeat === 'no-repeat' ? 'frame' : 'tile';

        if ($backgroundSize === 'auto') {
            $vmlType = 'tile';
            $vOriginX = '0.5';
            $vPosX = '0.5';
            $vOriginY = '0';
            $vPosY = '0';
        }

        return array_merge([
            'origin' => "{$vOriginX}, {$vOriginY}",
            'position' => "{$vPosX}, {$vPosY}",
            'src' => $url,
            'color' => $color,
            'type' => $vmlType,
        ], $vSizeAttributes);
    }
}
