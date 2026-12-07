/**
 * Copy text (e.g. the page link) to the clipboard.
 *
 * Usage in Blade:
 *   <button type="button" data-copy="https://..." data-copied-label="Link copied"><span>Share</span></button>
 */
export function initCopyButtons() {
    document.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            const label = button.querySelector('span') ?? button;
            const original = label.textContent;

            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                label.textContent = button.dataset.copiedLabel ?? 'Copied';
            } catch {
                window.prompt('Copy this link:', button.dataset.copy);
                return;
            }

            setTimeout(() => (label.textContent = original), 2000);
        });
    });
}
