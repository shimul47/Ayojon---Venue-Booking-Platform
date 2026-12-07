/**
 * Preset for visitors who are not logged in: kept in this browser (localStorage).
 * Logged-in customers don't use this file; their preset is saved on the server.
 *
 * Stored value: { query: "city=1&guests=300&…", active: true }
 * When the preset is on, the home page is opened as "/?<query>&from_preset=1".
 */
const KEY = 'ayojon.preset';

function readPreset() {
    try {
        return JSON.parse(localStorage.getItem(KEY));
    } catch {
        return null;
    }
}

function savePreset(preset) {
    localStorage.setItem(KEY, JSON.stringify(preset));
}

function presetUrl(home, query) {
    return `${home}?${query}${query ? '&' : ''}from_preset=1`;
}

/** The preset form (/preset) for visitors. */
function initPresetForm(form) {
    const saved = readPreset();

    // Fill the form from the saved preset.
    if (saved) {
        new URLSearchParams(saved.query).forEach((value, name) => {
            form.querySelectorAll(`[name="${CSS.escape(name)}"]`).forEach((field) => {
                if (field.type === 'checkbox') field.checked = field.checked || field.value === value;
                else field.value = value;
            });
        });

        const deleteWrap = document.querySelector('[data-guest-preset-delete-wrap]');
        deleteWrap?.classList.remove('hidden');
        deleteWrap?.querySelector('[data-preset-delete]')?.addEventListener('click', () => {
            if (!window.confirm('Delete your preset?')) return;
            localStorage.removeItem(KEY);
            window.location.href = `${form.dataset.home}?filtered=1`;
        });
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        const params = new URLSearchParams();
        new FormData(form).forEach((value, name) => {
            if (name !== '_token' && String(value).trim() !== '') params.append(name, String(value).trim());
        });

        const query = params.toString();
        savePreset({ query, active: true });
        window.location.href = presetUrl(form.dataset.home, query);
    });
}

/** The preset bar on the home page for visitors. */
function initPresetBar(bar) {
    const home = bar.dataset.home;
    const saved = readPreset();

    bar.querySelector('[data-preset-off]')?.addEventListener('click', () => {
        if (saved) savePreset({ ...saved, active: false });
        window.location.href = `${home}?filtered=1`;
    });

    bar.querySelector('[data-preset-on]')?.addEventListener('click', () => {
        savePreset({ ...saved, active: true });
        window.location.href = presetUrl(home, saved.query);
    });

    // Plain home page with the preset on: show the matching venues straight away.
    if (saved?.active && window.location.search === '') {
        window.location.replace(presetUrl(home, saved.query));
        return;
    }

    const state = saved ? 'saved' : 'none';
    const part = bar.querySelector(`[data-when="${state}"]`);
    if (part) part.hidden = false;
}

export function initPreset() {
    const form = document.querySelector('form[data-guest-preset]');
    if (form) initPresetForm(form);

    const bar = document.querySelector('[data-guest-preset-bar]');
    if (bar) initPresetBar(bar);
}
