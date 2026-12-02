/*
 * EAMS front-end entry. Bootstrap 5 behaviour (navbar collapse, offcanvas,
 * modals, dropdowns). No business logic lives in JavaScript — every rule is
 * enforced on the server.
 */
import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

// Forms or submit buttons marked data-confirm="message" ask before submitting (e.g. delete).
// A convenience only: the server still enforces every rule.
document.addEventListener('submit', (event) => {
    const form = event.target;
    const message = event.submitter?.dataset.confirm ?? (form instanceof HTMLFormElement ? form.dataset.confirm : undefined);
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

// Buttons marked data-print open the browser's print dialog (membership card).
document.querySelectorAll('[data-print]').forEach((button) => {
    button.addEventListener('click', () => window.print());
});

// Rich text (manifesto): a small editor on top of a textarea. Only formatting
// the server keeps; the server sanitizes everything again (ManifestoHtml).
// Without JavaScript the textarea itself is used.
document.querySelectorAll('textarea[data-rich-text]').forEach((textarea) => {
    const labels = JSON.parse(textarea.dataset.labels);
    const label = document.querySelector(`label[for="${textarea.id}"]`);
    const editor = document.createElement('div');
    editor.className = 'form-control eams-editor';
    editor.contentEditable = 'true';
    editor.setAttribute('role', 'textbox');
    editor.setAttribute('aria-multiline', 'true');
    if (label) {
        label.id = label.id || `${textarea.id}-label`;
        editor.setAttribute('aria-labelledby', label.id);
        label.addEventListener('click', () => editor.focus());
    }
    editor.innerHTML = textarea.value; // always sanitized by the server: ManifestoHtml::fromInput() in the view

    const toolbar = document.createElement('div');
    toolbar.className = 'btn-toolbar gap-1 mb-1';
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', textarea.dataset.toolbarLabel);
    const commands = [['bold', 'type-bold'], ['italic', 'type-italic'], ['underline', 'type-underline'], ['bullets', 'list-ul'], ['numbers', 'list-ol']];
    const names = { bullets: 'insertUnorderedList', numbers: 'insertOrderedList' };
    commands.forEach(([command, icon]) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-outline-secondary btn-sm';
        button.title = labels[command];
        button.setAttribute('aria-label', labels[command]);
        button.innerHTML = `<i class="bi bi-${icon}" aria-hidden="true"></i>`;
        button.addEventListener('mousedown', (event) => event.preventDefault()); // keep the selection
        button.addEventListener('click', () => {
            editor.focus();
            document.execCommand('styleWithCSS', false, false);
            document.execCommand(names[command] ?? command);
            textarea.value = editor.innerHTML;
        });
        toolbar.append(button);
    });

    editor.addEventListener('input', () => { textarea.value = editor.innerHTML; });
    editor.addEventListener('paste', (event) => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });
    editor.addEventListener('drop', (event) => event.preventDefault());
    textarea.hidden = true;
    textarea.before(toolbar, editor);
});

// Nomination form: show only the posts of the chosen election, and the fee.
document.querySelectorAll('select[data-post-select]').forEach((posts) => {
    const elections = document.getElementById(posts.dataset.postSelect);
    const fee = document.getElementById(posts.dataset.feeTarget);
    const refresh = () => {
        [...posts.options].forEach((option) => {
            const other = option.dataset.election !== undefined && option.dataset.election !== elections.value;
            option.hidden = other;
            option.disabled = other;
            if (other && option.selected) {
                posts.value = '';
            }
        });
        fee.textContent = posts.selectedOptions[0]?.dataset.fee ?? '—';
    };
    elections.addEventListener('change', refresh);
    posts.addEventListener('change', refresh);
    refresh();
});

// Forms marked data-once are sent once: no double click. The server treats a
// repeated submission as the same one anyway.
document.querySelectorAll('form[data-once]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (form.dataset.sent === '1') {
            event.preventDefault();
            return;
        }
        form.dataset.sent = '1';
        form.querySelectorAll('button[type="submit"]').forEach((button) => { button.setAttribute('aria-disabled', 'true'); });
    });
});

// Voting session (Phase 18): tells the server that the voter is still there —
// nothing else — and leaves the page when the session has ended, so that no
// ballot stays on the screen.
document.querySelectorAll('[data-voting-timer]').forEach((timer) => {
    const warning = timer.querySelector('[data-voting-warning]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let endsAt = Date.now() + Number(timer.dataset.seconds) * 1000;
    let lastSign = Date.now();

    const stay = async () => {
        lastSign = Date.now();
        try {
            const response = await fetch(timer.dataset.stay, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' });
            const { seconds } = await response.json();
            endsAt = Date.now() + (Number(seconds) || 0) * 1000;
        } catch (error) {
            // Offline: the session simply runs out.
        }
    };
    ['click', 'keydown', 'scroll', 'touchstart'].forEach((name) => {
        document.addEventListener(name, () => {
            if (Date.now() - lastSign > 45000) {
                stay();
            }
        }, { passive: true });
    });

    setInterval(() => {
        const left = endsAt - Date.now();
        if (left <= 0) {
            window.location.replace(timer.dataset.ended);
        }
        const show = left < 60000;
        if (warning.hidden === show) {
            warning.hidden = !show;
            warning.textContent = show ? timer.dataset.warning : '';
        }
    }, 1000);
});

// A ballot that the browser kept in memory is not shown again.
window.addEventListener('pageshow', (event) => {
    const timer = document.querySelector('[data-voting-timer]');
    if (event.persisted && timer) {
        window.location.replace(timer.dataset.ended);
    }
});

// Payment checkout (Phase 7). The provider's widget is loaded only on the
// checkout page. It returns signed ids, which are posted to the server; the
// server verifies them with the provider before anything is marked paid.
const loadScript = (src) => new Promise((resolve, reject) => {
    if (window.Razorpay) {
        resolve();
        return;
    }
    const script = document.createElement('script');
    script.src = src;
    script.onload = () => resolve();
    script.onerror = () => reject(new Error('Payment script could not be loaded.'));
    document.head.appendChild(script);
});

document.querySelectorAll('[data-payment-checkout]').forEach((button) => {
    button.addEventListener('click', async () => {
        const successForm = document.getElementById(button.dataset.successForm);
        const checkForm = document.getElementById(button.dataset.failureForm);
        const options = JSON.parse(button.dataset.options);

        button.disabled = true;
        try {
            await loadScript(button.dataset.script);
        } catch (error) {
            button.disabled = false;
            return;
        }

        options.handler = (response) => {
            successForm.elements.razorpay_payment_id.value = response.razorpay_payment_id;
            successForm.elements.razorpay_order_id.value = response.razorpay_order_id;
            successForm.elements.razorpay_signature.value = response.razorpay_signature;
            successForm.submit();
        };
        options.modal = { ondismiss: () => { button.disabled = false; } };

        const checkout = new window.Razorpay(options);
        checkout.on('payment.failed', () => checkForm.submit());
        checkout.open();
    });
});
