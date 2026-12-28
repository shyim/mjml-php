<?php

declare(strict_types=1);

namespace MjmlPHP\Component\Body;

use MjmlPHP\Component\BodyComponent;
use MjmlPHP\Renderer\ContentMarkers;

/**
 * @internal
 */
final class MjText extends BodyComponent
{
    public static function getComponentName(): string
    {
        return 'mj-text';
    }

    public static function isEndingTag(): bool
    {
        return true;
    }

    public static function allowedAttributes(): array
    {
        return [
            'align' => 'enum(left,right,center,justify)',
            'background-color' => 'color',
            'color' => 'color',
            'container-background-color' => 'color',
            'font-family' => 'string',
            'font-size' => 'unit(px)',
            'font-style' => 'string',
            'font-weight' => 'string',
            'height' => 'unit(px,%)',
            'letter-spacing' => 'unitWithNegative(px,em)',
            'line-height' => 'unit(px,%,)',
            'padding-bottom' => 'unit(px,%)',
            'padding-left' => 'unit(px,%)',
            'padding-right' => 'unit(px,%)',
            'padding-top' => 'unit(px,%)',
            'padding' => 'unit(px,%){1,4}',
            'text-decoration' => 'string',
            'text-transform' => 'string',
            'vertical-align' => 'enum(top,bottom,middle)',
        ];
    }

    public static function defaultAttributes(): array
    {
        return [
            'align' => 'left',
            'color' => '#000000',
            'font-family' => 'Ubuntu, Helvetica, Arial, sans-serif',
            'font-size' => '13px',
            'line-height' => '1',
            'padding' => '10px 25px',
        ];
    }

    protected function getStyles(): array
    {
        return [
            'text' => [
                'font-family' => $this->getAttribute('font-family'),
                'font-size' => $this->getAttribute('font-size'),
                'font-style' => $this->getAttribute('font-style'),
                'font-weight' => $this->getAttribute('font-weight'),
                'letter-spacing' => $this->getAttribute('letter-spacing'),
                'line-height' => $this->getAttribute('line-height'),
                'text-align' => $this->getAttribute('align'),
                'text-decoration' => $this->getAttribute('text-decoration'),
                'text-transform' => $this->getAttribute('text-transform'),
                'color' => $this->getAttribute('color'),
                'height' => $this->getAttribute('height'),
            ],
        ];
    }

    private function renderContent(): string
    {
        return '<div' . $this->htmlAttributes(['style' => 'text']) . '>' . ContentMarkers::noSpace($this->getContent()) . '</div>';
    }

    public function render(): string
    {
        $height = $this->getAttribute('height');

        if ($height !== null && $height !== '') {
            return '<!--[if mso | IE]><table role="presentation" border="0" cellpadding="0" cellspacing="0"><tr><td height="' . $height . '" style="vertical-align:top;height:' . $height . ';"><![endif]-->'
                . $this->renderContent()
                . '<!--[if mso | IE]></td></tr></table><![endif]-->';
        }

        return $this->renderContent();
    }
}
