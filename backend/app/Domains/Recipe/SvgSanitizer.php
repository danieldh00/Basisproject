<?php

namespace App\Domains\Recipe;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Cleans an SVG illustration that Claude sends along with a recipe step (ADR 0054). Only drawing elements and
 * presentation attributes survive: no scripts, no event handlers, no links, no external references, no style blocks.
 * Anything that does not parse, or has a different root, is refused (null). The PWA also shows it through an <img>
 * data URI, where scripts never run: this is the second wall.
 */
final class SvgSanitizer
{
    public const int MAX_LENGTH = 30000;

    private const array ELEMENTS = ['svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'text', 'tspan', 'defs', 'linearGradient', 'radialGradient', 'stop', 'title'];

    private const array ATTRIBUTES = [
        'viewBox', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'd', 'points', 'transform',
        'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-opacity', 'stroke-dasharray',
        'opacity', 'offset', 'stop-color', 'stop-opacity', 'id', 'gradientUnits', 'gradientTransform', 'font-size', 'font-weight', 'font-family',
        'text-anchor', 'preserveAspectRatio', 'role', 'aria-label', 'aria-hidden',
    ];

    public static function clean(string $svg): ?string
    {
        $svg = trim($svg);
        if ($svg === '' || strlen($svg) > self::MAX_LENGTH || stripos($svg, '<!DOCTYPE') !== false || stripos($svg, '<!ENTITY') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $loaded = $document->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->documentElement;
        if (! $loaded || ! $root instanceof DOMElement || $root->localName !== 'svg' || ! $root->hasAttribute('viewBox')) {
            return null;
        }

        $output = new DOMDocument('1.0', 'UTF-8');
        $clean = self::copy($root, $output);
        if ($clean === null) {
            return null;
        }
        $clean->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        $output->appendChild($clean);
        $xml = $output->saveXML($clean);

        return is_string($xml) ? $xml : null;
    }

    /** Copies an element and its allowed children; null when the element itself is not allowed. */
    private static function copy(DOMElement $source, DOMDocument $into): ?DOMElement
    {
        if (! in_array($source->localName, self::ELEMENTS, true)) {
            return null;
        }
        $target = $into->createElement((string) $source->localName);
        foreach (iterator_to_array($source->attributes ?? []) as $attribute) {
            if ($attribute instanceof DOMAttr && self::attributeAllowed($attribute)) {
                $target->setAttribute($attribute->name, $attribute->value);
            }
        }
        foreach ($source->childNodes as $child) {
            self::copyChild($child, $target, $into);
        }

        return $target;
    }

    private static function copyChild(DOMNode $child, DOMElement $target, DOMDocument $into): void
    {
        if ($child instanceof DOMElement) {
            $copy = self::copy($child, $into);
            if ($copy !== null) {
                $target->appendChild($copy);
            }
        } elseif ($child->nodeType === XML_TEXT_NODE && in_array($target->localName, ['text', 'tspan', 'title'], true)) {
            $target->appendChild($into->createTextNode((string) $child->nodeValue));
        }
    }

    private static function attributeAllowed(DOMAttr $attribute): bool
    {
        if ($attribute->namespaceURI !== null || ! in_array($attribute->name, self::ATTRIBUTES, true)) {
            return false;
        }
        $value = strtolower($attribute->value);
        // Colours may point at a gradient in the same drawing (url(#id)) but never at anything else.
        if (str_contains($value, 'url(') && preg_match('/^url\(#[a-z0-9_-]+\)$/', $value) !== 1) {
            return false;
        }

        return ! str_contains($value, 'javascript:') && ! str_contains($value, 'data:') && ! str_contains($value, 'http');
    }
}
