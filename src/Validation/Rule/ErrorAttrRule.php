<?php

declare(strict_types=1);

namespace MjmlPHP\Validation\Rule;

use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Parser\Node;
use MjmlPHP\Validation\ValidationError;

/**
 * Reports parser-level errors attached to nodes, such as unreadable mj-include files.
 *
 * Denied includes (path traversal, absolute paths, ...) remain non-error comments
 * and carry no node errors, matching MJML 5.4.1.
 *
 * @internal
 */
final class ErrorAttrRule implements ValidationRuleInterface
{
    public function validate(Node $node, ComponentRegistry $registry): ?array
    {
        if ($node->errors === []) {
            return null;
        }

        $errors = [];

        foreach ($node->errors as $error) {
            if ($error['type'] === 'include') {
                $file = $error['params']['file'] ?? '';
                $partialPath = $error['params']['partialPath'] ?? '';

                $errors[] = new ValidationError(
                    message: "mj-include fails to read file : {$file} at {$partialPath}",
                    tagName: $node->tagName,
                    line: $node->line,
                );
            }
        }

        return $errors !== [] ? $errors : null;
    }
}
