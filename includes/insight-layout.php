<?php
/** Build an editorial layout at render time; stored article content stays untouched. */
function renderInsightEditorial(string $html, string $featuredUrl = '', string $title = ''): string
{
    if (!class_exists('DOMDocument')) return $html;
    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    try {
        $loaded = $document->loadHTML('<?xml encoding="UTF-8"><!DOCTYPE html><html><body><div id="insight-layout-root">' . $html . '</div></body></html>', LIBXML_NONET);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
    $root = $document->getElementById('insight-layout-root');
    if (!$loaded || !$root) return $html;
    $groups = [];
    $group = ['text' => '', 'media' => []];
    $flush = static function () use (&$groups, &$group): void {
        if (trim($group['text']) !== '' || $group['media']) $groups[] = $group;
        $group = ['text' => '', 'media' => []];
    };
    foreach ($root->childNodes as $node) {
        if ($node instanceof DOMComment) continue;
        if ($node instanceof DOMText && trim($node->textContent) === '') continue;
        if ($node instanceof DOMElement && in_array(strtolower($node->tagName), ['h1', 'h2', 'h3'], true)) $flush();
        $images = $node instanceof DOMElement ? $node->getElementsByTagName('img') : null;
        $isImage = $node instanceof DOMElement && strtolower($node->tagName) === 'img';
        $imageCount = $isImage ? 1 : ($images ? $images->length : 0);
        $isMedia = $imageCount === 1 && ($isImage || strtolower($node->tagName) === 'figure' || trim($node->textContent) === '');
        if ($imageCount) {
            foreach ($isImage ? [$node] : $images as $image) {
                if (!$image->hasAttribute('loading')) $image->setAttribute('loading', 'lazy');
                $image->setAttribute('decoding', 'async');
                if (!$image->hasAttribute('alt')) $image->setAttribute('alt', $title);
            }
        }
        $serialized = $document->saveHTML($node);
        if ($isMedia) {
            $group['media'][] = $serialized;
        } else {
            // Discard only empty editor spacer paragraphs, not embeds, lists, or tables.
            if ($node instanceof DOMElement && strtolower($node->tagName) === 'p' && trim(str_replace("\xc2\xa0", '', $node->textContent)) === '' && !$node->getElementsByTagName('img')->length && !$node->getElementsByTagName('iframe')->length) continue;
            $group['text'] .= $serialized;
        }
    }
    $flush();
    if ($featuredUrl !== '' && $groups && !$groups[0]['media']) {
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $groups[0]['media'][] = '<img src="' . $escape($featuredUrl) . '" alt="' . $escape($title) . '" loading="eager" fetchpriority="high" decoding="async">';
    }
    $output = '';
    $splitIndex = 0;
    foreach ($groups as $section) {
        $hasText = trim($section['text']) !== '';
        $media = $section['media'];
        // Alternate two side-by-side stories, then give the next image the full canvas.
        $split = $hasText && $media && $splitIndex % 3 !== 2;
        if ($split) {
            $reverse = $splitIndex % 2 === 1 ? ' ind-editorial-row--reverse' : '';
            $output .= '<section class="ind-editorial-row' . $reverse . '"><div class="ind-editorial-text">' . $section['text'] . '</div><div class="ind-editorial-media">' . array_shift($media) . '</div></section>';
            $splitIndex++;
        } else {
            if ($hasText) $output .= '<section class="ind-editorial-prose">' . $section['text'] . '</section>';
            if ($media) $splitIndex++;
        }
        foreach ($media as $image) $output .= '<div class="ind-editorial-wide">' . $image . '</div>';
    }
    return $output;
}