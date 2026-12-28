<?php

declare(strict_types=1);

namespace MjmlPHP\Validation\Rule;

use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Parser\Node;
use MjmlPHP\Validation\ValidationError;

/**
 * A check run against the parsed MJML tree. Register one with Mjml::addValidationRule().
 *
 * @api
 */
interface ValidationRuleInterface
{
    /**
     * Called for every node except the root mjml element.
     *
     * @return ValidationError|list<ValidationError>|null
     */
    public function validate(Node $node, ComponentRegistry $registry): ValidationError|array|null;
}
