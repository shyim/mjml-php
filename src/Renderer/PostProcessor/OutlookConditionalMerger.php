<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer\PostProcessor;

/**
 * @internal
 */
final class OutlookConditionalMerger
{
    /**
     * Merge adjacent Outlook conditional comments that are separated only by whitespace.
     *
     * Transforms:
     *   <!--[if mso | IE]>...<![endif]-->  <!--[if mso | IE]>...<![endif]-->
     * Into:
     *   <!--[if mso | IE]>...<![endif]-->
     *
     * Content and whitespace inside each conditional block is preserved, matching
     * MJML's mergeOutlookConditionnals helper.
     */
    public static function merge(string $html): string
    {
        // Do not merge negation conditionals (<!--<![endif]-->) as that leaves an unclosed comment.
        return preg_replace(
            '/(?<!<!--)<!\[endif]-->\s*?<!--\[if mso \| IE]>/',
            '',
            $html,
        ) ?? $html;
    }

    /**
     * Collapse whitespace inside conditional comments in rendered body content,
     * matching MJML's minifyOutlookConditionnals helper. Space before a tag's
     * closing ">" is preserved (e.g. width="600" >).
     */
    public static function minifyConditionalContent(string $html): string
    {
        return preg_replace_callback(
            '/(<!--\[if\s[^\]]+]>)([\s\S]*?)(<!\[endif]-->)/',
            static function (array $match): string {
                $content = preg_replace('/(^|>)(\s+)(<|$)/m', '$1$3', $match[2]) ?? $match[2];
                $content = preg_replace('/\s{2,}/', ' ', $content) ?? $content;

                return $match[1] . $content . $match[3];
            },
            $html,
        ) ?? $html;
    }
}
