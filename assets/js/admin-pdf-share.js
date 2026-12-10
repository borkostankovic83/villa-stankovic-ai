(() => {
    let sharing = false;

    document.addEventListener('click', async (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-pdf-share]') : null;
        if (!(button instanceof HTMLButtonElement)) {
            return;
        }
        event.preventDefault();
        if (sharing) {
            return;
        }

        const status = document.querySelector('[data-pdf-share-status]');
        const pdfUrl = button.dataset.pdfUrl || '';
        const name = button.dataset.pdfName || 'document';
        const label = button.dataset.pdfLabel || 'document';
        const safeName = name.replace(/[^a-z0-9._-]/gi, '-');
        const originalLabel = button.textContent;
        sharing = true;
        button.disabled = true;
        button.textContent = 'Preparing PDF…';

        try {
            const response = await fetch(pdfUrl, {
                credentials: 'same-origin',
                headers: { Accept: 'application/pdf' }
            });
            if (!response.ok) {
                throw new Error('The PDF could not be prepared.');
            }
            if (!response.headers.get('content-type')?.toLowerCase().includes('application/pdf')) {
                throw new Error('Your admin session may have expired. Reload the page and try again.');
            }
            const pdfBlob = await response.blob();
            const pdfFile = new File([pdfBlob], safeName + '.pdf', { type: 'application/pdf' });
            let canShareFile = false;
            if (typeof navigator.share === 'function' && typeof navigator.canShare === 'function') {
                try {
                    canShareFile = navigator.canShare({ files: [pdfFile] });
                } catch {
                    canShareFile = false;
                }
            }
            if (canShareFile) {
                button.textContent = 'Opening share options…';
                if (status instanceof HTMLElement) {
                    status.textContent = 'Choose Viber or an email app in the share sheet.';
                }
                await navigator.share({
                    files: [pdfFile],
                    title: 'Villa Stankovic ' + label,
                    text: 'Your ' + label + ' from Villa Stankovic.'
                });
                if (status instanceof HTMLElement) {
                    status.textContent = 'Share sheet closed.';
                }
            } else {
                const objectUrl = URL.createObjectURL(pdfBlob);
                const link = document.createElement('a');
                link.href = objectUrl;
                link.download = safeName + '.pdf';
                document.body.append(link);
                link.click();
                link.remove();
                window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
                if (status instanceof HTMLElement) {
                    status.textContent = 'PDF downloaded. Attach it in Viber or an email to share.';
                }
            }
        } catch (error) {
            if (status instanceof HTMLElement) {
                status.textContent = error instanceof Error && error.name === 'AbortError'
                    ? 'Sharing canceled.'
                    : error instanceof Error && error.message !== ''
                        ? error.message
                        : 'The PDF could not be shared.';
            }
        } finally {
            sharing = false;
            button.disabled = false;
            button.textContent = originalLabel;
        }
    });

    document.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-pdf-print]') : null;
        if (button) {
            event.preventDefault();
            window.print();
        }
    });
})();
