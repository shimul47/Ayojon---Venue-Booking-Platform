/**
 * Show a block only when a radio/checkbox/select has a certain value.
 *
 * Usage in Blade:
 *   <input type="radio" name="role" value="owner">
 *   <div data-show-when="role=owner"> ...business name field... </div>
 *
 * Inputs inside a hidden block are disabled, so they are not sent with the form.
 */
export function initConditionals() {
    const blocks = document.querySelectorAll('[data-show-when]');
    if (!blocks.length) return;

    const update = () => {
        blocks.forEach((block) => {
            const [name, expected] = block.dataset.showWhen.split('=');
            const form = block.closest('form') ?? document;
            const field = form.querySelector(`[name="${name}"]:checked, select[name="${name}"]`);
            const visible = field !== null && field.value === expected;

            block.classList.toggle('hidden', !visible);
            block.querySelectorAll('input, select, textarea').forEach((el) => {
                el.disabled = !visible;
            });
        });
    };

    document.addEventListener('change', update);
    update(); // set the right state on page load (e.g. after a failed submit)
}
