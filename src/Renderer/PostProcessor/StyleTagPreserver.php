<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use MjmlPHP\Helper\CssRuleParser;

/**
 * @internal
 */
final class StyleTagPreserver
{
    public static function preserve(string $css): string
    {
        $preserved = [];

        foreach (CssRuleParser::parse($css) as $rule) {
            $prelude = $rule['prelude'];
            if ($prelude === '') {
                continue;
            }

            if (str_starts_with($prelude, '@')) {
                if (preg_match('/^@(?:media|font-face|(?:-[a-z]+-)?keyframes)\b/i', $prelude) === 1) {
                    $preserved[] = $rule['raw'];
                }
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
