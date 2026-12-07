/**
 * Submit the form as soon as a field changes (e.g. the "Sort by" select).
 *
 * Usage in Blade:
 *   <select name="sort" form="filters" data-autosubmit>...</select>
 */
export function initAutosubmit() {
    document.querySelectorAll('[data-autosubmit]').forEach((field) => {
        field.addEventListener('change', () => field.form?.requestSubmit());
    });
}
