<?php

namespace App\Support;

/**
 * Sanitize CMS HTML for article body (allow semantic tags only).
 */
class ArticleHtmlSanitizer
{
    public static function sanitize(string $html): string
    {
        $allowed = '<h1><h2><h3><h4><p><ul><ol><li><a><strong><b><em><i><br><blockquote><table><thead><tbody><tr><th><td><span><div><section>';

        return strip_tags($html, $allowed);
    }
}
