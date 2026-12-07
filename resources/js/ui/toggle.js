/**
 * Show/hide toggles without any library.
 *
 * Usage in Blade:
 *   <button data-toggle="#mobile-menu" aria-expanded="false">Menu</button>
 *   <nav id="mobile-menu" class="hidden">...</nav>
 *
 * Clicking the button adds/removes the "hidden" class on the target
 * and keeps aria-expanded in sync for screen readers.
 * Add data-close-outside to the button for dropdowns that should close
 * when the user clicks anywhere else.
 */
export function initToggles() {
    document.querySelectorAll('[data-toggle]').forEach((button) => {
        const target = document.querySelector(button.dataset.toggle);
        if (!target) return;

        const setOpen = (open) => {
            target.classList.toggle('hidden', !open);
            button.setAttribute('aria-expanded', String(open));
        };

        button.addEventListener('click', (event) => {
            event.stopPropagation();
            setOpen(target.classList.contains('hidden'));
        });

        if (button.hasAttribute('data-close-outside')) {
            document.addEventListener('click', (event) => {
                if (!target.contains(event.target)) setOpen(false);
            });
        }
    });
}
