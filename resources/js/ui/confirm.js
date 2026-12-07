/**
 * Ask before submitting a dangerous form (delete, remove...).
 *
 * Usage in Blade:
 *   <form method="POST" action="..." data-confirm="Delete this photo?">
 */
export function initConfirms() {
    document.addEventListener('submit', (event) => {
        const message = event.target.dataset?.confirm;
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });
}
