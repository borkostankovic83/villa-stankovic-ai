(() => {
    const forms = document.querySelectorAll('[data-photo-form]');
    const outputWidth = 620;
    const outputHeight = 400;
    const maxSourcePixels = 40000000;

    function resizePhoto(file) {
        return new Promise((resolve, reject) => {
            const imageUrl = URL.createObjectURL(file);
            const image = new Image();

            image.onload = () => {
                URL.revokeObjectURL(imageUrl);
                if (image.naturalWidth * image.naturalHeight > maxSourcePixels) {
                    reject(new Error('This image is too large to process. Choose a smaller image.'));
                    return;
                }

                const canvas = document.createElement('canvas');
                canvas.width = outputWidth;
                canvas.height = outputHeight;
                const context = canvas.getContext('2d');
                if (!context) {
                    reject(new Error('Your browser could not process this image.'));
                    return;
                }

                const outputRatio = outputWidth / outputHeight;
                const sourceRatio = image.naturalWidth / image.naturalHeight;
                let cropWidth = image.naturalWidth;
                let cropHeight = image.naturalHeight;
                if (sourceRatio > outputRatio) {
                    cropWidth = image.naturalHeight * outputRatio;
                } else {
                    cropHeight = image.naturalWidth / outputRatio;
                }
                const cropX = (image.naturalWidth - cropWidth) / 2;
                const cropY = (image.naturalHeight - cropHeight) / 2;

                context.imageSmoothingEnabled = true;
                context.imageSmoothingQuality = 'high';
                context.drawImage(image, cropX, cropY, cropWidth, cropHeight, 0, 0, outputWidth, outputHeight);
                canvas.toBlob((blob) => {
                    if (!blob) {
                        reject(new Error('The image could not be converted. Please choose another file.'));
                        return;
                    }
                    resolve(blob);
                }, 'image/jpeg', 0.86);
            };

            image.onerror = () => {
                URL.revokeObjectURL(imageUrl);
                reject(new Error('This file could not be opened as an image.'));
            };
            image.src = imageUrl;
        });
    }

    forms.forEach((form) => {
        const input = form.querySelector('[data-photo-input]');
        const saveButton = form.querySelector('button[type="submit"]');
        const status = form.querySelector('[data-photo-status]');
        const preview = form.closest('.admin-facility-card').querySelector('[data-facility-preview]');
        let previewUrl = '';

        input.addEventListener('change', () => {
            const file = input.files[0];
            saveButton.disabled = !file;
            status.textContent = file ? `${file.name} selected. Save to replace this photo.` : 'JPG, PNG or WebP · up to 8 MB';
            status.classList.remove('admin-photo-status--error');

            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = '';
            }
            if (file) {
                previewUrl = URL.createObjectURL(file);
                preview.src = previewUrl;
            }
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const file = input.files[0];
            if (!file) {
                status.textContent = 'Choose a photo first.';
                status.classList.add('admin-photo-status--error');
                return;
            }
            if (file.size > 8 * 1024 * 1024) {
                status.textContent = 'Choose an image smaller than 8 MB.';
                status.classList.add('admin-photo-status--error');
                return;
            }

            saveButton.disabled = true;
            input.disabled = true;
            status.textContent = 'Preparing and uploading photo…';
            status.classList.remove('admin-photo-status--error');

            try {
                const resizedPhoto = await resizePhoto(file);
                if (resizedPhoto.size > 2 * 1024 * 1024) {
                    throw new Error('The processed photo is too large. Choose a smaller image.');
                }

                const formData = new FormData();
                formData.append('csrf_token', form.elements.csrf_token.value);
                formData.append('facility_id', form.elements.facility_id.value);
                formData.append('photo', resizedPhoto, 'facility-photo.jpg');
                const response = await fetch('save-facility-photo.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    body: formData,
                });
                const result = await response.json();
                if (!response.ok || !result.success || typeof result.image_url !== 'string') {
                    throw new Error(result.message || 'The server could not save this photo.');
                }

                preview.src = result.image_url;
                status.textContent = 'Photo updated.';
                input.value = '';
                if (previewUrl) {
                    URL.revokeObjectURL(previewUrl);
                    previewUrl = '';
                }
            } catch (error) {
                status.textContent = error instanceof Error ? error.message : 'The photo could not be saved.';
                status.classList.add('admin-photo-status--error');
            } finally {
                saveButton.disabled = true;
                input.disabled = false;
            }
        });
    });

    const createForm = document.querySelector('[data-facility-create-form]');
    if (createForm) {
        const input = createForm.querySelector('[data-new-facility-photo]');
        const saveButton = createForm.querySelector('[data-create-facility-save]');
        const status = createForm.querySelector('[data-create-facility-status]');
        const preview = document.querySelector('[data-new-facility-preview]');
        let previewUrl = '';

        input.addEventListener('change', () => {
            const file = input.files[0];
            saveButton.disabled = !file;
            status.textContent = file ? `${file.name} selected. Add the facility to save it.` : 'JPG, PNG or WebP · up to 8 MB';
            status.classList.remove('admin-photo-status--error');

            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = '';
            }
            if (file) {
                previewUrl = URL.createObjectURL(file);
                preview.src = previewUrl;
                preview.hidden = false;
            } else {
                preview.hidden = true;
            }
        });

        createForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const file = input.files[0];
            if (!file) {
                status.textContent = 'Choose a photo first.';
                status.classList.add('admin-photo-status--error');
                return;
            }
            if (file.size > 8 * 1024 * 1024) {
                status.textContent = 'Choose an image smaller than 8 MB.';
                status.classList.add('admin-photo-status--error');
                return;
            }

            saveButton.disabled = true;
            input.disabled = true;
            status.textContent = 'Preparing and uploading photo…';
            status.classList.remove('admin-photo-status--error');

            try {
                const resizedPhoto = await resizePhoto(file);
                if (resizedPhoto.size > 2 * 1024 * 1024) {
                    throw new Error('The processed photo is too large. Choose a smaller image.');
                }

                const formData = new FormData(createForm);
                formData.delete('photo');
                formData.append('photo', resizedPhoto, 'facility-photo.jpg');
                const response = await fetch('create-facility.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    body: formData,
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'The facility could not be created.');
                }

                window.location.assign('facilities.php?saved=1');
            } catch (error) {
                status.textContent = error instanceof Error ? error.message : 'The facility could not be created.';
                status.classList.add('admin-photo-status--error');
            } finally {
                input.disabled = false;
                saveButton.disabled = false;
            }
        });
    }
})();
