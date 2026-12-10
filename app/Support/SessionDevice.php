<?php

namespace App\Support;

/**
 * Leesbare naam voor het apparaat van een sessie, bijv. "Safari op iPhone".
 * Zelfde code in de site en de app.
 */
class SessionDevice
{
    public static function describe(?string $userAgent): string
    {
        $agent = (string) $userAgent;

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Onbekende browser',
        };

        $platform = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $platform ? "{$browser} op {$platform}" : $browser;
    }

    public static function isMobile(?string $userAgent): bool
    {
        return (bool) preg_match('/iPhone|Android|Mobile|iPad/i', (string) $userAgent);
    }
}
