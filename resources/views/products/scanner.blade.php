@extends('layouts.app')

@section('title', 'Mobile barcode scanner')

@section('content')
    <main
        id="barcode-scanner"
        data-lookup-url="{{ route('barcode-scanner.lookup') }}"
        data-products-base="{{ url('/admin/products') }}"
        data-order-items-base="{{ url('/admin/order-items') }}"
        data-placeholder-image="{{ asset('images/product-placeholder.svg') }}"
    >
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
            <div>
                <h1 class="h2 fw-bold mb-1">Mobile barcode scanner</h1>
                <p class="text-secondary mb-0">Scan a product to record a sale or return.</p>
            </div>
            <a class="btn btn-outline-dark" href="{{ route('products.index') }}">Back to products</a>
        </div>

        <div class="row g-4">
            <div class="col-12 col-lg-5">
                <section class="card border-0 shadow-sm h-100">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-grid gap-3">
                            <video
                                id="barcode-camera"
                                class="w-100 rounded bg-dark d-none"
                                style="max-height: 360px; object-fit: cover;"
                                autoplay
                                muted
                                playsinline
                                aria-label="Live barcode camera preview"
                            ></video>
                            <div class="d-flex flex-wrap gap-2">
                                <button class="btn btn-dark flex-grow-1" id="start-barcode-camera" type="button">
                                    <i class="fa-solid fa-camera me-1" aria-hidden="true"></i>Start camera
                                </button>
                                <button class="btn btn-outline-dark d-none" id="scan-another-barcode" type="button">
                                    Scan another
                                </button>
                            </div>

                            <div class="text-secondary small">
                                Camera scanning needs HTTPS and a browser with Code 128 barcode support. If your phone does not support it, use a hardware scanner or type the SKU below.
                            </div>

                            <form id="barcode-manual-form" class="d-grid gap-2">
                                <label class="form-label fw-semibold mb-0" for="barcode-sku">Scan with a scanner or enter SKU</label>
                                <div class="input-group">
                                    <input
                                        class="form-control"
                                        id="barcode-sku"
                                        type="text"
                                        maxlength="255"
                                        autocomplete="off"
                                        autocapitalize="off"
                                        placeholder="Product SKU"
                                        required
                                    >
                                    <button class="btn btn-outline-dark" type="submit">Find</button>
                                </div>
                            </form>

                            <div class="alert alert-secondary mb-0" id="barcode-scanner-message" role="status" aria-live="polite">
                                Start the camera or enter a product SKU to begin.
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="col-12 col-lg-7">
                <section class="card border-0 shadow-sm h-100">
                    <div class="card-body p-3 p-md-4" id="barcode-product-result">
                        <div class="text-center text-secondary py-5">
                            <i class="fa-solid fa-barcode fa-2x mb-3" aria-hidden="true"></i>
                            <p class="mb-0">The scanned product and available actions will appear here.</p>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div class="alert alert-info mt-4 mb-0">
            Each label identifies a product SKU, not a unique garment. A sale records one unit. Returns are matched to recent delivered sale records for that SKU; this scanner updates stock but does not issue a cash refund.
        </div>

        <input id="barcode-scanner-csrf" type="hidden" value="{{ csrf_token() }}">
    </main>
@endsection

@push('scripts')
    <script>
        (() => {
            const scanner = document.getElementById('barcode-scanner');
            const video = document.getElementById('barcode-camera');
            const message = document.getElementById('barcode-scanner-message');
            const result = document.getElementById('barcode-product-result');
            const skuInput = document.getElementById('barcode-sku');
            const cameraButton = document.getElementById('start-barcode-camera');
            const anotherButton = document.getElementById('scan-another-barcode');
            const csrfToken = document.getElementById('barcode-scanner-csrf').value;
            let mediaStream = null;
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

                mediaStream?.getTracks().forEach((track) => track.stop());
                mediaStream = null;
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
                    element('div', 'mt-2 fw-semibold', `${product.currency} ${Number(product.price).toLocaleString()}`)
                );
                details.append(summary);
                container.append(details);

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

            const scanFrame = async () => {
                if (!scannerRunning) {
                    return;
                }

                try {
                    if (video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA) {
                        const detections = await barcodeDetector.detect(video);

                        if (detections.length > 0 && detections[0].rawValue) {
                            stopCamera();
                            await lookupProduct(detections[0].rawValue);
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

                if (typeof BarcodeDetector === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
                    setMessage('This browser cannot scan Code 128 barcodes with its camera. Use a hardware scanner or enter the SKU below.', 'warning');
                    return;
                }

                try {
                    const formats = await BarcodeDetector.getSupportedFormats();

                    if (!formats.includes('code_128')) {
                        setMessage('This browser does not support Code 128 camera scanning. Use a hardware scanner or enter the SKU below.', 'warning');
                        return;
                    }

                    barcodeDetector = new BarcodeDetector({ formats: ['code_128'] });
                    mediaStream = await navigator.mediaDevices.getUserMedia({
                        audio: false,
                        video: { facingMode: { ideal: 'environment' } },
                    });
                    video.srcObject = mediaStream;
                    video.classList.remove('d-none');
                    cameraButton.disabled = true;
                    cameraButton.textContent = 'Camera active';
                    await video.play();
                    scannerRunning = true;
                    setMessage('Camera is active. Point it at a product barcode.', 'info');
                    animationFrame = requestAnimationFrame(scanFrame);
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
        })();
    </script>
@endpush
