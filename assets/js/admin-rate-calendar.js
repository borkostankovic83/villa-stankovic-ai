(() => {
    const calendar = document.querySelector('[data-rate-calendar]');
    const form = document.querySelector('[data-rate-form]');
    if (!(calendar instanceof HTMLElement) || !(form instanceof HTMLFormElement)) {
        return;
    }

    const startDate = form.elements.namedItem('start_date');
    const endDate = form.elements.namedItem('end_date');
    const status = form.querySelector('[data-rate-selection-status]');
    if (!(startDate instanceof HTMLInputElement) || !(endDate instanceof HTMLInputElement) || !(status instanceof HTMLElement)) {
        return;
    }

    const updateSelection = () => {
        const start = startDate.value;
        const end = endDate.value || start;
        calendar.querySelectorAll('[data-rate-date]').forEach((day) => {
            const date = day.dataset.rateDate || '';
            const selected = start !== '' && date >= start && date <= end;
            day.classList.toggle('is-rate-selected', selected);
            day.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });

        if (start === '') {
            status.textContent = 'Click a start date, then an end date. Use the date fields for ranges across months.';
        } else if (endDate.value === '') {
            status.textContent = 'Start date selected: ' + start + '. Click an end date or choose it below.';
        } else {
            status.textContent = 'Selected period: ' + start + ' to ' + endDate.value + '.';
        }
    };

    calendar.addEventListener('click', (event) => {
        const day = event.target instanceof Element ? event.target.closest('[data-rate-date]') : null;
        if (!(day instanceof HTMLButtonElement)) {
            return;
        }

        const selectedDate = day.dataset.rateDate || '';
        if (startDate.value === '' || endDate.value !== '' || selectedDate < startDate.value) {
            startDate.value = selectedDate;
            endDate.value = '';
        } else {
            endDate.value = selectedDate;
        }
        updateSelection();
    });

    startDate.addEventListener('input', updateSelection);
    endDate.addEventListener('input', updateSelection);
    updateSelection();
})();
