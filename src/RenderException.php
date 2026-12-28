<?php

declare(strict_types=1);

namespace MjmlPHP;

/**
 * Thrown when a render post-processing step (minification, beautification, or
 * style sanitization) cannot safely transform the generated HTML.
 *
 * @api
 */
final class RenderException extends MjmlException {}
