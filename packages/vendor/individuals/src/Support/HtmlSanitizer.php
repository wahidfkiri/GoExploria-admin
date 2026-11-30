<?php

namespace Vendor\Individuals\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Nettoyage du HTML produit par l'éditeur d'articles (liste blanche).
 *
 * Tout ce qui n'est pas autorisé est retiré ; le texte des balises inconnues
 * est conservé. Les attributs d'événement (on*), style, class, les schémas
 * javascript:/data: et les balises script/iframe/object disparaissent.
 */
class HtmlSanitizer
{
    /** balise => attributs autorisés */
    private const ALLOWED = [
        'p' => [], 'br' => [], 'hr' => [],
        'h2' => [], 'h3' => [], 'h4' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'ul' => [], 'ol' => [], 'li' => [],
        'blockquote' => [], 'code' => [], 'pre' => [],
        'a' => ['href', 'title'],
        'img' => ['src', 'alt', 'title'],
        'figure' => [], 'figcaption' => [],
    ];

    /** Balises supprimées avec leur contenu. */
    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'noscript', 'template', 'svg', 'math', 'link', 'meta', 'head', 'title'];

    public static function clean(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('__root');
        if (! $root) {
            return e(strip_tags($html));
        }

        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    private static function walk(DOMNode $node): void
    {
        // Copie : la liste des enfants change pendant le parcours.
        $children = iterator_to_array($node->childNodes);

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $node->removeChild($child);
                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $node->removeChild($child);
                continue;
            }

            if (! array_key_exists($tag, self::ALLOWED)) {
                // Balise inconnue (div, span, h1…) : on garde son contenu nettoyé.
                self::walk($child);
                $replacement = $tag === 'h1' ? 'h2' : null;
                if ($replacement) {
                    $nouveau = $child->ownerDocument->createElement($replacement);
                    while ($child->firstChild) {
                        $nouveau->appendChild($child->firstChild);
                    }
                    $node->replaceChild($nouveau, $child);
                    continue;
                }
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                if (in_array($tag, ['div', 'section', 'article'], true)) {
                    $node->insertBefore($child->ownerDocument->createElement('br'), $child);
                }
                $node->removeChild($child);
                continue;
            }

            self::filterAttributes($child, self::ALLOWED[$tag]);

            if ($tag === 'img' && ! $child->hasAttribute('src')) {
                $node->removeChild($child);
                continue;
            }

            self::walk($child);
        }
    }

    private static function filterAttributes(DOMElement $el, array $allowed): void
    {
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->nodeName);
            if (! in_array($name, $allowed, true)) {
                $el->removeAttribute($attr->nodeName);
                continue;
            }
            if (in_array($name, ['href', 'src'], true) && ! self::safeUrl($attr->nodeValue, $name === 'href')) {
                $el->removeAttribute($attr->nodeName);
            }
        }

        if (strtolower($el->tagName) === 'a' && $el->hasAttribute('href')) {
            $el->setAttribute('rel', 'nofollow noopener noreferrer ugc');
            $el->setAttribute('target', '_blank');
        }
    }

    private static function safeUrl(?string $url, bool $allowMailto): bool
    {
        $url = trim(html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        // Les caractères de contrôle et espaces servent à masquer « javascript: ».
        $compact = preg_replace('/[\x00-\x20]+/', '', $url);

        if ($compact === '') {
            return false;
        }
        if (preg_match('#^https?://#i', $compact)) {
            return true;
        }
        if ($allowMailto && preg_match('#^mailto:#i', $compact)) {
            return true;
        }

        // Chemin relatif du site (ex. /storage/…), jamais « //hôte ».
        return str_starts_with($compact, '/') && ! str_starts_with($compact, '//');
    }
}
