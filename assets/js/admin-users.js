(() => {
    const form = document.querySelector('[data-avatar-form]');
    if (!(form instanceof HTMLFormElement)) return;
    const input = form.elements.namedItem('photo');
    const error = form.querySelector('[data-avatar-error]');
    const button = form.querySelector('button[type="submit"]');
    if (!(input instanceof HTMLInputElement) || !(error instanceof HTMLElement) || !(button instanceof HTMLButtonElement)) return;
    let prepared = false;
    form.addEventListener('submit', async (event) => {
        if (prepared) return;
        event.preventDefault();
        const file = input.files?.[0];
        if (!file) return;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 20 * 1024 * 1024) {
            error.textContent = 'Choose a JPEG, PNG or WebP under 20 MB.';
            return;
        }
        error.textContent = '';
        button.disabled = true;
        let url;
        try {
            url = URL.createObjectURL(file);
            const image = new Image();
            image.src = url;
            await image.decode();
            if (image.naturalWidth < 100 || image.naturalHeight < 100 || image.naturalWidth > 12000 || image.naturalHeight > 12000) {
                throw new Error('Choose a photo between 100 and 12,000 pixels on each side.');
            }
            const canvas = document.createElement('canvas');
            canvas.width = 400;
            canvas.height = 400;
            const context = canvas.getContext('2d');
            if (!context) throw new Error('The photo could not be resized in this browser.');
            const size = Math.min(image.naturalWidth, image.naturalHeight);
            context.drawImage(image, (image.naturalWidth - size) / 2, (image.naturalHeight - size) / 2, size, size, 0, 0, 400, 400);
            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
            if (!blob || blob.size > 512 * 1024) throw new Error('The resized photo is too large.');
            const files = new DataTransfer();
            files.items.add(new File([blob], 'profile.jpg', {type: 'image/jpeg'}));
            input.files = files.files;
            prepared = true;
            button.disabled = false;
            form.requestSubmit(button);
        } catch (exception) {
            error.textContent = exception instanceof Error ? exception.message : 'The photo could not be resized.';
            button.disabled = false;
        } finally {
            if (url) URL.revokeObjectURL(url);
        }
    });
})();
