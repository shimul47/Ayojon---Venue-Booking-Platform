/**
 * Add/remove rows of a form, e.g. the time slots of a space.
 *
 * Usage in Blade:
 *   <div data-repeater>
 *       <div data-repeater-list> ...existing rows, each with data-repeater-row... </div>
 *       <template data-repeater-template> one empty row using __INDEX__ in the input names </template>
 *       <button type="button" data-repeater-add>+ Add slot</button>
 *   </div>
 * A button with data-repeater-remove inside a row removes that row.
 * __INDEX__ is replaced with a unique number so every row gets its own name, e.g. slots[1712345][name].
 */
export function initRepeaters() {
    document.querySelectorAll('[data-repeater]').forEach((repeater) => {
        const list = repeater.querySelector('[data-repeater-list]');
        const template = repeater.querySelector('[data-repeater-template]');
        const addButton = repeater.querySelector('[data-repeater-add]');
        if (!list || !template || !addButton) return;

        addButton.addEventListener('click', () => {
            const html = template.innerHTML.replaceAll('__INDEX__', String(Date.now()));
            list.insertAdjacentHTML('beforeend', html);
            list.lastElementChild?.querySelector('input')?.focus();
        });

        // One listener for all remove buttons, including rows added later.
        list.addEventListener('click', (event) => {
            const removeButton = event.target.closest('[data-repeater-remove]');
            if (removeButton) removeButton.closest('[data-repeater-row]')?.remove();
        });
    });
}
