<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use MjmlPHP\Helper\CssRuleParser;

/**
 * @internal
 */
final class StyleTagPreserver
{
    /**
     * The rules that must stay in a style tag because they cannot be inlined.
     *
     * @param array<string, mixed> $options juice options that switch off single kinds of rules
     */
    public static function preserve(string $css, array $options = []): string
    {
        $kinds = array_keys(array_filter([
            'media' => $options['preserveMediaQueries'] ?? true,
            'font-face' => $options['preserveFontFaces'] ?? true,
            '(?:-[a-z]+-)?keyframes' => $options['preserveKeyFrames'] ?? true,
        ]));
        $atRules = $kinds === [] ? null : '/^@(?:' . implode('|', $kinds) . ')\b/i';
        $preserved = [];

        foreach (CssRuleParser::parse($css) as $rule) {
            $prelude = $rule['prelude'];
            if ($prelude === '') {
                continue;
            }

            if (str_starts_with($prelude, '@')) {
                if ($atRules !== null && preg_match($atRules, $prelude) === 1) {
                    $preserved[] = $rule['raw'];
                }
                continue;
            }

            if (!($options['preservePseudos'] ?? true)) {
                continue;
            }

            $selectors = CssRuleParser::splitSelectors($prelude);
            $firstSelector = trim($selectors[0] ?? '');
            if (preg_match('/:(?:hover|active|focus|visited|link)\b/i', $firstSelector) === 1) {
                $preserved[] = $rule['raw'];
            }
        }

        return implode("\n", $preserved);
    }
}
