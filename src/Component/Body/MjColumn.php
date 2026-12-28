<?php

declare(strict_types=1);

namespace MjmlPHP\Component\Body;

use MjmlPHP\Component\BodyComponent;
use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Context\RenderContext;
use MjmlPHP\Layout\ColumnLayout;
use MjmlPHP\Parser\Node;

/**
 * @internal
 */
final class MjColumn extends BodyComponent
{
    private readonly ColumnLayout $layout;

    public function __construct(
        Node $node,
        GlobalContext $globalContext,
        RenderContext $renderContext,
        ComponentRegistry $registry,
    ) {
        parent::__construct($node, $globalContext, $renderContext, $registry);

        $boxWidths = $this->getBoxWidths();
        $innerBorders = $this->getShorthandBorderValue('left', 'inner-border')
            + $this->getShorthandBorderValue('right', 'inner-border');
        $this->layout = new ColumnLayout(
            $this->attributes,
            $this->renderContext,
            $boxWidths['paddings'] + $boxWidths['borders'] + $innerBorders,
        );
    }

    public static function getComponentName(): string
    {
        return 'mj-column';
    }

    public static function allowedAttributes(): array
    {
        return [
            'background-color' => 'color',
            'border' => 'string',
            'border-bottom' => 'string',
            'border-left' => 'string',
            'border-radius' => 'string',
            'border-right' => 'string',
            'border-top' => 'string',
            'direction' => 'enum(ltr,rtl)',
            'inner-background-color' => 'color',
            'padding-bottom' => 'unit(px,%)',
            'padding-left' => 'unit(px,%)',
            'padding-right' => 'unit(px,%)',
            'padding-top' => 'unit(px,%)',
            'inner-border' => 'string',
            'inner-border-bottom' => 'string',
            'inner-border-left' => 'string',
            'inner-border-radius' => 'string',
            'inner-border-right' => 'string',
            'inner-border-top' => 'string',
            'padding' => 'unit(px,%){1,4}',
            'vertical-align' => 'enum(top,bottom,middle)',
            'width' => 'unit(px,%)',
        ];
    }

    public static function defaultAttributes(): array
    {
        return [
            'direction' => 'ltr',
            'vertical-align' => 'top',
        ];
    }

    public function getChildContext(): RenderContext
    {
        return $this->renderContext->withContainerWidth($this->layout->getChildContainerWidth());
    }

    protected function getStyles(): array
    {
        $hasBorderRadius = $this->hasBorderRadius();
        $hasInnerBorderRadius = $this->hasInnerBorderRadius();

        $tableStyle = [
            'background-color' => $this->getAttribute('background-color'),
            'border' => $this->getAttribute('border'),
            'border-bottom' => $this->getAttribute('border-bottom'),
            'border-left' => $this->getAttribute('border-left'),
            'border-radius' => $this->getAttribute('border-radius'),
            'border-right' => $this->getAttribute('border-right'),
            'border-top' => $this->getAttribute('border-top'),
            'vertical-align' => $this->getAttribute('vertical-align'),
        ];
        if ($hasBorderRadius) {
            $tableStyle['border-collapse'] = 'separate';
        }

        $tableInnerStyle = $this->hasGutter()
            ? [
                'background-color' => $this->getAttribute('inner-background-color'),
                'border' => $this->getAttribute('inner-border'),
                'border-bottom' => $this->getAttribute('inner-border-bottom'),
                'border-left' => $this->getAttribute('inner-border-left'),
                'border-radius' => $this->getAttribute('inner-border-radius'),
                'border-right' => $this->getAttribute('inner-border-right'),
                'border-top' => $this->getAttribute('inner-border-top'),
            ]
            : $tableStyle;

        if ($hasInnerBorderRadius) {
            $tableInnerStyle['border-collapse'] = 'separate';
        }

        return [
            'div' => array_merge([
                'font-size' => '0px',
                'text-align' => 'left',
                'direction' => $this->getAttribute('direction'),
                'display' => 'inline-block',
                'vertical-align' => $this->getAttribute('vertical-align'),
                'width' => $this->layout->getMobileWidth(),
            ], $this->layout->getMobileGutterStyles()),
            'table' => $tableInnerStyle,
            'tdOutlook' => array_merge([
                'vertical-align' => $this->getAttribute('vertical-align'),
                'width' => $this->getWidthAsPixel(),
            ], $this->layout->getOutlookGutterStyles()),
            'gutter' => array_merge($tableStyle, [
                'padding' => $this->getAttribute('padding'),
                'padding-top' => $this->getAttribute('padding-top'),
                'padding-right' => $this->getAttribute('padding-right'),
                'padding-bottom' => $this->getAttribute('padding-bottom'),
                'padding-left' => $this->getAttribute('padding-left'),
            ]),
        ];
    }

    public function getWidthAsPixel(): string
    {
        return $this->layout->getWidthAsPixel();
    }

    private function getColumnClass(): string
    {
        $width = $this->layout->getWidthClass();
        $this->addWidthMediaQuery($width['className'], $width['width'], $width['unit']);

        if ($this->layout->hasColumnGutter() && !$this->renderContext->isInGroup) {
            $this->globalContext->addMediaQuery(
                $this->layout->getDesktopGutterClassName(),
                '{ padding: ' . $this->layout->getDesktopPadding() . ' !important; }',
            );
        }

        return $width['className'];
    }

    private function addWidthMediaQuery(string $className, string $parsedWidth, string $unit): void
    {
        $this->globalContext->addMediaQuery(
            $className,
            "{ width:{$parsedWidth}{$unit} !important; max-width: {$parsedWidth}{$unit}; }",
        );
    }

    private function hasBorderRadius(): bool
    {
        $borderRadius = $this->getAttribute('border-radius');

        return $borderRadius !== null && $borderRadius !== '';
    }

    private function hasInnerBorderRadius(): bool
    {
        $innerBorderRadius = $this->getAttribute('inner-border-radius');

        return $innerBorderRadius !== null && $innerBorderRadius !== '';
    }

    private function hasGutter(): bool
    {
        foreach (['padding', 'padding-bottom', 'padding-left', 'padding-right', 'padding-top'] as $attr) {
            if ($this->getAttribute($attr) !== null) {
                return true;
            }
        }

        return false;
    }

    private function renderGutter(): string
    {
        $hasBorderRadius = $this->hasBorderRadius();

        $tableAttrs = [
            'border' => '0',
            'cellpadding' => '0',
            'cellspacing' => '0',
            'role' => 'presentation',
            'width' => '100%',
        ];

        if ($hasBorderRadius) {
            $tableAttrs['style'] = ['border-collapse' => 'separate'];
        }

        return '<table' . $this->htmlAttributes($tableAttrs) . '>'
            . '<tbody>'
            . '<tr>'
            . '<td' . $this->htmlAttributes(['style' => 'gutter']) . '>'
            . $this->renderColumn()
            . '</td>'
            . '</tr>'
            . '</tbody>'
            . '</table>';
    }

    private function renderColumn(): string
    {
        return '<table'
            . $this->htmlAttributes([
                'border' => '0',
                'cellpadding' => '0',
                'cellspacing' => '0',
                'role' => 'presentation',
                'style' => 'table',
                'width' => '100%',
            ])
            . '>'
            . '<tbody>'
            . $this->renderChildren(
                renderer: function (BodyComponent $component): string {
                    if ($component::isRawElement()) {
                        return $component->render();
                    }

                    $tdStyle = [
                        'background' => $component->getAttribute('container-background-color'),
                        'font-size' => '0px',
                        'padding' => $component->getAttribute('padding'),
                        'padding-top' => $component->getAttribute('padding-top'),
                        'padding-right' => $component->getAttribute('padding-right'),
                        'padding-bottom' => $component->getAttribute('padding-bottom'),
                        'padding-left' => $component->getAttribute('padding-left'),
                        'word-break' => 'break-word',
                    ];

                    $tdAttrs = [
                        'align' => $component->getAttribute('align'),
                        'class' => $component->getAttribute('css-class'),
                        'style' => $tdStyle,
                    ];

                    return '<tr>'
                        . '<td' . $component->htmlAttributes($tdAttrs) . '>'
                        . $component->render()
                        . '</td>'
                        . '</tr>';
                },
            )
            . '</tbody>'
            . '</table>';
    }

    public function render(): string
    {
        $classesName = $this->getColumnClass();

        if ($this->layout->hasColumnGutter()) {
            $classesName .= ' ' . $this->layout->getDesktopGutterClassName();
        }

        $classesName .= ' mj-outlook-group-fix';

        $cssClass = $this->getAttribute('css-class');
        if ($cssClass !== null) {
            $classesName .= ' ' . $cssClass;
        }

        return '<div'
            . $this->htmlAttributes([
                'class' => $classesName,
                'style' => 'div',
            ])
            . '>'
            . ($this->hasGutter() ? $this->renderGutter() : $this->renderColumn())
            . '</div>';
    }
}
