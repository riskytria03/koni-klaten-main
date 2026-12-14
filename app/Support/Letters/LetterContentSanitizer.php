<?php

namespace App\Support\Letters;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;

class LetterContentSanitizer
{
    private const ALLOWED_ELEMENTS = [
        'a', 'b', 'blockquote', 'br', 'div', 'em', 'h1', 'h2', 'h3', 'i',
        'li', 'ol', 'p', 'span', 'strong', 'table', 'tbody', 'td', 'th',
        'thead', 'tr', 'u', 'ul',
    ];

    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorSetting = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<!doctype html><html><body><div id="letter-root">'.$html.'</div></body></html>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorSetting);
        }

        if (! $loaded) {
            throw new RuntimeException('Konten surat tidak dapat dibaca.');
        }

        $root = $document->getElementById('letter-root');
        if (! $root) {
            throw new RuntimeException('Konten surat tidak memiliki struktur yang valid.');
        }

        $this->sanitizeChildren($root);

        $cleanHtml = '';
        foreach ($root->childNodes as $child) {
            $cleanHtml .= $document->saveHTML($child);
        }

        return trim($cleanHtml);
    }

    private function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tagName = strtolower($child->tagName);
            if (! in_array($tagName, self::ALLOWED_ELEMENTS, true)) {
                $parent->removeChild($child);

                continue;
            }

            foreach (iterator_to_array($child->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $value = trim($attribute->value);

                if ($name === 'href' && $tagName === 'a') {
                    $scheme = parse_url($value, PHP_URL_SCHEME);
                    if ($scheme === null || in_array(strtolower($scheme), ['http', 'https', 'mailto'], true)) {
                        continue;
                    }
                } elseif ($name === 'style') {
                    if (preg_match('/^text-align\\s*:\\s*(left|center|right|justify)\\s*;?$/i', $value)) {
                        $child->setAttribute('style', 'text-align: '.strtolower(trim(explode(':', $value, 2)[1], ' ;')).';');

                        continue;
                    }
                } elseif ($name === 'title' && $tagName === 'a') {
                    continue;
                }

                $child->removeAttributeNode($attribute);
            }

            $this->sanitizeChildren($child);
        }
    }
}
