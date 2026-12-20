/**
 * Live price estimate on the booking form for hourly spaces.
 * The server calculates the real amounts; this only previews them.
 *
 * Usage in Blade:
 *   <form data-booking-estimate data-rate="4000" data-dp-type="percent" data-dp-value="20" data-dp-min-percent="5">
 *   (the down payment is never less than data-dp-min-percent of the total: the commission)
 *     <select name="start_time" data-estimate-input> <select name="end_time" data-estimate-input>
 *     <p data-estimate class="hidden"><span data-estimate-hours></span> <span data-estimate-total></span> <span data-estimate-dp></span></p>
 */
const taka = (amount) => '৳' + Math.round(amount).toLocaleString('en-US');
const minutes = (time) => {
    const [h, m] = time.split(':').map(Number);
    return h * 60 + m;
};

export function initBookingEstimate() {
    document.querySelectorAll('form[data-booking-estimate]').forEach((form) => {
        const box = form.querySelector('[data-estimate]');
        const start = form.querySelector('[name="start_time"]');
        const end = form.querySelector('[name="end_time"]');
        if (!box || !start || !end) return;

        const update = () => {
            const hours = start.value && end.value ? (minutes(end.value) - minutes(start.value)) / 60 : 0;
            box.classList.toggle('hidden', hours <= 0);
            if (hours <= 0) return;

            const total = hours * Number(form.dataset.rate);
            const value = Number(form.dataset.dpValue);
            const chosen = form.dataset.dpType === 'percent' ? (total * value) / 100 : value;
            const downPayment = Math.min(Math.max(chosen, (total * Number(form.dataset.dpMinPercent || 0)) / 100), total);

            box.querySelector('[data-estimate-hours]').textContent = hours;
            box.querySelector('[data-estimate-total]').textContent = taka(total);
            box.querySelector('[data-estimate-dp]').textContent = taka(downPayment);
        };

        form.querySelectorAll('[data-estimate-input]').forEach((el) => el.addEventListener('change', update));
        update();
    });
}
