<?php

namespace App\Support;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

final class RichTextSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'mark',
        'ul', 'ol', 'li', 'blockquote', 'h2', 'h3', 'h4', 'a', 'span', 'code',
    ];

    public static function clean(?string $html, int $maxLength = 20000): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $html = mb_substr($html, 0, $maxLength);
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        $loaded = $document->loadHTML('<?xml encoding="utf-8"?><div id="rt-root">'.$html.'</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $document->getElementsByTagName('div')->item(0) : null;
        if (! $root instanceof DOMElement) {
            return '';
        }
        self::cleanNode($root);

        $result = '';
        /** @var DOMNode $child */
        foreach ($root->childNodes as $child) {
            $result .= $document->saveHTML($child);
        }

        return mb_substr($result, 0, $maxLength);
    }

    private static function cleanNode(DOMNode $node, int $depth = 0): void
    {
        if ($depth > 20) {
            if ($node->parentNode !== null) {
                $node->parentNode->removeChild($node);
            }

            return;
        }

        /** @var array<int, DOMNode> $children */
        $children = [];
        /** @var DOMNode $child */
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMComment || $child instanceof DOMText) {
                if ($child instanceof DOMText && $child->parentNode !== null) {
                    $child->nodeValue = mb_substr((string) $child->nodeValue, 0, 5000);
                }

                continue;
            }

            if (! $child instanceof DOMElement) {
                $child->parentNode?->removeChild($child);

                continue;
            }

            if (! in_array(strtolower($child->tagName), self::ALLOWED_TAGS, true)) {
                self::unwrap($child);

                continue;
            }

            $href = strtolower($child->tagName) === 'a'
                ? SafeUrl::sanitize($child->getAttribute('href'))
                : null;

            /** @var array<int, \DOMAttr> $attributes */
            $attributes = [];
            /** @var \DOMAttr $attribute */
            foreach ($child->attributes as $attribute) {
                $attributes[] = $attribute;
            }

            foreach ($attributes as $attribute) {
                $child->removeAttributeNode($attribute);
            }

            if (strtolower($child->tagName) === 'a' && $href !== null) {
                $child->setAttribute('href', $href);
                if (str_starts_with($href, 'http')) {
                    $child->setAttribute('target', '_blank');
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            }

            self::cleanNode($child, $depth + 1);
        }
    }

    private static function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }
}
