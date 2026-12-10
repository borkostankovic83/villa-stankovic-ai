(() => {
    const form = document.querySelector('[data-invoice-form]');
    const list = document.querySelector('[data-invoice-room-list]');
    const template = document.querySelector('[data-invoice-room-template]');
    if (!(form instanceof HTMLFormElement) || !(list instanceof HTMLElement) || !(template instanceof HTMLTemplateElement)) {
        return;
    }

    const addButton = form.querySelector('[data-invoice-add-room]');
    const startDate = form.querySelector('[name="start_date"]');
    const endDate = form.querySelector('[name="end_date"]');
    const dayCount = form.querySelector('[data-invoice-night-count]');
    const paymentPlan = form.querySelector('[name="payment_percent"]');
    const paymentPlanHint = form.querySelector('[data-payment-plan-hint]');

    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = 'true';
    });

    const updateDays = () => {
        if (!(startDate instanceof HTMLInputElement) || !(endDate instanceof HTMLInputElement) || !(dayCount instanceof HTMLElement)) {
            return;
        }
        if (!startDate.value || !endDate.value) {
            dayCount.textContent = '—';
            return;
        }

        const start = new Date(startDate.value + 'T12:00:00');
        const end = new Date(endDate.value + 'T12:00:00');
        const nights = Math.round((end.getTime() - start.getTime()) / 86400000);
        dayCount.textContent = nights > 0 ? String(nights) : '—';
    };

    const updatePaymentPlanHint = () => {
        if (!(paymentPlan instanceof HTMLSelectElement) || !(paymentPlanHint instanceof HTMLElement)) {
            return;
        }
        paymentPlanHint.textContent = paymentPlan.value === '50'
            ? 'The remaining balance is due at check-in.'
            : 'The full amount is due within the stated payment deadline.';
    };

    addButton?.addEventListener('click', () => {
        list.append(template.content.cloneNode(true));
        list.querySelector('.admin-invoice-room-entry:last-child select')?.focus();
    });

    list.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-invoice-remove-room]') : null;
        if (button) {
            button.closest('.admin-invoice-room-entry')?.remove();
        }
    });

    startDate?.addEventListener('change', () => {
        if (startDate instanceof HTMLInputElement && endDate instanceof HTMLInputElement) {
            endDate.min = startDate.value;
            if (endDate.value && endDate.value <= startDate.value) {
                endDate.value = '';
            }
        }
        updateDays();
    });
    endDate?.addEventListener('change', updateDays);
    paymentPlan?.addEventListener('change', updatePaymentPlanHint);
    updateDays();
    updatePaymentPlanHint();
})();
