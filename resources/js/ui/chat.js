/**
 * The message form: Enter sends, Shift + Enter starts a new line. In an open conversation the message is sent
 * without reloading the page, and new messages appear by themselves: it asks the server every 8 seconds, but
 * only while the page is visible.
 *
 * Usage in Blade:
 *   <div data-chat="/messages/5" data-last="120"> ...messages... </div>
 *   <form data-chat-form> <textarea name="body"> ... <p data-chat-error class="hidden"> </form>
 */
export function initChat() {
    const form = document.querySelector('[data-chat-form]');
    const box = document.querySelector('[data-chat]');
    if (form) sendWithEnter(form);
    if (!box) return; // a new conversation: the form is sent the normal way

    box.scrollTop = box.scrollHeight;
    let queue = Promise.resolve();

    const load = async (toEnd = false) => {
        try {
            const response = await fetch(`${box.dataset.chat}?after=${box.dataset.last}`, { headers: { Accept: 'application/json' } });
            if (response.status === 401 || response.status === 403) return clearInterval(timer); // logged out
            if (!response.ok) return;

            const { html, last } = await response.json();
            if (last) {
                const atEnd = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
                box.insertAdjacentHTML('beforeend', html);
                box.dataset.last = last;
                if (atEnd || toEnd) box.scrollTop = box.scrollHeight; // don't jump while the user reads older messages
            }
        } catch {
            // no connection: try again next time
        }
    };
    // One after the other, or the same message could be added twice.
    const loadNext = (toEnd) => (queue = queue.then(() => load(toEnd)));
    const loadIfVisible = () => document.hidden || loadNext();

    const timer = setInterval(loadIfVisible, 8000);
    document.addEventListener('visibilitychange', loadIfVisible);
    if (form) sendInPlace(form, () => loadNext(true));
}

function sendWithEnter(form) {
    form.elements.body.addEventListener('keydown', (event) => {
        // isComposing: Enter only picks a word, e.g. on a Bangla keyboard.
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing) return;
        event.preventDefault();
        if (!event.repeat && form.elements.body.value.trim()) form.requestSubmit();
    });

    let sent = false;
    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        if (sent) event.preventDefault(); // pressed twice while the page loads
        sent = true;
    });
}

function sendInPlace(form, showNew) {
    const error = form.querySelector('[data-chat-error]');
    const button = form.querySelector('button');
    let sending = false;

    // Before the listener of sendWithEnter, which then leaves this form alone.
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (sending) return;
        sending = button.disabled = true;
        error.classList.add('hidden');
        const text = form.elements.body.value;

        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
            if (!response.ok) {
                const problem = response.status === 422 ? (await response.json()).message : null;
                throw new Error(problem ?? (response.status === 429 ? 'Too many messages at once. Please wait a minute.' : 'Your message was not sent. Please reload the page and try again.'));
            }
            const typedMeanwhile = form.elements.body.value.slice(text.length);
            form.reset();
            form.elements.body.value = typedMeanwhile;
            await showNew();
        } catch (problem) {
            error.textContent = problem instanceof TypeError ? 'No connection. Your message was not sent.' : problem.message;
            error.classList.remove('hidden');
        } finally {
            sending = button.disabled = false;
            form.elements.body.focus();
        }
    }, { capture: true });
}
