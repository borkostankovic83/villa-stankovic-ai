(() => {
    const dialog = document.querySelector('.admin-inquiry-dialog');
    if (dialog && typeof dialog.showModal === 'function') {
        const photoId = dialog.querySelector('input[name="photo_id"]');
        document.querySelectorAll('[data-room-photo-remove]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                photoId.value = form.elements.photo_id.value;
                dialog.showModal();
            });
        });
        dialog.querySelector('[data-room-photo-cancel]').addEventListener('click', () => dialog.close());
    }
    const upload = document.querySelector('.admin-room-upload');
    upload?.addEventListener('submit', (event) => {
        if (upload.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }
        upload.dataset.submitting = 'true';
    });
})();
