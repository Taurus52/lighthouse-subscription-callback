<?php

declare(strict_types=1);

return [
    /*
     * Драйвер Lighthouse, который обслуживает подписчиков без HTTP Callback
     * (Echo / Reverb / Pusher). Null — взять текущий broadcaster, если он
     * ещё не callback, иначе pusher.
     */
    'via' => env('LIGHTHOUSE_CALLBACK_VIA'),
];
