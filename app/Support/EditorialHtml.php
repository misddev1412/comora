<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class EditorialHtml
{
    public function clean(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowStaticElements()
            ->allowLinkSchemes(['https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowElement('img', ['src', 'alt', 'width', 'height'])
            ->allowMediaSchemes(['https'])
            ->allowRelativeMedias()
            ->withMaxInputLength(100000);

        return (new HtmlSanitizer($config))->sanitize($html);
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
