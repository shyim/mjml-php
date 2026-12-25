<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

/**
 * Resolves internal user-content markers and, for minification, restores
 * MJML-template-equivalent whitespace between generated tags.
 *
 * @internal
 */
final class HtmlSpacingNormalizer
{
    public static function prepare(string $html, bool $insertSpaces): string
    {
        /** @var array<string, string> $replacements */
        $replacements = [];
        $counter = 0;

        $html = preg_replace_callback(
            '/<!--mjmlphp:(no-space|block):start-->([\s\S]*?)<!--mjmlphp:\1:end-->/',
            static function (array $match) use (&$replacements, &$counter): string {
                $index = $counter++;
                if ($match[1] === 'no-space') {
                    $token = 'MJMLPHPNS' . $index . 'END';
                } else {
                    $token = '<mjmlphp-block-' . $index . '/>';
                }
                $replacements[$token] = $match[2];

                return $token;
            },
            $html,
        ) ?? $html;

        if (!$insertSpaces) {
            return strtr($html, $replacements);
        }

        $html = preg_replace_callback(
            '/<!--[\s\S]*?-->/',
            static function (array $match) use (&$replacements, &$counter): string {
                $trimmed = ltrim($match[0]);
                $isConditional = str_starts_with($trimmed, '<!--[if') || $trimmed === '<!--<![endif]-->';
                $token = ($isConditional ? '<mjmlphp-ccomment-' : '<mjmlphp-rcomment-') . $counter++ . '/>';
                $replacements[$token] = $match[0];

                return $token;
            },
            $html,
        ) ?? $html;

        $html = preg_replace_callback(
            '/<(style|script|pre|textarea|title)\b[^>]*>[\s\S]*?<\/\1\s*>/i',
            static function (array $match) use (&$replacements, &$counter): string {
                $token = '<mjmlphp-raw-' . $counter++ . '/>';
                $replacements[$token] = $match[0];

                return $token;
            },
            $html,
        ) ?? $html;

        // Regular comments directly adjacent to raw/block content stay glued,
        // matching MJML's component template behavior.
        $joined = [];
        $html = preg_replace_callback(
            '/(<mjmlphp-rcomment-\d+\/>)(<mjmlphp-block-\d+\/>)|(<mjmlphp-block-\d+\/>)(<mjmlphp-rcomment-\d+\/>)/',
            static function (array $match) use (&$replacements, &$joined): string {
                $first = $match[1] !== '' ? $match[1] : $match[3];
                $second = $match[1] !== '' ? $match[2] : $match[4];
                $token = '<mjmlphp-joined-' . \count($joined) . '/>';
                $joined[$token] = ($replacements[$first] ?? $first) . ($replacements[$second] ?? $second);
                unset($replacements[$first], $replacements[$second]);

                return $token;
            },
            $html,
        ) ?? $html;
        foreach ($joined as $token => $original) {
            $replacements[$token] = $original;
        }

        $html = str_replace('><', '> <', $html);

        return strtr($html, $replacements);
    }
}
