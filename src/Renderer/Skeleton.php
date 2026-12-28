<?php

declare(strict_types=1);

namespace MjmlPHP\Renderer;

use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Helper\Fonts;
use MjmlPHP\MjmlOptions;

/**
 * @internal
 */
final class Skeleton
{
    /**
     * Build the complete HTML document wrapping the rendered body content.
     */
    public function build(string $bodyContent, GlobalContext $context, MjmlOptions $options): string
    {
        $fontsTags = Fonts::buildFontsTags($bodyContent, $context->getInlineStyles(), $context->getFonts());
        $headStyles = new HeadStyleBuilder();
        $mediaQueriesTags = $headStyles->buildMediaQueriesTags($context, $options->printerSupport);
        $componentStyleTags = $headStyles->buildStyleFromComponents($context);
        $styleTags = $headStyles->buildStyleFromTags($context);
        $headRaw = implode("\n", array_filter($context->getHeadRaw()));
        $previewTag = $this->buildPreview($context->getPreview());

        $backgroundColor = $context->getBackgroundColor();
        $backgroundStyle = $backgroundColor !== ''
            ? "background-color:{$backgroundColor};"
            : '';

        $beforeDoctype = $context->getBeforeDoctype();
        $beforeDoctype = $beforeDoctype !== ''
            ? $beforeDoctype . "\n"
            : '';

        $bodyId = $context->getBodyId();
        $bodyIdAttr = $bodyId !== null ? " id=\"{$bodyId}\"" : '';
        $bodyCssClass = $context->getBodyCssClass();
        $bodyCssClassAttr = $bodyCssClass !== null ? " class=\"{$bodyCssClass}\"" : '';

        $language = $context->getLanguage();
        $dir = $context->getDir();
        $title = $context->getTitle();

        return <<<HTML
{$beforeDoctype}<!doctype html>
<html lang="{$language}" dir="{$dir}" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
  <head>
    <title>{$title}</title>
    <!--[if !mso]><!-->
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <!--<![endif]-->
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style type="text/css">
      #outlook a { padding:0; }
      body { margin:0;padding:0;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%; }
      table, td { border-collapse:collapse;mso-table-lspace:0pt;mso-table-rspace:0pt; }
      img { border:0;height:auto;line-height:100%; outline:none;text-decoration:none;-ms-interpolation-mode:bicubic; }
      p { display:block;margin:13px 0; }
    </style>
    <!--[if mso]>
    <noscript>
    <xml>
    <o:OfficeDocumentSettings>
      <o:AllowPNG/>
      <o:PixelsPerInch>96</o:PixelsPerInch>
    </o:OfficeDocumentSettings>
    </xml>
    </noscript>
    <![endif]-->
    <!--[if lte mso 11]>
    <style type="text/css">
      .mj-outlook-group-fix { width:100% !important; }
    </style>
    <![endif]-->
    {$fontsTags}
    {$mediaQueriesTags}
    {$componentStyleTags}
    {$styleTags}
    {$headRaw}
  </head>
  <body{$bodyIdAttr}{$bodyCssClassAttr} style="word-spacing:normal;{$backgroundStyle}">
    {$previewTag}
    {$bodyContent}
  </body>
</html>
HTML;
    }

    private function buildPreview(string $preview): string
    {
        if ($preview === '') {
            return '';
        }

        return '<div style="display:none;font-size:1px;color:#ffffff;line-height:1px;max-height:0px;max-width:0px;opacity:0;overflow:hidden;">'
            . $preview
            . '</div>';
    }
}
