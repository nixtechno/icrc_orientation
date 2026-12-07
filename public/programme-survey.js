// The end-of-programme survey works like the daily feedback: it opens by itself at the time set in Data tools (straight away
// if the page loads later), cannot be closed, and shows one question at a time. Every answer is saved to the server as it
// is given, so the person can stop and carry on later, on any device, from the first question they have not answered.
(() => {
    'use strict';
    const dialog = document.querySelector('[data-survey-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const form = dialog.querySelector('form');
    const find = selector => dialog.querySelector(selector);
    const steps = [...dialog.querySelectorAll('[data-survey-step]')];
    const questions = steps.slice(1);
    const progress = find('[data-survey-progress]'), count = find('[data-survey-count]'), bar = find('[data-survey-bar]');
    const section = find('[data-survey-section]'), resume = find('[data-survey-resume]'), saved = find('[data-survey-saved]');
    const back = find('[data-survey-back]'), next = find('[data-survey-next]'), submit = find('[data-survey-submit]');
    const token = form.querySelector('input[name="_token"]').value;
    const heading = section.textContent;
    let current = 0, sending = false;

    const valueOf = step => step.dataset.type === 'text' ? step.querySelector('textarea').value.trim() : (step.querySelector('input:checked')?.value ?? '');
    const missing = step => step.hasAttribute('data-required') && valueOf(step) === '';
    const answered = () => questions.filter(step => valueOf(step) !== '').length;
    // Never over an assessment in progress or another popup such as the daily feedback.
    const busy = () => Boolean(document.fullscreenElement || document.webkitFullscreenElement || document.documentElement.classList.contains('quiz-focus-mode')
        || document.querySelector('[data-quiz-entry] [data-quiz-stage]:not([hidden])') || document.querySelector('dialog[open]:not([data-survey-dialog])'));

    // Saving: changed answers are queued and sent together; a failed save is kept and tried again.
    let queue = {}, timer = null, saving = false;
    const status = (text, bad = false) => { saved.textContent = text; saved.classList.toggle('is-bad', bad); };
    const flush = async () => {
        clearTimeout(timer); timer = null;
        if (saving || sending || !Object.keys(queue).length) return;
        const answers = queue; queue = {}; saving = true; status('Saving…');
        try {
            const response = await fetch(dialog.dataset.progressUrl, {
                method: 'POST', credentials: 'same-origin', body: JSON.stringify({ answers }),
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (response.status === 422) { status('The survey is closed, so this answer was not saved.', true); return; }
            if (!response.ok) throw new Error(String(response.status));
            status('Progress saved');
        } catch {
            queue = { ...answers, ...queue };
            status('Not saved yet. Trying again…', true);
            timer = setTimeout(flush, 8000);
        } finally {
            saving = false;
            if (Object.keys(queue).length && !timer) timer = setTimeout(flush, 300);
        }
    };
    const remember = (step, delay) => { queue[step.dataset.key] = valueOf(step); clearTimeout(timer); timer = setTimeout(flush, delay); };
    window.addEventListener('online', flush);
    window.addEventListener('pagehide', () => {
        if (!Object.keys(queue).length || sending) return;
        // Send anything still waiting as the page closes.
        fetch(dialog.dataset.progressUrl, { method: 'POST', keepalive: true, credentials: 'same-origin', body: JSON.stringify({ answers: queue }), headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token } }).catch(() => {});
    });

    const show = index => {
        current = index;
        steps.forEach((step, i) => { step.hidden = i !== index; });
        progress.hidden = index === 0;
        section.textContent = index === 0 ? heading : steps[index].dataset.section;
        count.textContent = index > 0 ? `Question ${index} of ${questions.length}` : '';
        bar.style.width = `${Math.round(100 * index / questions.length)}%`;
        back.hidden = index <= 1;
        next.hidden = index === steps.length - 1;
        submit.hidden = index !== steps.length - 1;
        next.textContent = index === 0 ? (answered() ? 'Continue' : 'Start') : 'Next';
        (steps[index].querySelector('input:checked, input, textarea') || next).focus();
    };
    const check = index => {
        const ok = index === 0 || !missing(steps[index]);
        const error = steps[index].querySelector('[data-survey-error]');
        if (error && !error.hasAttribute('data-server-error')) error.hidden = ok;
        return ok;
    };
    // Carry on from the first question without an answer.
    const firstGap = () => { const gap = questions.findIndex(step => valueOf(step) === ''); return gap === -1 ? steps.length - 1 : gap + 1; };
    const open = () => {
        if (dialog.open || sending) return;
        if (busy()) { setTimeout(open, 15000); return; }
        dialog.showModal();
        const done = answered();
        resume.hidden = done === 0;
        resume.textContent = `You have answered ${done} of ${questions.length}. Continue where you left off.`;
        const rejected = steps.findIndex(step => step.querySelector('[data-server-error]'));
        show(rejected !== -1 ? rejected : 0);
    };

    questions.forEach((step, i) => {
        const word = step.querySelector('[data-rating-word]');
        const label = () => { const input = step.querySelector('input:checked'); if (word) word.textContent = input ? step.querySelector(`label[for="${input.id}"]`).title : ''; };
        label();
        step.addEventListener('change', event => {
            if (!event.target.matches('input[type="radio"]')) return;
            label();
            const error = step.querySelector('[data-survey-error]'); error.hidden = true; error.removeAttribute('data-server-error');
            remember(step, 0);
            // A tap on an answer moves on by itself after a moment.
            if (i + 1 === current && current < steps.length - 1) setTimeout(() => { if (current === i + 1) show(i + 2); }, 350);
        });
        const text = step.querySelector('[data-survey-text]'), chars = step.querySelector('[data-survey-chars]');
        if (text) {
            const left = () => { chars.textContent = `${text.maxLength - text.value.length} characters left`; };
            text.addEventListener('input', () => { left(); remember(step, 1200); if (text.value.trim()) { const error = step.querySelector('[data-survey-error]'); error.hidden = true; error.removeAttribute('data-server-error'); } });
            left();
        }
    });
    next.addEventListener('click', () => {
        if (current === 0) { show(firstGap()); return; }
        if (!check(current)) return;
        flush();
        show(current + 1);
    });
    back.addEventListener('click', () => { flush(); show(current - 1); });
    dialog.addEventListener('cancel', event => event.preventDefault());
    // Some browsers close a modal on a repeated Escape regardless; reopen it until the survey is sent.
    dialog.addEventListener('close', () => { if (!sending) setTimeout(open, 0); });
    form.addEventListener('submit', event => {
        const gap = steps.findIndex(missing);
        if (gap !== -1) { event.preventDefault(); show(gap); check(gap); return; }
        sending = true; clearTimeout(timer); queue = {};
        submit.disabled = true; submit.textContent = 'Sending…';
    });

    // Times come from the server, so a wrong device clock does not change when the survey opens.
    const wait = Date.parse(dialog.dataset.opensAt) - Date.parse(dialog.dataset.serverNow);
    if (wait <= 0) open();
    else if (wait < 86400000) setTimeout(open, wait);
})();
