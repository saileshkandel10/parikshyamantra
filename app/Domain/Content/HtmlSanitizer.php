<?php
namespace App\Domain\Content;
/** Minimal HTML sanitizer for CMS bodies: allowed tags only, no scripts,
 *  event handlers, or javascript:/data: URLs. */
final class HtmlSanitizer {
    public static function clean(?string $html): ?string {
        if ($html === null || trim($html) === '') return $html;
        $allowed = '<p><br><h2><h3><h4><ul><ol><li><strong><b><em><i><u><a><blockquote><table><thead><tbody><tr><th><td><img><span><div><hr><code><pre>';
        $html = preg_replace('#<(script|style|iframe|object|embed|form|input|button|link|meta|title|noscript)\b[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<(script|style|iframe|object|embed|form|input|button|link|meta)\b[^>]*/?>#is', '', $html);
        $html = strip_tags($html, $allowed);
        // Remove event handlers and dangerous URL schemes in attributes.
        $html = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = preg_replace('/\s(href|src|xlink:href|formaction|action)\s*=\s*("|\')\s*(javascript|data|vbscript):[^"\']*\2/i', ' $1="#"', $html);
        $html = preg_replace('/\sstyle\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $html);
        return $html;
    }
    /** Menu/banner link validation: internal path or http(s) only. */
    public static function validUrl(?string $url): bool {
        if ($url === null || trim($url) === '') return true;
        $url = trim($url);
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) return true;
        if (str_starts_with($url, '#')) return true;
        return (bool) preg_match('#^https?://#i', $url);
    }
}
