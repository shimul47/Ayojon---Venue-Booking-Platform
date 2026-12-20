/**
 * Shows new messages of an open conversation without reloading the page.
 * Asks the server every 8 seconds, but only while the page is visible.
 *
 * Usage in Blade: <div data-chat="/messages/5" data-last="120"> ...messages... </div>
 */
export function initChat() {
    const box = document.querySelector('[data-chat]');
    if (!box) return;

    box.scrollTop = box.scrollHeight;
    let busy = false;

    const load = async () => {
        if (busy || document.hidden) return;
        busy = true;
        try {
            const response = await fetch(`${box.dataset.chat}?after=${box.dataset.last}`, { headers: { Accept: 'application/json' } });
            if (response.status === 401 || response.status === 403) return clearInterval(timer); // logged out
            if (!response.ok) return;

            const { html, last } = await response.json();
            if (last) {
                const atEnd = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
                box.insertAdjacentHTML('beforeend', html);
                box.dataset.last = last;
                if (atEnd) box.scrollTop = box.scrollHeight; // don't jump while the user reads older messages
            }
        } catch {
            // no connection: try again next time
        } finally {
            busy = false;
        }
    };

    const timer = setInterval(load, 8000);
    document.addEventListener('visibilitychange', load);
}
