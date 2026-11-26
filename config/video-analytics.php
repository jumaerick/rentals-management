<?php

return [

    /*
    | Length of one retention segment, in seconds. Each playback session records
    | which segments were actually played, which powers the retention / drop-off
    | curve and the coverage-based completion check.
    */
    'bucket_size' => (int) env('VIDEO_ANALYTICS_BUCKET_SIZE', 10),

    /*
    | A session counts as "completed" once this share of the video's segments
    | has genuinely been played (seeking past content does not count).
    */
    'completion_threshold' => (float) env('VIDEO_ANALYTICS_COMPLETION_THRESHOLD', 0.9),

    /*
    | How often (in watched seconds) the browser sends a heartbeat.
    */
    'heartbeat_seconds' => (int) env('VIDEO_ANALYTICS_HEARTBEAT_SECONDS', 10),

    /*
    | true  = serve the file through a Laravel route (supports HTTP Range, so it
    |         works with `php artisan serve`; fine for prototyping).
    | false = link straight to /storage/... and let Nginx/Apache serve it
    |         (recommended in production; requires `php artisan storage:link`).
    */
    'stream_via_php' => (bool) env('VIDEO_STREAM_VIA_PHP', true),

];
