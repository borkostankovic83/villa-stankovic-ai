document.addEventListener('change', function (event) {
    const select = event.target;
    if (select instanceof HTMLSelectElement && select.matches('[data-auto-submit]') && select.form) {
        select.form.requestSubmit();
    }
});
