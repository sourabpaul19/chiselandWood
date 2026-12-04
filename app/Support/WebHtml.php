<?php

namespace App\Support;

/**
 * Cleans HTML for the public website. Only simple formatting survives: no scripts, styles, iframes,
 * event handlers or inline attributes. Links keep a safe href only (http, https, mailto, tel or a relative path).
 * Used for anything typed in the Website admin and for content imported from WordPress (which was compromised).
 */
class WebHtml
{
    private const TAGS = '<p><br><h2><h3><h4><ul><ol><li><strong><b><em><i><blockquote><a>';

    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }
        $html = str_replace(['\\n', "\r\n"], "\n", $html);
        // drop whole blocks whose content must never show
        $html = preg_replace('#<(script|style|iframe|object|embed|noscript|svg|form)\b[^>]*>.*?</\1>#is', '', $html);
        $html = strip_tags($html, self::TAGS);

        // rebuild every remaining tag without attributes; <a> keeps a vetted href
        $html = preg_replace_callback('#<(/?)([a-z0-9]+)([^>]*)>#i', function ($m) {
            [$all, $close, $tag, $attrs] = $m;
            $tag = strtolower($tag);
            if ($close) {
                return "</{$tag}>";
            }
            if ($tag === 'a') {
                $href = preg_match('#href\s*=\s*(["\'])(.*?)\1#i', $attrs, $h) ? html_entity_decode(trim($h[2])) : '';
                if (! preg_match('#^(https?://|mailto:|tel:|/(?!/)|\#)#i', $href)) {
                    return '<a>';
                }
                $ext = preg_match('#^https?://#i', $href) ? ' target="_blank" rel="noopener nofollow"' : '';

                return '<a href="' . e($href) . '"' . $ext . '>';
            }

            return "<{$tag}>";
        }, $html);

        // plain text typed with blank lines becomes paragraphs
        if (! preg_match('#<(p|h[234]|ul|ol|blockquote)>#', $html)) {
            $parts = preg_split("/\n\s*\n/", trim($html));
            $html = implode("\n", array_map(fn ($p) => '<p>' . nl2br(trim($p), false) . '</p>', array_filter($parts, fn ($p) => trim($p) !== '')));
        }
        $html = preg_replace('#<p>(\s|&nbsp;)*</p>#', '', $html);

        return trim($html) === '' ? null : trim($html);
    }

    /** Plain-text version (for excerpts and meta descriptions). */
    public static function text(?string $html, int $limit = 160): string
    {
        $t = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace(['\\n', '<'], [' ', ' <'], (string) $html)))));

        return \Illuminate\Support\Str::limit($t, $limit, '…', preserveWords: true);   // never cut a word in half
    }
}
