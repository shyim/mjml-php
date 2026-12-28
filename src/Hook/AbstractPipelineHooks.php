<?php

declare(strict_types=1);

namespace MjmlPHP\Hook;

use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Parser\Node;

/**
 * No-op base for pipeline hooks: extend it and override only the stages you need.
 *
 * Prefer this over implementing PipelineHooks directly, since stages added to
 * the interface later will get a no-op default here.
 *
 * @api
 */
abstract class AbstractPipelineHooks implements PipelineHooks
{
    public function beforeParse(string $mjml): string
    {
        return $mjml;
    }

    public function afterParse(Node $root): Node
    {
        return $root;
    }

    public function afterHeadProcessed(GlobalContext $globalContext): void {}

    public function afterBodyRendered(string $html): string
    {
        return $html;
    }

    public function afterPostProcess(string $html): string
    {
        return $html;
    }
}
