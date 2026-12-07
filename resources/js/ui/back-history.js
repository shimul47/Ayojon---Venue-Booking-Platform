/**
 * Some browsers keep a whole page in memory ("back/forward cache") and show it again
 * on Back without asking the server. If that happens on a page that was shown to a
 * logged-in user (<body data-auth>), reload it: the server then decides what to show
 * and sends a logged-out visitor to the login page.
 */
export function initBackHistoryGuard() {
    window.addEventListener('pageshow', (event) => {
        if (event.persisted && document.body.hasAttribute('data-auth')) {
            window.location.reload();
        }
    });
}
