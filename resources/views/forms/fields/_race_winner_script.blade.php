{{-- The race prediction fields' script, once per page (race_winner.blade.php):
     - a runner's history is fetched the first time it is opened;
     - a form with two or more races becomes steps: one race per step, then the picks and every other
       field (name, mobile...) to check and send. The fields stay in the one <form>, so sending, the
       server's validation and its error messages are the form builder's own;
     - a single race folds once its winner is picked. --}}
@php
    $text = collect(['history_loading', 'history_failed', 'race_step', 'last_step', 'step_picked', 'your_pick', 'not_picked', 'pick_first', 'next', 'review', 'change'])->mapWithKeys(fn (string $key): array => [$key => __("race_predictions.{$key}")]);
@endphp
<template id="rw-wizard-parts">
    <div class="rw-steps" data-rw-steps>
        <p class="rw-steps__title" tabindex="-1" data-rw-title></p>
        <ol class="rw-steps__list" aria-label="{{ __('race_predictions.steps') }}" data-rw-list></ol>
    </div>
    <div class="rw-review" data-rw-review>
        <p class="rw-review__title">{{ __('race_predictions.your_picks') }}</p>
        <ul data-rw-picks></ul>
    </div>
    <p class="rw-picked" role="status" data-rw-picked-line></p>
    <button type="button" class="rw-back" data-rw-back>
        <svg class="rw-chevron" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 5-5 5 5 5"/></svg>
        {{ __('race_predictions.back') }}
    </button>
    <button type="button" class="fb-submit" data-rw-next>
        <span data-rw-next-label></span>
        <svg class="rw-chevron" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 5 5 5-5 5"/></svg>
    </button>
</template>
<script @if (isset($nonce) && $nonce()) nonce="{{ $nonce() }}" @endif>
(function () {
    if (window.__raceWinner) return;
    window.__raceWinner = true;

    var text = @json($text);

    function fill(key, values) {
        return text[key].replace(/:(name|total|n)\b/g, function (all, name) { return name in values ? values[name] : all; });
    }

    /* ---- a runner's history ---- */

    function loadHistory(box) {
        if (box.dataset.state) return;
        box.dataset.state = 'loading';
        var status = box.querySelector('[data-rw-history-status]');
        var retry = box.querySelector('[data-rw-history-retry]');
        status.textContent = text.history_loading;
        status.hidden = false;
        retry.hidden = true;

        fetch(box.dataset.rwHistory, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) throw new Error(response.status);
                return response.text();
            })
            .then(function (html) {
                var content = box.querySelector('[data-rw-history-content]');
                content.className = 'rw-history__body';
                content.style.padding = 0;
                content.innerHTML = html;
                status.hidden = true;
            })
            .catch(function () {
                box.dataset.state = '';
                status.textContent = text.history_failed;
                retry.hidden = false;
            });
    }

    // "toggle" does not bubble, so listen on the way down
    document.addEventListener('toggle', function (event) {
        if (event.target.matches && event.target.matches('[data-rw-history]') && event.target.open) loadHistory(event.target);
    }, true);
    document.addEventListener('click', function (event) {
        var retry = event.target.closest && event.target.closest('[data-rw-history-retry]');
        if (retry) loadHistory(retry.closest('[data-rw-history]'));
    });

    /* ---- one race: fold it once its winner is picked ---- */

    document.addEventListener('change', function (event) {
        var input = event.target;
        if (!input.matches || !input.matches('.rw-runner__input')) return;
        var pick = input.closest('[data-rw-pick]');
        pick.querySelector('[data-rw-status]').textContent = pick.dataset.rwPicked.replace(':name', input.dataset.rwLabel);
        pick.classList.add('rw-pick--done');
        if (pick.closest('.rw-wizard')) return;
        setTimeout(function () {
            pick.open = false;
            var field = pick.closest('.fb-field') || pick;
            if (field.getBoundingClientRect().top < 0) field.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }, 250);
    });

    /* ---- several races: one step each, then the picks and the other fields ---- */

    function wizard(form) {
        var wrapper = form.closest('[data-fb-form]');
        var list = form.querySelector('.fb-fields');
        var actions = form.querySelector('.fb-actions');
        if (!wrapper || !list || !actions || list.querySelectorAll('.fb-field--race_winner').length < 2) return;

        // a heading or text goes with the field after it
        var steps = [], last = { fields: [] }, waiting = [];
        Array.prototype.forEach.call(list.children, function (field) {
            waiting.push(field);
            if (field.matches('.fb-field--heading, .fb-field--paragraph')) return;
            if (field.matches('.fb-field--race_winner')) steps.push({ race: field, fields: waiting });
            else last.fields = last.fields.concat(waiting);
            waiting = [];
        });
        last.fields = last.fields.concat(waiting);
        steps.push(last);

        var parts = document.getElementById('rw-wizard-parts').content.cloneNode(true);
        var part = function (name) { return parts.querySelector('[data-rw-' + name + ']'); };
        var bar = part('steps'), title = part('title'), marks = part('list'), review = part('review'), picks = part('picks');
        var line = part('picked-line'), back = part('back'), next = part('next'), nextLabel = part('next-label');
        var send = form.querySelector('[data-fb-submit]');
        list.before(bar, review);
        actions.prepend(line, back, next);
        form.classList.add('rw-wizard');
        form.querySelectorAll('[data-rw-pick]').forEach(function (pick) { pick.open = true; });

        var current = null;
        var store = 'race-predictions:' + wrapper.dataset.fbForm;

        // a race hidden by the form's own "show only when" rule is no step
        function shown() { return steps.filter(function (step) { return !step.race || !step.race.hidden; }); }
        function picked(step) { return step.race.querySelector('.rw-runner__input:checked'); }
        function done(step) { return !!picked(step) || !step.race.querySelector('.rw-runner__input[required]'); }
        function name(step) { var input = picked(step); return input ? input.dataset.rwLabel : null; }

        function setError(field, message) {
            var error = field.querySelector('[data-fb-error-for]');
            error.textContent = message;
            error.hidden = !message;
            field.classList.toggle('fb-field--error', !!message);
        }

        function button(label, className, step) {
            var el = document.createElement('button');
            el.type = 'button';
            el.className = className;
            el.textContent = label;
            el.addEventListener('click', function () { open(step); });
            return el;
        }

        function draw() {
            var all = shown(), total = all.length - 1, at = all.indexOf(current), reachable = true;

            steps.forEach(function (step) {
                step.fields.forEach(function (field) { field.classList.toggle('rw-off', step !== current); });
            });
            form.classList.toggle('rw-wizard--race', current !== last);
            title.textContent = current === last ? text.last_step : fill('race_step', { n: at + 1, total: total });

            marks.textContent = '';
            picks.textContent = '';
            all.forEach(function (step, index) {
                var number = index + 1;
                var mark = button(step === last ? '✓' : number, '', step);
                mark.setAttribute('aria-label', step === last ? text.last_step
                    : name(step) ? fill('step_picked', { n: number, name: name(step) }) : fill('race_step', { n: number, total: total }));
                mark.disabled = !reachable;
                if (step === current) mark.setAttribute('aria-current', 'step');
                if (step !== last && name(step)) mark.dataset.done = '';
                marks.appendChild(document.createElement('li')).appendChild(mark);
                if (step === last) return;

                reachable = reachable && done(step);

                var row = document.createElement('li'), words = document.createElement('div');
                var race = document.createElement('p'), pick = document.createElement('p');
                race.className = 'rw-review__race';
                race.textContent = step.race.querySelector('legend').firstChild.textContent.trim();
                pick.className = 'rw-review__pick';
                pick.textContent = name(step) || text.not_picked;
                words.append(race, pick);
                var change = button(text.change, 'rw-link', step);
                change.setAttribute('aria-label', text.change + ': ' + race.textContent);
                row.append(words, change);
                picks.appendChild(row);
            });

            review.hidden = current !== last;
            line.hidden = current === last;
            if (current !== last) line.textContent = name(current) ? fill('your_pick', { name: name(current) }) : text.not_picked;
            back.hidden = at === 0;
            next.hidden = current === last;
            send.hidden = current !== last;
            nextLabel.textContent = after() === last ? text.review : text.next;
        }

        // the next race, or straight to the review when every race has its pick (one was just changed)
        function after() {
            var all = shown();
            return all.every(function (step) { return step === last || picked(step); }) ? last : all[all.indexOf(current) + 1];
        }

        function open(step) {
            current = step;
            draw();
            form.scrollIntoView({ block: 'start' });
            title.focus({ preventScroll: true });
        }

        function forward() {
            if (!done(current)) {
                setError(current.race, text.pick_first);
                current.race.querySelector('.rw-runner__input').focus();
                return;
            }
            open(after());
        }

        next.addEventListener('click', forward);
        back.addEventListener('click', function () { var all = shown(); open(all[all.indexOf(current) - 1]); });

        // Enter on a race goes on to the next one; only the last step sends
        wrapper.addEventListener('submit', function (event) {
            if (current === last) return;
            event.preventDefault();
            event.stopPropagation();
            forward();
        }, true);

        form.addEventListener('change', function (event) {
            if (event.target.matches('.rw-runner__input')) {
                setError(event.target.closest('.fb-field'), '');
                save();
            }
            // after the form builder's own rules have shown or hidden fields
            setTimeout(draw);
        });

        // the server refused an answer: open the first step that has one
        new MutationObserver(function (changes) {
            var fresh = changes.filter(function (change) {
                return change.target.matches('.fb-field--error') && !/fb-field--error/.test(change.oldValue || '');
            }).map(function (change) { return change.target; });
            var step = shown().filter(function (one) { return one.fields.some(function (field) { return fresh.indexOf(field) !== -1; }); })[0];
            if (step && step !== current) open(step);
        }).observe(list, { subtree: true, attributes: true, attributeFilter: ['class'], attributeOldValue: true });

        // the picks (never the name or number) are kept on this device until the form is sent
        function save() {
            var kept = {};
            form.querySelectorAll('.rw-runner__input:checked').forEach(function (input) { kept[input.name] = input.value; });
            try { localStorage.setItem(store, JSON.stringify(kept)); } catch (e) { /* storage is off */ }
        }
        function restore() {
            var kept = {};
            try { kept = JSON.parse(localStorage.getItem(store)) || {}; } catch (e) { /* storage is off */ }
            steps.forEach(function (step) {
                if (!step.race || picked(step)) return;
                step.race.querySelectorAll('.rw-runner__input').forEach(function (input) { if (kept[input.name] === input.value) input.checked = true; });
            });
        }
        wrapper.addEventListener('form-builder:submitted', function () {
            try { localStorage.removeItem(store); } catch (e) { /* storage is off */ }
            wrapper.scrollIntoView({ block: 'center' });
        });

        restore();
        var all = shown();
        current = all.filter(function (step) { return step.fields.some(function (field) { return field.matches('.fb-field--error'); }); })[0]
            || all.filter(function (step) { return step.race && !done(step); })[0]
            || (all.some(function (step) { return step.race && picked(step); }) ? last : all[0]);
        draw();
    }

    function start() { document.querySelectorAll('form.fb-form__form').forEach(wizard); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
</script>
