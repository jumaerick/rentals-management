<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Accounts · video analytics prototype</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 860px; margin: 2rem auto; padding: 0 1rem; color: #1f2937; }
        h1 { font-size: 1.25rem; } h2 { font-size: 1rem; margin-top: 2rem; }
        .hint { color: #6b7280; font-size: .9rem; }
        .card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 1rem; }
        .status { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: .6rem .8rem; border-radius: 6px; }
        .errors { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: .6rem .8rem; border-radius: 6px; }
        label { display: block; font-weight: 600; font-size: .9rem; margin: .6rem 0 .25rem; }
        input[type=text] { width: 100%; max-width: 360px; padding: .45rem; border: 1px solid #d1d5db; border-radius: 6px; }
        button { margin-top: .8rem; padding: .45rem .9rem; border: 0; border-radius: 6px; background: #1f2937; color: #fff; cursor: pointer; }
        button:disabled { opacity: .6; cursor: wait; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { text-align: left; padding: 8px; border-bottom: 1px solid #e5e7eb; vertical-align: middle; }
        th { background: #f9fafb; }
        td form { display: flex; gap: .4rem; align-items: center; margin: 0; }
        td form button { margin: 0; padding: .3rem .6rem; font-size: .8rem; }
        code { background: #f3f4f6; padding: 1px 4px; border-radius: 4px; }
    </style>
</head>
<body>
    <h1>Accounts</h1>
    <p class="hint">Prototype admin: create an account, attach its video, then open the watch page to generate analytics.</p>

    @if (session('status'))
        <p class="status">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <div class="errors">
            @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
        </div>
    @endif

    <h2>New account</h2>
    <form class="card" method="POST" action="{{ route('accounts.store') }}" enctype="multipart/form-data" data-upload>
        @csrf
        <label for="name">Name</label>
        <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="255">

        <label for="video">Video (mp4, webm or mov)</label>
        <input id="video" type="file" name="video" accept="video/mp4,video/webm,video/quicktime" required>
        <p class="hint">
            Max upload right now: <strong>{{ $uploadLimit }}</strong>.
            If that is too small, start the server with <code>composer serve-video</code>.
        </p>

        <button type="submit">Create account</button>
    </form>

    <h2>Existing accounts</h2>
    @if ($accounts->isEmpty())
        <p class="hint">No accounts yet.</p>
    @else
        <table>
            <thead><tr><th>#</th><th>Name</th><th>Plays</th><th>Watch</th><th>Replace video</th></tr></thead>
            <tbody>
            @foreach ($accounts as $account)
                <tr>
                    <td>{{ $account->id }}</td>
                    <td>{{ $account->name }}</td>
                    <td>{{ $account->video_analytics_count }}</td>
                    <td>
                        @if ($account->video_path)
                            <a href="{{ route('accounts.watch', $account) }}">Watch ▸</a>
                        @else
                            <span class="hint">no video</span>
                        @endif
                    </td>
                    <td>
                        <form method="POST" action="{{ route('accounts.video.update', $account) }}" enctype="multipart/form-data" data-upload>
                            @csrf
                            @method('PUT')
                            <input type="file" name="video" accept="video/mp4,video/webm,video/quicktime" required>
                            <button type="submit">Upload</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="hint">Stored metrics: <code>php artisan video-analytics:report &lt;id&gt; --sessions</code></p>
    @endif

    <script>
        // Show that a (possibly large) upload is in progress.
        document.querySelectorAll('form[data-upload]').forEach(form => form.addEventListener('submit', () => {
            const btn = form.querySelector('button');
            btn.disabled = true;
            btn.textContent = 'Uploading…';
        }));
    </script>
</body>
</html>
