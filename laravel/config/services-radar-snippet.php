<?php

/*
|--------------------------------------------------------------------------
| Snippet à fusionner dans config/services.php
|--------------------------------------------------------------------------
| Ajoutez cette entrée dans le tableau retourné par config/services.php,
| puis dans votre .env :   RADAR_API_KEY=radar-secret-key
| (doit être identique à API_KEY dans ai_vision/traffic_radar.py)
*/

return [

    // ... vos services existants (mailgun, postmark, ...) ...

    'radar' => [
        'api_key' => env('RADAR_API_KEY', 'radar-secret-key'),
    ],

];
