{{--
    Tracked player:  @include('video-analytics._player', ['account' => $account])
    Pass 'debug' => true to log each report to the browser console.
--}}
@if ($account->video_path)
    <video
        controls
        playsinline
        preload="metadata"
        data-va-account-id="{{ $account->id }}"
        data-va-track-url="{{ route('video.analytics.track') }}"
        data-va-token="{{ csrf_token() }}"
        data-va-bucket-size="{{ config('video-analytics.bucket_size') }}"
        data-va-heartbeat="{{ config('video-analytics.heartbeat_seconds') }}"
        @if (! empty($debug)) data-va-debug @endif
    >
        <source src="{{ $account->videoUrl() }}" type="video/mp4">
    </video>

    @once
    <script>
    (() => {
        // Random id. crypto.randomUUID only exists on https/localhost, so fall back elsewhere.
        const uuid = () => crypto.randomUUID?.() ??
            '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) =>
                (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16));

        // Anonymous id for this browser, kept so repeat visits are recognised.
        let deviceId;
        try {
            deviceId = localStorage.getItem('va_device_id') || uuid();
            localStorage.setItem('va_device_id', deviceId);
        } catch (e) {
            deviceId = uuid(); // storage blocked: id for this page only
        }

        const track = (video) => {
            const cfg = video.dataset;
            const bucketSize = Number(cfg.vaBucketSize) || 10;
            const heartbeat = Number(cfg.vaHeartbeat) || 10;

            let watched = 0;          // seconds watched since the last report
            let buckets = new Set();  // segments watched since the last report
            let last = null;          // position at the previous tick (null = start fresh)
            let ended = false;

            // Shared with the feedback widget so feedback links to this play.
            cfg.vaDevice = deviceId;
            cfg.vaSession = uuid();

            const duration = () => Number.isFinite(video.duration) ? Math.floor(video.duration) : 0;

            const bucketOf = (t) => {
                const lastBucket = Math.ceil(duration() / bucketSize) - 1;
                const b = Math.floor(t / bucketSize);
                return lastBucket >= 0 ? Math.min(b, lastBucket) : b;
            };

            const flush = (reason) => {
                const delta = Math.floor(watched);
                if (delta === 0 && buckets.size === 0) return; // nothing new

                const payload = {
                    account_id: Number(cfg.vaAccountId),
                    session_id: cfg.vaSession,
                    device_id: deviceId,
                    delta,
                    current_time: Math.floor(video.currentTime),
                    duration: duration(),
                    buckets: [...buckets],
                };
                watched -= delta;     // keep the leftover fraction of a second
                buckets = new Set();

                // sendBeacon survives the page closing but can't set headers, so the CSRF token goes in the body.
                const body = new Blob([JSON.stringify({ ...payload, _token: cfg.vaToken })], { type: 'application/json' });
                if (!navigator.sendBeacon?.(cfg.vaTrackUrl, body)) {
                    fetch(cfg.vaTrackUrl, { method: 'POST', body, keepalive: true, credentials: 'same-origin' }).catch(() => {});
                }
                if ('vaDebug' in cfg) console.debug('[video-analytics]', reason, payload);
            };

            // Fires ~4x a second while playing. Count only normal forward playback:
            // seeks jump too far, stalls don't move, hidden tabs aren't being watched.
            video.addEventListener('timeupdate', () => {
                if (video.paused || video.seeking || document.hidden) { last = null; return; }

                const now = video.currentTime;
                if (last !== null) {
                    const step = now - last;
                    if (step > 0 && step <= 2 * Math.max(1, video.playbackRate)) {
                        watched += step;
                        for (let b = bucketOf(last); b <= bucketOf(now); b++) buckets.add(b);
                    }
                }
                last = now;

                if (watched >= heartbeat) flush('heartbeat');
            });

            // The browser fires "pause" when the video ends too, so this also covers the end.
            video.addEventListener('pause', () => flush('pause'));
            video.addEventListener('ended', () => { ended = true; });
            video.addEventListener('play', () => {
                if (ended) { ended = false; cfg.vaSession = uuid(); } // replay = new session
            });

            // Leaving: switching tab/app (the reliable exit on mobile) or closing the page.
            document.addEventListener('visibilitychange', () => { if (document.hidden) flush('hidden'); });
            window.addEventListener('pagehide', () => flush('pagehide'));
        };

        const init = () => document.querySelectorAll('video[data-va-track-url]').forEach(track);
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
    })();
    </script>
    @endonce
@endif