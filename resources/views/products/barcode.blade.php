@extends('layouts.app')

@section('title', 'Print product barcode')

@section('content')
    <style>
        @page {
            size: 50mm 30mm;
            margin: 0;
        }

        .barcode-label {
            box-sizing: border-box;
            display: flex;
            width: 50mm;
            height: 30mm;
            flex-direction: column;
            justify-content: center;
            overflow: hidden;
            padding: 1.5mm;
            background: #fff;
            color: #000;
        }

        .barcode-preview-stage {
            display: flex;
            justify-content: center;
            padding: 1.5rem;
            border-radius: 0.5rem;
            background: #f8f9fa;
        }

        .barcode-preview-stage .barcode-label {
            width: min(100%, 420px);
            height: auto;
            aspect-ratio: 5 / 3;
            padding: 1rem;
            border: 1px dashed #adb5bd;
            border-radius: 0.5rem;
            box-shadow: 0 0.5rem 1.5rem rgb(0 0 0 / 12%);
        }

        .barcode-product-name {
            overflow: hidden;
            font-size: 7pt;
            font-weight: 700;
            line-height: 1.1;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .barcode-preview-stage .barcode-product-name {
            font-size: 1rem;
        }

        .product-barcode {
            display: block;
            width: 100%;
            height: 18mm;
        }

        .barcode-preview-stage .product-barcode {
            height: clamp(120px, 20vw, 175px);
        }

        .barcode-sku {
            overflow: hidden;
            font-family: monospace;
            font-size: 7pt;
            line-height: 1;
            text-align: center;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .barcode-preview-stage .barcode-sku {
            font-size: 0.9rem;
        }

        .product-image-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1rem;
        }

        .product-image-gallery img {
            display: block;
            width: 100%;
            aspect-ratio: 4 / 5;
            border-radius: 0.5rem;
            background: #f8f9fa;
            object-fit: contain;
        }

        @media print {
            html,
            body {
                width: 50mm;
                height: 30mm;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }

            body > nav,
            #adminMenu,
            .thermal-barcode-controls,
            .product-image-panel {
                display: none !important;
            }

            body > .min-vh-100 {
                display: block !important;
                width: 50mm;
                min-height: 0 !important;
            }

            body > .min-vh-100 > main {
                width: 50mm;
                overflow: visible !important;
            }

            body > .min-vh-100 > main > .container-fluid {
                width: 50mm;
                padding: 0 !important;
            }

            .barcode-view-layout,
            .barcode-preview-column {
                display: block !important;
                width: 50mm;
                margin: 0;
                padding: 0;
            }

            .barcode-preview-panel,
            .barcode-preview-panel .card-body {
                border: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
            }

            .barcode-preview-panel .card-header {
                display: none !important;
            }

            .barcode-preview-stage {
                display: block;
                padding: 0;
                background: #fff;
            }

            .barcode-preview-stage .barcode-label {
                width: 50mm;
                height: 30mm;
                aspect-ratio: auto;
                padding: 1.5mm;
                border: 0;
                border-radius: 0;
                box-shadow: none;
            }

            .barcode-preview-stage .barcode-product-name {
                font-size: 7pt;
            }

            .barcode-preview-stage .product-barcode {
                height: 18mm;
            }

            .barcode-preview-stage .barcode-sku {
                font-size: 7pt;
            }

            .barcode-label {
                margin: 0;
            }
        }
    </style>

    <div class="thermal-barcode-controls d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">Barcode label</h1>
            <p class="text-secondary mb-0">{{ $product->name }} · {{ $product->sku }}</p>
            <p class="text-secondary small mb-0">50 x 30 mm thermal sticker · Print at 100% scale with no margins.</p>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-dark" href="{{ route('products.index') }}">Back to products</a>
            <button class="btn btn-dark" type="button" onclick="window.print()">Print label</button>
        </div>
    </div>

    <div class="row g-4 barcode-view-layout">
        <section class="col-12 col-xl-7 product-image-panel">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h2 class="h5 fw-bold mb-0">Product images</h2>
                </div>
                <div class="card-body">
                    <div class="product-image-gallery">
                        @forelse ($product->images() as $image)
                            <img src="{{ $product->imageUrl($image, 640) }}" alt="{{ $product->name }} image {{ $loop->iteration }}" loading="lazy">
                        @empty
                            <div class="alert alert-light border mb-0">No product images are available.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>

        <section class="col-12 col-xl-5 barcode-preview-column">
            <div class="card h-100 border-0 shadow-sm barcode-preview-panel">
                <div class="card-header bg-white">
                    <h2 class="h5 fw-bold mb-0">50 x 30 mm thermal label preview</h2>
                </div>
                <div class="card-body">
                    <div class="barcode-preview-stage">
                        @include('partials.product-barcode-label', [
                            'product' => $product,
                            'barcode' => $barcode,
                        ])
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
