/**
 * Student Quiz Runner (Vanilla JS + Fetch API)
 * Handles: server-synced countdown timer, 60s warning, auto-submit on timeout,
 * AJAX auto-save on answer change, tab-switch integrity counter, and question reporting.
 */

(function () {
    'use strict';

    const app = document.getElementById('quizApp');
    if (!app) return;

    const attemptId = parseInt(app.dataset.attemptId, 10);
    let remainingSeconds = parseInt(app.dataset.remaining, 10);
    let tabSwitches = parseInt(app.dataset.tabSwitches || '0', 10);
    const csrfToken = app.dataset.csrf;
    const getUrl = app.dataset.getUrl;
    const saveUrl = app.dataset.saveUrl;
    const submitUrl = app.dataset.submitUrl;
    const reportUrl = app.dataset.reportUrl;

    const timerBox = document.getElementById('timerBox');
    const timerDisplay = document.getElementById('timerDisplay');
    const warningBanner = document.getElementById('timeWarningBanner');
    const saveStatus = document.getElementById('saveStatus');
    const counterEl = document.getElementById('questionCounter');
    const containerEl = document.getElementById('questionContainer');
    const prevBtn = document.getElementById('prevBtn');
    const nextBtn = document.getElementById('nextBtn');
    const submitBtn = document.getElementById('submitBtn');
    const reportBtn = document.getElementById('reportBtn');

    let currentIndex = 0;
    let totalQuestions = 0;
    let currentQuestion = null;
    let questionStartTime = Date.now();
    let isSubmitting = false;
    let textDebounce = null;

    function formatTime(sec) {
        sec = Math.max(0, sec);
        const h = Math.floor(sec / 3600);
        const m = Math.floor((sec % 3600) / 60);
        const s = sec % 60;
        const pad = (n) => String(n).padStart(2, '0');
        return h > 0 ? `${pad(h)}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
    }

    function updateTimerUI() {
        timerDisplay.textContent = formatTime(remainingSeconds);
        if (remainingSeconds <= 60) {
            timerBox.classList.add('timer-danger');
            warningBanner.style.display = 'block';
        }
    }

    // Countdown interval
    const timerInterval = setInterval(() => {
        if (isSubmitting) return;
        remainingSeconds--;
        updateTimerUI();
        if (remainingSeconds <= 0) {
            clearInterval(timerInterval);
            submitQuiz(true);
        }
    }, 1000);

    // Tab-switch integrity counter
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && !isSubmitting) {
            tabSwitches++;
            saveProgress(false);
        }
    });

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    async function loadQuestion(index) {
        saveStatus.textContent = 'Loading...';
        try {
            const res = await fetch(`${getUrl}?attempt_id=${attemptId}&index=${index}`, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();

            if (data.expired && data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            if (!data.ok) {
                containerEl.innerHTML = `<div class="alert alert-danger">${escapeHtml(data.error || 'Failed to load question.')}</div>`;
                return;
            }

            currentIndex = data.index;
            totalQuestions = data.total;
            currentQuestion = data.question;
            remainingSeconds = data.remaining_seconds;
            questionStartTime = Date.now();
            updateTimerUI();

            counterEl.textContent = `Question ${currentIndex + 1} of ${totalQuestions} (${currentQuestion.marks} mark${currentQuestion.marks > 1 ? 's' : ''})`;
            prevBtn.disabled = currentIndex === 0;
            nextBtn.disabled = currentIndex >= totalQuestions - 1;

            renderQuestion(currentQuestion, data.options || [], data.saved_answer || null);
            saveStatus.textContent = 'Synced';
        } catch (err) {
            saveStatus.textContent = 'Connection error';
        }
    }

    function renderQuestion(q, options, saved) {
        let html = `<div class="question-title">${escapeHtml(q.question_text)}</div>`;

        if (q.type === 'mcq_single' || q.type === 'true_false') {
            const picked = saved && saved.selected_option_id ? parseInt(saved.selected_option_id, 10) : null;
            options.forEach((opt) => {
                const checked = picked === parseInt(opt.id, 10) ? 'checked' : '';
                html += `
                    <label class="quiz-option-label">
                        <input type="radio" name="q_option" value="${opt.id}" ${checked}>
                        <span>${escapeHtml(opt.option_text)}</span>
                    </label>
                `;
            });
        } else if (q.type === 'mcq_multi') {
            let pickedIds = [];
            if (saved && saved.selected_option_ids) {
                try {
                    pickedIds = JSON.parse(saved.selected_option_ids).map(Number);
                } catch (e) {
                    pickedIds = [];
                }
            }
            options.forEach((opt) => {
                const checked = pickedIds.includes(parseInt(opt.id, 10)) ? 'checked' : '';
                html += `
                    <label class="quiz-option-label">
                        <input type="checkbox" name="q_options[]" value="${opt.id}" ${checked}>
                        <span>${escapeHtml(opt.option_text)}</span>
                    </label>
                `;
            });
        } else if (q.type === 'fill_blank') {
            const val = saved && saved.answer_text ? saved.answer_text : '';
            html += `
                <div class="form-group">
                    <input type="text" id="fillBlankInput" value="${escapeHtml(val)}" placeholder="Type your answer here...">
                </div>
            `;
        }

        containerEl.innerHTML = html;

        // Attach auto-save listeners
        containerEl.querySelectorAll('input[type="radio"], input[type="checkbox"]').forEach((input) => {
            input.addEventListener('change', () => saveProgress(true));
        });

        const blankInput = document.getElementById('fillBlankInput');
        if (blankInput) {
            blankInput.addEventListener('input', () => {
                clearTimeout(textDebounce);
                textDebounce = setTimeout(() => saveProgress(true), 450);
            });
        }
    }

    function collectCurrentAnswer() {
        if (!currentQuestion) return {};
        const spent = Math.max(1, Math.round((Date.now() - questionStartTime) / 1000));
        const payload = {
            attempt_id: attemptId,
            question_id: parseInt(currentQuestion.id, 10),
            time_taken_seconds: spent,
            tab_switches: tabSwitches,
            csrf_token: csrfToken
        };

        if (currentQuestion.type === 'mcq_single' || currentQuestion.type === 'true_false') {
            const sel = containerEl.querySelector('input[name="q_option"]:checked');
            payload.selected_option_id = sel ? parseInt(sel.value, 10) : null;
        } else if (currentQuestion.type === 'mcq_multi') {
            const sels = Array.from(containerEl.querySelectorAll('input[name="q_options[]"]:checked'));
            payload.selected_option_ids = sels.map((el) => parseInt(el.value, 10));
        } else if (currentQuestion.type === 'fill_blank') {
            const inp = document.getElementById('fillBlankInput');
            payload.answer_text = inp ? inp.value : '';
        }
        return payload;
    }

    async function saveProgress(includeAnswer = true) {
        if (isSubmitting) return;
        saveStatus.textContent = 'Saving...';

        const payload = includeAnswer
            ? collectCurrentAnswer()
            : { attempt_id: attemptId, tab_switches: tabSwitches, csrf_token: csrfToken };

        try {
            const res = await fetch(saveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (data.expired && data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            if (data.ok) {
                remainingSeconds = data.remaining_seconds;
                saveStatus.textContent = `Saved at ${data.saved_at}`;
            }
        } catch (err) {
            saveStatus.textContent = 'Save failed (retrying...)';
        }
    }

    async function submitQuiz(isAuto = false) {
        if (isSubmitting) return;
        if (!isAuto && !confirm('Are you sure you want to submit your quiz?')) {
            return;
        }
        isSubmitting = true;
        submitBtn.disabled = true;
        saveStatus.textContent = 'Submitting...';

        // Flush current answer before final submit
        if (currentQuestion) {
            await fetch(saveUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                body: JSON.stringify(collectCurrentAnswer())
            }).catch(() => {});
        }

        try {
            const res = await fetch(submitUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                body: JSON.stringify({
                    attempt_id: attemptId,
                    auto_submitted: isAuto ? 1 : 0,
                    tab_switches: tabSwitches,
                    csrf_token: csrfToken
                })
            });
            const data = await res.json();
            if (data.redirect) {
                window.location.href = data.redirect;
            } else {
                isSubmitting = false;
                submitBtn.disabled = false;
                alert(data.error || 'Submission failed.');
            }
        } catch (err) {
            isSubmitting = false;
            submitBtn.disabled = false;
            alert('Network error while submitting.');
        }
    }

    prevBtn.addEventListener('click', async () => {
        if (currentIndex > 0) {
            await saveProgress(true);
            loadQuestion(currentIndex - 1);
        }
    });

    nextBtn.addEventListener('click', async () => {
        if (currentIndex < totalQuestions - 1) {
            await saveProgress(true);
            loadQuestion(currentIndex + 1);
        }
    });

    submitBtn.addEventListener('click', () => submitQuiz(false));

    reportBtn.addEventListener('click', async () => {
        if (!currentQuestion) return;
        const reason = prompt('Describe the issue with this question (min 5 characters):');
        if (!reason || reason.trim().length < 5) return;

        try {
            const res = await fetch(reportUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                body: JSON.stringify({
                    question_id: parseInt(currentQuestion.id, 10),
                    reason: reason.trim(),
                    csrf_token: csrfToken
                })
            });
            const data = await res.json();
            alert(data.message || data.error || 'Report submitted.');
        } catch (err) {
            alert('Could not submit report.');
        }
    });

    // Initial load
    updateTimerUI();
    loadQuestion(0);
})();
