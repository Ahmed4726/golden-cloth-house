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
                                Camera scanning needs HTTPS. The scanner uses your browser's native decoder when available and a locally bundled Code 128 decoder otherwise. A hardware scanner or manual SKU entry is also supported.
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
