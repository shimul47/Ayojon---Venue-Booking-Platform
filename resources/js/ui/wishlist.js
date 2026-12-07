/**
 * Heart buttons: save/unsave a venue without reloading the page.
 * Without JavaScript the form still works (normal POST, then redirect back).
 *
 * Usage in Blade: <form method="POST" action="..." data-wishlist> <button aria-pressed="false">…</button> </form>
 */
export function initWishlist() {
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!form.matches('form[data-wishlist]')) return;

        event.preventDefault();
        const button = form.querySelector('button');
        button.disabled = true;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
            });
            if (!response.ok) throw new Error(response.statusText);

            const { saved } = await response.json();
            button.setAttribute('aria-pressed', String(saved));

            const label = button.querySelector('[data-saved-label]');
            if (label) label.textContent = saved ? label.dataset.savedLabel : label.dataset.unsavedLabel;
        } catch {
            form.submit(); // fall back to a normal page load
        } finally {
            button.disabled = false;
        }
    });
}
