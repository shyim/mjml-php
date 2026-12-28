<?php

declare(strict_types=1);

namespace MjmlPHP;

use MjmlPHP\Parser\Node;
use MjmlPHP\Validation\ValidationError;

/**
 * @api
 */
final readonly class MjmlResult
{
    /**
     * @param list<ValidationError> $errors Validation errors collected in Soft mode (empty in Strict/Skip)
     * @param list<string> $warnings Problems that did not stop the rendering, such as replaced links and unknown options
     */
    public function __construct(
        public string $html,
        public Node $ast,
        public array $errors = [],
        public array $warnings = [],
    ) {}
}
