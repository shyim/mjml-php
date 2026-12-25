<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

/**
 * Internal markers used to protect user-supplied HTML content while the
 * renderer prepares MJML-generated markup for exact htmlnano minification.
 *
 * @internal
 */
final class ContentMarkers
{
    public const NO_SPACE_START = '<!--mjmlphp:no-space:start-->';
    public const NO_SPACE_END = '<!--mjmlphp:no-space:end-->';
    public const BLOCK_START = '<!--mjmlphp:block:start-->';
    public const BLOCK_END = '<!--mjmlphp:block:end-->';

    public static function noSpace(string $content): string
    {
        return self::NO_SPACE_START . $content . self::NO_SPACE_END;
    }

    public static function block(string $content): string
    {
        return self::BLOCK_START . $content . self::BLOCK_END;
    }
}
