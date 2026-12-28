<?php

declare(strict_types=1);

namespace MjmlPHP;

use MjmlPHP\Validation\ValidationLevel;

/**
 * Render options. Pass them as named arguments: their order may change.
 *
 * @api
 */
final readonly class MjmlOptions
{
    /**
     * @param array<string, string> $fonts Font name => URL map
     * @param list<string>|null $includePath Additional root directories allowed for mj-include
     * @param array<string, mixed>|null $minifyOptions htmlnano-compatible options, see the README
     * @param array<string, mixed>|null $juiceOptions juice-compatible options for inlining CSS, see the README
     * @param array<string, array{start: string, end: string}>|null $juicePreserveTags Code that styles must not be inlined into: name => regular expressions (without delimiters) of its start and end
     * @param list<string> $allowedUrlSchemes Schemes allowed in links and images besides http, https, mailto, tel, sms, ftp and cid, such as `whatsapp`
     * @param (callable(string, \MjmlPHP\Context\GlobalContext, MjmlOptions): string)|null $skeleton Custom HTML skeleton builder
     * @param array<mixed>|null $templateSyntax Template delimiters protected inside CSS, and in text when styles are inlined or HTML attributes applied
     */
    public function __construct(
        public ValidationLevel $validationLevel = ValidationLevel::Strict,
        public bool $minify = false,
        public bool $beautify = false,
        public bool $keepComments = true,
        public string $language = 'und',
        public string $dir = 'auto',
        public array $fonts = [
            'Open Sans' => 'https://fonts.googleapis.com/css?family=Open+Sans:300,400,500,700',
            'Droid Sans' => 'https://fonts.googleapis.com/css?family=Droid+Sans:300,400,500,700',
            'Lato' => 'https://fonts.googleapis.com/css?family=Lato:300,400,500,700',
            'Roboto' => 'https://fonts.googleapis.com/css?family=Roboto:300,400,500,700',
            'Ubuntu' => 'https://fonts.googleapis.com/css?family=Ubuntu:300,400,500,700',
        ],
        public ?string $filePath = null,
        public bool $ignoreIncludes = true,
        public ?array $includePath = null,
        public bool $printerSupport = false,
        public ?array $minifyOptions = null,
        public ?array $juiceOptions = null,
        public mixed $skeleton = null,
        public ?string $actualPath = null,
        public bool $sanitizeStyles = false,
        public ?array $templateSyntax = null,
        public bool $allowMixedSyntax = false,
        public ?array $juicePreserveTags = null,
        public array $allowedUrlSchemes = [],
    ) {}
}
