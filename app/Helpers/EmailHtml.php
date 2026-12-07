<?php

namespace App\Helpers;

/**
 * Freeform email bodies written in a q-editor (class messages to enrollees,
 * director messages to audition registrants). Only signed-in staff can send
 * them, but they land in other people's inboxes, so keep just the formatting
 * tags the editor produces and drop event handlers, inline javascript: links
 * and anything script-like.
 */
class EmailHtml
{
    public static function sanitize(string $html): string
    {
        $allowed = '<p><div><br><b><strong><i><em><u><s><strike><ul><ol><li>'
            . '<h1><h2><h3><h4><h5><h6><blockquote><pre><code><a><font><span><hr><sub><sup>';

        // strip_tags() alone would keep a <script>'s contents as visible text.
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $html);
        $html = strip_tags($html, $allowed);
        $html = preg_replace('/\s+on\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = preg_replace('/(href|src)\s*=\s*(["\']?)\s*(javascript|vbscript|data):[^"\'>\s]*\2/i', '$1="#"', $html);

        return $html;
    }

    /** True when the body has visible text (q-editor leaves "<br>" behind when cleared). */
    public static function hasText(string $html): bool
    {
        return trim(str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) !== '';
    }
}
