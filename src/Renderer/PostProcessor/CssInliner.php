<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

final class CssInliner
{
    /**
     * Matches a downlevel-*hidden* Outlook conditional comment (`<!--[if …]>…<![endif]-->`).
     *
     * The negative lookahead excludes the downlevel-*revealed* form
     * (`<!--[if …]><!-->…<!--<![endif]-->`), whose body is live DOM for every
     * non-Word parser and must therefore still be inlined into.
     */
    private const CONDITIONAL_COMMENT = '/<!--\[if\s[^\]]*\]>(?!<!-->)[\s\S]*?<!\[endif\]-->/';

    private const STYLE_TAG = '/<style[^>]*>.*?<\/style>/si';

    /**
     * Inline CSS styles into HTML elements.
     *
     * Only inlines the explicitly passed CSS rules (like the JS "juice" library
     * with applyStyleTags: false). Does NOT inline styles from <style> tags
     * unless `applyStyleTags` is enabled.
     *
     * @param list<string> $inlineStyles Extra CSS rules to inline
     * @param array<string, mixed> $options Supported keys: `applyStyleTags` (bool), `removeStyleTags` (bool)
     */
    public static function inline(string $html, array $inlineStyles, array $options = []): string
    {
        $applyStyleTags = (bool) ($options['applyStyleTags'] ?? false);
        $removeStyleTags = (bool) ($options['removeStyleTags'] ?? false);

        if ($inlineStyles === [] && !$applyStyleTags && !$removeStyleTags) {
            return $html;
        }

        $extraCss = implode('', $inlineStyles);

        /** @var array<string, string> $placeholders */
        $placeholders = [];

        // Protect downlevel-hidden conditional comments *before* the <style> pass.
        // Their bodies are inert comment text to every non-Word parser, so juice
        // never inlines into them either — but stashing the <style> they contain
        // would replace it with a placeholder whose own "-->" closes the enclosing
        // conditional early, and the DOM round trip below then drops the orphaned
        // "<![endif]-->". Word is the only engine that scans for that token, so the
        // result renders everywhere except Outlook for Windows.
        $protected = self::stash($html, self::CONDITIONAL_COMMENT, 'COND', $placeholders);

        // Always stash style tags and drive inlining from a single ordered CSS
        // string, matching juice's style-tags-then-extraCss order.
        $protected = self::stash($protected, self::STYLE_TAG, 'STYLE', $placeholders);

        $styleCss = '';
        foreach ($placeholders as $token => $original) {
            if (str_starts_with($token, '<!--MJMLPHP_STYLE_') && preg_match('/<style\b[^>]*>([\s\S]*?)<\/style\s*>/i', $original, $match) === 1) {
                $styleCss .= $match[1] . "\n";
            }
        }

        $rulesCss = ($applyStyleTags ? $styleCss : '') . $extraCss;

        $declarationCache = [];
        $originalStyleOrder = InlineStyleProcessor::collectPropertyOrder($protected, $declarationCache);

        $inliner = new CssToInlineStyles();
        $result = $inliner->convert($protected, $rulesCss);
        $result = InlineStyleProcessor::apply($result, $rulesCss, $options, $originalStyleOrder, $declarationCache);

        // Restore. No stashed payload contains another payload's token, so the
        // order the placeholders are replaced in does not matter.
        foreach ($placeholders as $token => $original) {
            $result = str_replace($token, $original, $result);
        }

        if ($removeStyleTags) {
            // Conditional comments may contain their own <style> (e.g. the
            // Outlook group-fix reset); leave those untouched like juice does.
            $conditionalPlaceholders = [];
            $protectedResult = self::stash(
                $result,
                self::CONDITIONAL_COMMENT,
                'CONDREMOVE',
                $conditionalPlaceholders,
            );
            $protectedResult = preg_replace_callback(
                self::STYLE_TAG,
                static function (array $match): string {
                    $tag = $match[0];
                    if (preg_match('/^(<style\b[^>]*>)([\s\S]*?)(<\/style\s*>)$/i', $tag, $parts) !== 1) {
                        return '';
                    }

                    $preserved = StyleTagPreserver::preserve($parts[2]);

                    return trim($preserved) === '' ? '' : $parts[1] . $preserved . $parts[3];
                },
                $protectedResult,
            ) ?? $protectedResult;

            foreach ($conditionalPlaceholders as $token => $original) {
                $protectedResult = str_replace($token, $original, $protectedResult);
            }

            $result = $protectedResult;
        }

        return $result;
    }

    /**
     * @param array<string, string> $placeholders
     */
    private static function stash(string $html, string $pattern, string $kind, array &$placeholders): string
    {
        return preg_replace_callback(
            $pattern,
            static function (array $match) use ($kind, &$placeholders): string {
                $token = '<!--MJMLPHP_' . $kind . '_' . \count($placeholders) . '-->';
                $placeholders[$token] = $match[0];

                return $token;
            },
            $html,
        ) ?? $html;
    }
}
