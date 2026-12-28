<?php

declare(strict_types=1);

namespace MjmlPHP\Validation;

/**
 * @api
 */
enum ValidationLevel: string
{
    case Skip = 'skip';
    case Soft = 'soft';
    case Strict = 'strict';
}
