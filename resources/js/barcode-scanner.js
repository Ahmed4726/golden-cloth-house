export function initializeBarcodeScanner() {
    const scanner = document.getElementById('barcode-scanner');

    if (!scanner) {
        return;
    }

    const video = document.getElementById('barcode-camera');
    const message = document.getElementById('barcode-scanner-message');
    const result = document.getElementById('barcode-product-result');
    const skuInput = document.getElementById('barcode-sku');
    const cameraButton = document.getElementById('start-barcode-camera');
    const anotherButton = document.getElementById('scan-another-barcode');
    const csrfToken = document.getElementById('barcode-scanner-csrf').value;
    let mediaStream = null;
    let cameraControls = null;
    let barcodeDetector = null;
    let scannerRunning = false;
    let animationFrame = null;
    let currentSku = '';

    const element = (tag, className = '', text = '') => {
        const node = document.createElement(tag);
        node.className = className;
        node.textContent = text;

        return node;
    };

    const setMessage = (text, type = 'secondary') => {
        message.className = `alert alert-${type} mb-0`;
        message.textContent = text;
    };

    const stopCamera = () => {
        scannerRunning = false;

        if (animationFrame !== null) {
            cancelAnimationFrame(animationFrame);
            animationFrame = null;
        }

        cameraControls?.stop();
        cameraControls = null;
        mediaStream?.getTracks().forEach((track) => track.stop());
        mediaStream = null;
        video.srcObject?.getTracks?.().forEach((track) => track.stop());
        video.srcObject = null;
        video.classList.add('d-none');
        cameraButton.disabled = false;
        cameraButton.innerHTML = '<i class="fa-solid fa-camera me-1" aria-hidden="true"></i>Start camera';
    };

    const showError = (error) => {
        setMessage(error.message || 'The request could not be completed. Please try again.', 'danger');
    };

    const requestJson = async (url, options = {}) => {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers: {
                Accept: 'application/json',
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                ...(options.method === 'POST' ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                ...options.headers,
            },
        });

        if (!response.headers.get('content-type')?.includes('application/json')) {
            throw new Error(response.redirected
                ? 'Your admin session may have expired. Sign in again and reopen the scanner.'
                : 'The server returned an unexpected response. Please try again.');
        }

        const body = await response.json();

        if (!response.ok) {
            const validationMessage = Object.values(body.errors || {}).flat().join(' ');
            throw new Error(validationMessage || body.message || 'The request could not be completed.');
        }

        return body;
    };

    const postAction = async (button, url, payload) => {
        button.disabled = true;

        try {
            const response = await requestJson(url, {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            await lookupProduct(currentSku, false);
            setMessage(response.message, 'success');
        } catch (error) {
            showError(error);
        } finally {
            button.disabled = false;
        }
    };

    const renderProduct = (data) => {
        const product = data.product;
        const container = element('div', 'd-grid gap-4');
        const details = element('div', 'd-flex flex-column flex-sm-row gap-3 align-items-sm-center');
        const image = element('img', 'rounded bg-light object-fit-contain flex-shrink-0');
        image.src = product.image_url || scanner.dataset.placeholderImage;
        image.alt = product.name;
        image.width = 120;
        image.height = 150;
        image.loading = 'lazy';
        details.append(image);

        const summary = element('div', 'flex-grow-1');
        summary.append(
            element('h2', 'h4 fw-bold mb-1', product.name),
            element('div', 'text-secondary mb-2', `SKU: ${product.sku}`),
            element(
                'span',
                `badge ${product.stock_quantity > 0 ? 'text-bg-success' : 'text-bg-secondary'}`,
                product.stock_quantity > 0 ? `In stock: ${product.stock_quantity}` : 'Sold out'
            ),
            element('div', 'small text-secondary mt-2', `Product added: ${product.created_at}`),
            element('div', 'mt-2 fw-semibold', `${product.currency} ${Number(product.price).toLocaleString()}`)
        );
        details.append(summary);
        container.append(details);

        const historyCard = element('div', 'rounded border p-3');
        historyCard.append(element('h3', 'h6 fw-bold', 'Sales history'));

        if (data.sales_history.length === 0) {
            historyCard.append(element('p', 'small text-secondary mb-0', 'No delivered sales recorded for this product yet.'));
        } else {
            data.sales_history.forEach((sale) => {
                const saleRow = element('div', 'border-top pt-3 mt-3');
                saleRow.append(
                    element('div', 'fw-semibold', `Order ${sale.order_number}`),
                    element('div', 'small text-secondary', `Sold: ${sale.sold_at} · ${sale.quantity} unit(s)`),
                    element(
                        'div',
                        'small text-secondary',
                        sale.remaining_quantity > 0
                            ? `${sale.returned_quantity} returned · ${sale.remaining_quantity} eligible to return`
                            : `${sale.returned_quantity} returned · No units left to return`
                    )
                );
                historyCard.append(saleRow);
            });
        }

        container.append(historyCard);

        const actions = element('div', 'd-grid gap-3');

        if (product.stock_quantity > 0) {
            const saleCard = element('div', 'rounded border p-3');
            saleCard.append(
                element('h3', 'h6 fw-bold', 'Record a sale'),
                element('p', 'small text-secondary mb-3', 'This marks one item as sold and reduces available stock by one.')
            );
            const saleButton = element('button', 'btn btn-success w-100', 'Mark one item sold');
            saleButton.type = 'button';
            saleButton.addEventListener('click', () => {
                postAction(saleButton, `${scanner.dataset.productsBase}/${product.id}/sale`, { quantity: 1 });
            });
            saleCard.append(saleButton);
            actions.append(saleCard);
        }

        const returnCard = element('div', 'rounded border p-3');
        returnCard.append(element('h3', 'h6 fw-bold', 'Record a return'));

        if (data.returnable_sales.length === 0) {
            returnCard.append(element('p', 'small text-secondary mb-0', 'No unreturned items from delivered sales were found for this SKU.'));
        } else {
            returnCard.append(element('p', 'small text-secondary', 'Choose the sale being returned. Each record shows how many units remain eligible.'));

            data.returnable_sales.forEach((sale) => {
                const saleRow = element('div', 'border-top pt-3 mt-3');
                saleRow.append(
                    element('div', 'fw-semibold', `Order ${sale.order_number}`),
                    element('div', 'small text-secondary mb-2', `Sold ${sale.sold_at} · ${sale.remaining_quantity} unit(s) eligible`)
                );

                const returnForm = element('form', 'd-flex flex-column flex-sm-row gap-2');
                const quantity = element('input', 'form-control');
                quantity.type = 'number';
                quantity.name = 'quantity';
                quantity.min = '1';
                quantity.max = String(sale.remaining_quantity);
                quantity.value = '1';
                quantity.setAttribute('aria-label', `Quantity to return from order ${sale.order_number}`);

                const returnButton = element('button', 'btn btn-outline-danger flex-grow-1', 'Record return');
                returnButton.type = 'submit';
                returnForm.append(quantity, returnButton);
                returnForm.addEventListener('submit', (event) => {
                    event.preventDefault();
                    postAction(returnButton, `${scanner.dataset.orderItemsBase}/${sale.order_item_id}/return`, {
                        quantity: Number(quantity.value),
                    });
                });
                saleRow.append(returnForm);
                returnCard.append(saleRow);
            });
        }

        actions.append(returnCard);
        container.append(actions);
        result.replaceChildren(container);
    };

    const lookupProduct = async (sku, showLoading = true) => {
        const normalizedSku = sku.trim();

        if (!normalizedSku) {
            return;
        }

        stopCamera();
        currentSku = normalizedSku;
        skuInput.value = normalizedSku;

        if (showLoading) {
            setMessage('Looking up product…', 'secondary');
        }

        try {
            const url = new URL(scanner.dataset.lookupUrl, window.location.origin);
            url.searchParams.set('sku', normalizedSku);
            const data = await requestJson(url);
            renderProduct(data);

            if (showLoading) {
                setMessage('Product found. Choose an action below.', 'success');
            }

            anotherButton.classList.remove('d-none');
        } catch (error) {
            result.replaceChildren(element('div', 'alert alert-warning mb-0', 'No product was found for this barcode or SKU.'));
            showError(error);
        }
    };

    const supportsNativeCode128 = async () => {
        if (typeof BarcodeDetector === 'undefined' || typeof BarcodeDetector.getSupportedFormats !== 'function') {
            return false;
        }

        try {
            return (await BarcodeDetector.getSupportedFormats()).includes('code_128');
        } catch {
            return false;
        }
    };

    const scanFrame = async () => {
        if (!scannerRunning) {
            return;
        }

        try {
            if (video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA) {
                const detections = await barcodeDetector.detect(video);

                if (detections.length > 0 && detections[0].rawValue) {
                    const sku = detections[0].rawValue;
                    stopCamera();
                    await lookupProduct(sku);
                    return;
                }
            }
        } catch (error) {
            stopCamera();
            showError(error);
            return;
        }

        if (scannerRunning) {
            animationFrame = requestAnimationFrame(scanFrame);
        }
    };

    const startCamera = async () => {
        if (!window.isSecureContext) {
            setMessage('Camera access requires HTTPS. Open this scanner using your secure production website.', 'warning');
            return;
        }

        if (!navigator.mediaDevices?.getUserMedia) {
            setMessage('Camera access is unavailable in this browser. Check HTTPS and camera permissions, or enter the SKU below.', 'warning');
            return;
        }

        cameraButton.disabled = true;
        cameraButton.textContent = 'Starting camera…';
        video.classList.remove('d-none');

        try {
            if (await supportsNativeCode128()) {
                barcodeDetector = new BarcodeDetector({ formats: ['code_128'] });
                mediaStream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: { ideal: 'environment' } },
                });
                video.srcObject = mediaStream;
                await video.play();
                scannerRunning = true;
                cameraButton.textContent = 'Camera active';
                setMessage('Camera is active. Point it at a product barcode.', 'info');
                animationFrame = requestAnimationFrame(scanFrame);

                return;
            }

            setMessage('Loading the compatible Code 128 camera decoder…', 'info');
            const [{ BrowserMultiFormatReader }, { BarcodeFormat, DecodeHintType }] = await Promise.all([
                import('@zxing/browser'),
                import('@zxing/library'),
            ]);
            const hints = new Map([
                [DecodeHintType.POSSIBLE_FORMATS, [BarcodeFormat.CODE_128]],
                [DecodeHintType.TRY_HARDER, true],
            ]);
            const codeReader = new BrowserMultiFormatReader(hints);
            const ignoredReadErrors = new Set(['NotFoundException', 'ChecksumException', 'FormatException']);
            scannerRunning = true;
            const controls = await codeReader.decodeFromConstraints(
                {
                    audio: false,
                    video: { facingMode: { ideal: 'environment' } },
                },
                video,
                (decoded, readError, activeControls) => {
                    cameraControls = activeControls;

                    if (decoded && scannerRunning) {
                        const sku = decoded.getText();
                        stopCamera();
                        lookupProduct(sku);
                    } else if (readError && !ignoredReadErrors.has(readError.name)) {
                        setMessage('Could not read the barcode yet. Hold the phone steady and keep the full label in view.', 'info');
                    }
                }
            );

            cameraControls = controls;

            if (!scannerRunning) {
                stopCamera();

                return;
            }

            cameraButton.textContent = 'Camera active';
            setMessage('Camera is active. Point it at a product barcode.', 'info');
        } catch (error) {
            stopCamera();
            setMessage(error.message || 'Camera access failed. Check browser permissions or enter the SKU below.', 'danger');
        }
    };

    cameraButton.addEventListener('click', startCamera);
    anotherButton.addEventListener('click', () => {
        result.replaceChildren(element('div', 'text-center text-secondary py-5', 'Point the camera at the next barcode or enter its SKU below.'));
        anotherButton.classList.add('d-none');
        setMessage('Ready for the next product.', 'secondary');
        startCamera();
    });
    document.getElementById('barcode-manual-form').addEventListener('submit', (event) => {
        event.preventDefault();
        lookupProduct(skuInput.value);
    });
    window.addEventListener('pagehide', stopCamera);
}
