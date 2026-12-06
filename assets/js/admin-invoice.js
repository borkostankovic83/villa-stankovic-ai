(() => {
    let sharingInvoice = false;

    document.addEventListener('click', async (event) => {
        const shareButton = event.target instanceof Element
            ? event.target.closest('[data-invoice-share]')
            : null;
        if (!(shareButton instanceof HTMLButtonElement)) {
            return;
        }
        event.preventDefault();
        if (sharingInvoice) {
            return;
        }

        const status = document.querySelector('[data-invoice-share-status]');
        const invoiceNumber = shareButton.dataset.invoiceNumber || 'invoice';
        const pdfUrl = shareButton.dataset.pdfUrl || '';
        sharingInvoice = true;
        shareButton.disabled = true;
        const originalLabel = shareButton.textContent;
        shareButton.textContent = 'Preparing PDF…';

        try {
            const response = await fetch(pdfUrl, {
                credentials: 'same-origin',
                headers: { Accept: 'application/pdf' }
            });
            if (!response.ok) {
                throw new Error('The invoice PDF could not be prepared.');
            }
            if (!response.headers.get('content-type')?.toLowerCase().includes('application/pdf')) {
                throw new Error('Your admin session may have expired. Reload the invoice and try again.');
            }

            const pdfBlob = await response.blob();
            const safeNumber = invoiceNumber.replace(/[^a-z0-9._-]/gi, '-');
            const pdfFile = new File([pdfBlob], safeNumber + '.pdf', { type: 'application/pdf' });
            let canShareFile = false;
            if (typeof navigator.share === 'function' && typeof navigator.canShare === 'function') {
                try {
                    canShareFile = navigator.canShare({ files: [pdfFile] });
                } catch (error) {
                    canShareFile = false;
                }
            }
            if (canShareFile && typeof navigator.share === 'function') {
                shareButton.textContent = 'Opening share options…';
                if (status instanceof HTMLElement) {
                    status.textContent = "Choose Viber in the phone's share sheet to send the PDF.";
                }
                await navigator.share({
                    files: [pdfFile],
                    title: 'Villa Stankovic invoice ' + invoiceNumber,
                    text: 'Invoice ' + invoiceNumber + ' from Villa Stankovic.'
                });
                if (status instanceof HTMLElement) {
                    status.textContent = 'Share sheet closed.';
                }
            } else {
                const objectUrl = URL.createObjectURL(pdfBlob);
                const downloadLink = document.createElement('a');
                downloadLink.href = objectUrl;
                downloadLink.download = safeNumber + '.pdf';
                document.body.append(downloadLink);
                downloadLink.click();
                downloadLink.remove();
                window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
                if (status instanceof HTMLElement) {
                    status.textContent = 'PDF downloaded. Attach it in Viber to share.';
                }
            }
        } catch (error) {
            if (status instanceof HTMLElement) {
                status.textContent = error instanceof Error && error.name === 'AbortError'
                    ? 'Sharing canceled.'
                    : error instanceof Error && error.message !== ''
                        ? error.message
                        : 'The invoice could not be shared.';
            }
        } finally {
            sharingInvoice = false;
            shareButton.disabled = false;
            shareButton.textContent = originalLabel;
        }
    });

    document.addEventListener('click', (event) => {
        const printButton = event.target instanceof Element ? event.target.closest('[data-invoice-print]') : null;
        if (printButton) {
            event.preventDefault();
            window.print();
        }
    });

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
