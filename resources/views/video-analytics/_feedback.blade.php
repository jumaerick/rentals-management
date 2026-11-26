{{--
    Video feedback widget. Place after the player:
        @include('video-analytics._feedback', ['account' => $account])

    1. "Was this video helpful?" is always visible; one tap saves it.
    2. Stars + comment expand after that tap, or when 90% of the video has played.
    3. Once sent (or dismissed) a summary with a "Change" link is shown (localStorage).
--}}
@php($fid = 'va-fb-'.$account->id)
<section class="va-feedback" data-va-feedback
         data-account-id="{{ $account->id }}"
         data-url="{{ route('video.feedback.store') }}"
         data-token="{{ csrf_token() }}">

    <div class="va-q1">
        <strong id="{{ $fid }}-q1">Was this video helpful?</strong>
        <span role="group" aria-labelledby="{{ $fid }}-q1">
            <button type="button" data-helpful="1" aria-pressed="false">👍 Yes</button>
            <button type="button" data-helpful="0" aria-pressed="false">👎 No</button>
        </span>
    </div>

    <form class="va-more" hidden novalidate>
        <fieldset>
            <legend>How would you rate this video? <small>(optional)</small></legend>
            <div class="va-stars">
                @for ($i = 5; $i >= 1; $i--)
                    <input type="radio" id="{{ $fid }}-r{{ $i }}" name="rating" value="{{ $i }}">
                    <label for="{{ $fid }}-r{{ $i }}" title="{{ $i }} out of 5" aria-label="{{ $i }} out of 5">★</label>
                @endfor
            </div>
        </fieldset>

        <label for="{{ $fid }}-improve">What could we improve? <small>(optional)</small></label>
        <textarea id="{{ $fid }}-improve" name="improvement" rows="3" maxlength="2000"></textarea>

        <div class="va-actions">
            <button type="submit" class="va-primary">Send feedback</button>
            <button type="button" class="va-link" data-dismiss>No thanks</button>
        </div>
    </form>

    <div class="va-done" hidden>
        <span data-summary></span>
        <button type="button" class="va-link" data-change>Change</button>
    </div>

    <p class="va-message" role="status" aria-live="polite"></p>
</section>

@once
<style>
    .va-feedback { border: 1px solid #e5e7eb; border-radius: 8px; padding: .75rem 1rem; margin-top: 1rem; }
    .va-feedback.va-prompt { border-color: #f59e0b; box-shadow: 0 0 0 3px rgba(245, 158, 11, .2); }
    .va-feedback [hidden] { display: none !important; }
    .va-feedback small { font-weight: 400; color: #6b7280; }
    .va-q1, .va-done, .va-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; }
    .va-q1 button { padding: .35rem .8rem; border: 1px solid #d1d5db; border-radius: 999px; background: #fff; cursor: pointer; font: inherit; }
    .va-q1 button[aria-pressed="true"] { background: #1f2937; border-color: #1f2937; color: #fff; }
    .va-more fieldset { border: 0; padding: 0; margin: .9rem 0 0; }
    .va-more legend, .va-more > label { display: block; font-weight: 600; margin: .9rem 0 .35rem; padding: 0; }
    .va-more textarea { width: 100%; box-sizing: border-box; padding: .5rem; border: 1px solid #d1d5db; border-radius: 6px; font: inherit; }
    .va-actions { margin-top: .75rem; }
    .va-primary { padding: .45rem 1rem; border: 0; border-radius: 6px; background: #1f2937; color: #fff; cursor: pointer; font: inherit; }
    .va-primary:disabled { opacity: .6; cursor: wait; }
    .va-link { border: 0; background: none; padding: 0; color: #2563eb; cursor: pointer; font: inherit; text-decoration: underline; }
    .va-message { margin: .4rem 0 0; font-size: .88rem; }
    .va-message:empty { display: none; }
    .va-message.ok { color: #047857; } .va-message.err { color: #b91c1c; }
    /* Inputs are in 5..1 order and reversed visually, so "~" highlights the chosen star and those below it. */
    .va-stars { display: inline-flex; flex-direction: row-reverse; }
    .va-stars input { position: absolute; opacity: 0; }
    .va-stars label { font-size: 1.8rem; color: #d1d5db; cursor: pointer; }
    .va-stars input:checked ~ label, .va-stars label:hover, .va-stars label:hover ~ label { color: #f59e0b; }
    .va-stars input:focus-visible + label { outline: 2px solid #2563eb; }
</style>
<script>
document.querySelectorAll('[data-va-feedback]').forEach((root) => {
    const id = root.dataset.accountId;
    const key = `va_feedback_${id}`;
    const video = document.querySelector(`video[data-va-account-id="${id}"]`);
    const form = root.querySelector('form');
    const $ = (sel) => root.querySelector(sel);

    let state = {};
    try { state = JSON.parse(localStorage.getItem(key)) || {}; } catch (e) {}
    const remember = () => { try { localStorage.setItem(key, JSON.stringify(state)); } catch (e) {} };

    const say = (text, ok = true) => { $('.va-message').textContent = text; $('.va-message').className = 'va-message ' + (ok ? 'ok' : 'err'); };

    // step: 'ask' | 'more' | 'done'
    const show = (step) => {
        $('.va-q1').hidden = step === 'done';
        form.hidden = step !== 'more';
        $('.va-done').hidden = step !== 'done';
        if (step !== 'more') root.classList.remove('va-prompt');

        root.querySelectorAll('[data-helpful]').forEach((b) =>
            b.setAttribute('aria-pressed', String(state.helpful !== undefined && (b.dataset.helpful === '1') === state.helpful)));

        if (step === 'more') {
            form.querySelectorAll('[name="rating"]').forEach((r) => { r.checked = Number(r.value) === state.rating; });
            form.elements.improvement.value = state.improvement || '';
        }
        if (step === 'done') {
            $('[data-summary]').textContent = (state.helpful ? '👍 You found this helpful' : '👎 You found this not helpful')
                + (state.rating ? ' · ' + '★'.repeat(state.rating) + '☆'.repeat(5 - state.rating) : '');
        }
    };

    const save = async () => {
        let device = video?.dataset.vaDevice;
        try { device ||= localStorage.getItem('va_device_id'); } catch (e) {}
        if (!device) { say('Feedback is unavailable because browser storage is blocked.', false); return false; }

        try {
            const res = await fetch(root.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': root.dataset.token },
                body: JSON.stringify({
                    account_id: Number(id),
                    device_id: device,
                    session_id: video?.dataset.vaSession || null,
                    helpful: state.helpful,
                    rating: state.rating || null,
                    improvement: state.improvement || null,
                }),
            });
            if (res.ok) { remember(); return true; }
            const body = await res.json().catch(() => ({}));
            say(Object.values(body.errors || {}).flat()[0]
                || (res.status === 419 ? 'Your session expired. Please reload the page.' : 'Something went wrong. Please try again.'), false);
        } catch (e) {
            say('Network error. Please try again.', false);
        }
        return false;
    };

    root.querySelectorAll('[data-helpful]').forEach((btn) => btn.addEventListener('click', async () => {
        state.helpful = btn.dataset.helpful === '1';
        show('more');
        if (await save()) say('Thanks! Anything else you would like to tell us?');
    }));

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (state.helpful === undefined) return say('Please tell us whether the video was helpful first.', false);
        state.rating = Number(form.querySelector('[name="rating"]:checked')?.value) || null;
        state.improvement = form.elements.improvement.value.trim();
        state.submitted = true;
        const btn = $('.va-primary');
        btn.disabled = true;
        if (await save()) { show('done'); say('Thanks for your feedback!'); } else state.submitted = false;
        btn.disabled = false;
    });

    $('[data-dismiss]').addEventListener('click', () => {
        state.dismissed = true;
        if (state.helpful !== undefined) state.submitted = true;
        remember();
        say('');
        show(state.submitted ? 'done' : 'ask');
    });

    $('[data-change]').addEventListener('click', () => { say(''); show('more'); });

    // Near the end of the video, gently open the full form once (never interrupts playback).
    video?.addEventListener('timeupdate', function prompt() {
        if (state.submitted || state.dismissed) return video.removeEventListener('timeupdate', prompt);
        if (!(video.ended || video.currentTime / video.duration >= 0.9)) return;
        video.removeEventListener('timeupdate', prompt);
        root.classList.add('va-prompt');
        show('more');
    });

    show(state.submitted ? 'done' : 'ask');
});
</script>
@endonce