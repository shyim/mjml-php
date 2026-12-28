<?php

declare(strict_types=1);

namespace MjmlPHP\Component\Body;

use MjmlPHP\Component\BodyComponent;
use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Context\RenderContext;
use MjmlPHP\Layout\GroupLayout;
use MjmlPHP\Parser\Node;

/**
 * @internal
 */
final class MjGroup extends BodyComponent
{
    private readonly GroupLayout $layout;

    public function __construct(Node $node, GlobalContext $globalContext, RenderContext $renderContext, ComponentRegistry $registry)
    {
        parent::__construct($node, $globalContext, $renderContext, $registry);

        $this->layout = new GroupLayout(
            $this->attributes,
            $this->renderContext,
            $this->getShorthandAttrValue('padding', 'left') + $this->getShorthandAttrValue('padding', 'right'),
        );
    }

    public static function getComponentName(): string
    {
        return 'mj-group';
    }

    public static function allowedAttributes(): array
    {
        return [
            'background-color' => 'color',
            'direction' => 'enum(ltr,rtl)',
            'vertical-align' => 'enum(top,bottom,middle)',
            'width' => 'unit(px,%)',
        ];
    }

    public static function defaultAttributes(): array
    {
        return [
            'direction' => 'ltr',
        ];
    }

    public function getChildContext(): RenderContext
    {
        // Group propagates the number of its own children as nonRawSiblings
        $childCount = \count($this->node->children);

        return new RenderContext(
            containerWidth: $this->layout->getChildContainerWidth(),
            nonRawSiblings: $childCount,
            sectionGap: $this->renderContext->sectionGap,
            columnGap: $this->renderContext->columnGap,
            gutter: $this->renderContext->gutter,
            direction: $this->getAttribute('direction'),
            isInGroup: true,
            parentMjClass: $this->renderContext->parentMjClass,
        );
    }

    protected function getStyles(): array
    {
        return [
            'div' => [
                'font-size' => '0',
                'line-height' => '0',
                'text-align' => 'left',
                'display' => 'inline-block',
                'width' => '100%',
                'direction' => $this->getAttribute('direction'),
                'vertical-align' => $this->getAttribute('vertical-align'),
                'background-color' => $this->getAttribute('background-color'),
            ],
            'tdOutlook' => [
                'vertical-align' => $this->getAttribute('vertical-align'),
                'width' => $this->getWidthAsPixel(),
            ],
        ];
    }

    public function getWidthAsPixel(): string
    {
        return $this->layout->getWidthAsPixel();
    }

    private function getColumnClass(): string
    {
        $width = $this->layout->getWidthClass();
        $unit = $width['unit'] === '%' ? '%' : 'px';
        $this->globalContext->addMediaQuery(
            $width['className'],
            "{ width:{$width['width']}{$unit} !important; max-width: {$width['width']}{$unit}; }",
        );

        return $width['className'];
    }

    public function render(): string
    {
        $classesName = $this->getColumnClass() . ' mj-outlook-group-fix';

        $cssClass = $this->getAttribute('css-class');
        if ($cssClass !== null) {
            $classesName .= ' ' . $cssClass;
        }

        $bgColor = $this->getAttribute('background-color');
        $bgcolorAttr = ($bgColor !== null && $bgColor !== 'none') ? $bgColor : null;

        $output = '<div' . $this->htmlAttributes(['class' => $classesName, 'style' => 'div']) . '>';
        $output .= '<!--[if mso | IE]>'
            . '<table' . $this->htmlAttributes([
                'bgcolor' => $bgcolorAttr,
                'border' => '0',
                'cellpadding' => '0',
                'cellspacing' => '0',
                'role' => 'presentation',
            ]) . ' >'
            . '<tr>'
            . '<![endif]-->';

        $output .= $this->renderChildren(
            attributes: ['mobileWidth' => 'mobileWidth'],
            renderer: function (BodyComponent $component): string {
                if ($component::isRawElement()) {
                    return $component->render();
                }

                $widthValue = null;
                if ($component instanceof MjColumn) {
                    $widthValue = $component->getWidthAsPixel();
                } else {
                    $widthValue = $component->getAttribute('width');
                }

                $tdStyle = [
                    'align' => $component->getAttribute('align'),
                    'vertical-align' => $component->getAttribute('vertical-align'),
                    'width' => $this->layout->getElementWidth($widthValue),
                ];

                return '<!--[if mso | IE]><td' . $component->htmlAttributes(['style' => $tdStyle]) . ' ><![endif]-->'
                    . $component->render()
                    . '<!--[if mso | IE]></td><![endif]-->';
            },
        );

        $output .= '<!--[if mso | IE]></tr></table><![endif]-->';
        $output .= '</div>';

        return $output;
    }
}
