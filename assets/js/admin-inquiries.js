(() => {
    const dialog = document.querySelector('.admin-inquiry-dialog');
    if (dialog && typeof dialog.showModal === 'function') {
        const inquiryId = dialog.querySelector('input[name="inquiry_id"]');
        document.querySelectorAll('[data-inquiry-delete]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                inquiryId.value = form.elements.inquiry_id.value;
                dialog.showModal();
            });
        });
        dialog.querySelector('[data-inquiry-cancel]').addEventListener('click', () => dialog.close());
    }

    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        document.querySelectorAll('[data-copy-email]').forEach((button) => {
            button.hidden = false;
            button.addEventListener('click', async () => {
                const feedback = button.closest('.admin-inquiry').querySelector('.admin-inquiry__feedback');
                try {
                    await navigator.clipboard.writeText(button.dataset.copyEmail);
                    feedback.textContent = 'Email address copied.';
                } catch {
                    feedback.textContent = 'Could not copy the address. Please select and copy it above.';
                }
            });
        });
    }
})();
