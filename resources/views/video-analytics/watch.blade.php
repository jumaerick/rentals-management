<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $account->name }} · video analytics prototype</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 860px; margin: 2rem auto; padding: 0 1rem; color: #1f2937; }
        video { width: 100%; background: #000; border-radius: 8px; }
        h1 { font-size: 1.25rem; }
        .hint { color: #6b7280; font-size: .9rem; }
        table { width: 100%; border-collapse: collapse; font: 13px ui-monospace, monospace; margin-top: .5rem; }
        th, td { text-align: left; padding: 4px 8px; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; }
    </style>
</head>
<body>
    <p><a href="{{ route('accounts.index') }}">← Accounts</a></p>
    <h1>{{ $account->name }}</h1>
    <p class="hint">
        Prototype page. Play, pause, seek, switch tabs or close the tab. Each beacon sent to the server is listed below.
        Check stored results with <code>php artisan video-analytics:report {{ $account->id }}</code>.
    </p>

    @include('video-analytics._player', ['account' => $account, 'debug' => true])
    @include('video-analytics._feedback', ['account' => $account])

    <h2 style="font-size:1rem;margin-top:1.5rem">Beacons sent this session</h2>
    <table>
        <thead><tr><th>time</th><th>reason</th><th>delta</th><th>position</th><th>duration</th><th>buckets</th></tr></thead>
        <tbody id="beacons"><tr><td colspan="6" class="hint">Nothing yet. Press play.</td></tr></tbody>
    </table>

    <script>
        const tbody = document.getElementById('beacons');
        document.querySelector('video[data-va-track-url]')?.addEventListener('va:beacon', ({ detail: d }) => {
            if (tbody.querySelector('.hint')) tbody.innerHTML = '';
            const row = tbody.insertRow(0);
            [new Date().toLocaleTimeString(), d.reason, d.delta, d.current_time, d.duration, d.buckets.join(',') || '-']
                .forEach(v => { row.insertCell().textContent = v; });
        });
    </script>
</body>
</html>
