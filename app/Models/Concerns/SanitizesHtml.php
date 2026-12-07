<?php

namespace App\Models\Concerns;

/**
 * Teksten van de website komen uit een editor (HTML). Alleen eenvoudige opmaak blijft over,
 * zonder attributen, zodat er geen scripts of javascript-links in kunnen.
 */
trait SanitizesHtml
{
    protected function sanitizeHtml(?string $html): string
    {
        $html = strip_tags((string) $html, '<p><br><strong><b><em><i><u><ul><ol><li><h2><h3><h4><blockquote>');

        return (string) preg_replace('/<(\w+)\s[^>]*>/', '<$1>', $html);
    }
}
