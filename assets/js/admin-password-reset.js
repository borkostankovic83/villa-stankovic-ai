(() => {
    const form = document.querySelector('[data-reset-form]');
    const error = document.querySelector('[data-reset-link-error]');
    if (!(form instanceof HTMLFormElement) || !(error instanceof HTMLElement)) return;
    const token = form.elements.namedItem('token');
    if (!(token instanceof HTMLInputElement)) return;
    if (location.hash) {
        token.value = location.hash.slice(1);
        history.replaceState(null, '', location.pathname);
    }
    if (!/^[a-f0-9]{64}$/.test(token.value)) {
        error.hidden = false;
        form.querySelector('button[type="submit"]').disabled = true;
    }
})();
