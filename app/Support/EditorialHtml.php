<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class EditorialHtml
{
    /** Text sizes offered by the editor, in pixels. Mirrored in public/themes/admin/rich-editor-font-size.js. */
    public const FONT_SIZES = [14, 16, 18, 20, 24, 28, 32];

    public function clean(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowStaticElements()
            ->allowLinkSchemes(['https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowElement('span', ['data-color', 'data-font-size'])
            ->allowElement('img', ['src', 'alt', 'width', 'height'])
            ->allowMediaSchemes(['https'])
            ->allowRelativeMedias()
            ->withMaxInputLength(100000);

        return $this->styleSpans((new HtmlSanitizer($config))->sanitize($html));
    }

    /**
     * The sanitizer drops every class and style. The editor's text colour and font size are stored in data attributes,
     * so the style is rebuilt here from validated values only.
     */
    private function styleSpans(string $html): string
    {
        return preg_replace_callback('~<span\b([^>]*)>~i', function (array $match): string {
            if (preg_match('~\bdata-color="(\#(?:[0-9a-f]{3}|[0-9a-f]{6}))"~i', html_entity_decode($match[1], ENT_HTML5), $color)) {
                return '<span class="color" data-color="'.$color[1].'" style="color: '.$color[1].'">';
            }
            if (preg_match('~\bdata-font-size="(\d{1,2})"~', $match[1], $size) && in_array((int) $size[1], self::FONT_SIZES, true)) {
                return '<span data-font-size="'.$size[1].'" style="font-size: '.((int) $size[1] / 16).'rem">';
            }

            return '<span>';
        }, $html);
    }

    public function fromPlainTextOrHtml(?string $content): ?string
    {
        if (blank($content)) {
            return null;
        }

        if (! preg_match('~^\s*<(?:p|h[1-6]|ul|ol|blockquote|div|figure|table|img)\b~i', $content)) {
            return '<p>'.nl2br(e($content), false).'</p>';
        }

        return $this->clean($content);
    }

    public function text(?string $html): ?string
    {
        if (blank($html)) {
            return null;
        }

        $html = preg_replace('~</(?:p|li|div|h[1-6]|tr)>|<br\s*/?>~i', "\n", $html);
        $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return filled($text) ? $text : null;
    }
}
