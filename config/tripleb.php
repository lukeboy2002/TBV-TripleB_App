<?php

return [
    /*
    | Adres van de bestaande website. Profielfoto's en bekerfoto's staan in de
    | storage van die site, dus de app bouwt de afbeeldings-URL's daarmee op.
    */
    'site_url' => rtrim((string) env('TRIPLEB_SITE_URL', 'https://tbv-tripleb.nl'), '/'),

    /*
    | Puntentelling, gelijk aan config/game.php van de website zodat de stand
    | over oude en nieuwe wedstrijden klopt. Zie App\Actions\Games\CalculatePoints.
    */
    'scoring' => [
        'base_max_points' => (int) env('GAME_BASE_MAX_POINTS', 14),
        'winner_bonus' => (int) env('GAME_WINNER_BONUS', 2),
    ],
];
