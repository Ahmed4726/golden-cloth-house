@extends('layouts.app')

@section('title', 'Print product barcodes')

@section('content')
    <style>
        @page {
            size: 50mm 30mm;
            margin: 0;
        }

        .barcode-print-area {
            width: min(100%, 50mm);
            margin: 0 auto;
        }

        .barcode-sheet {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4mm;
        }

        .barcode-label {
            display: flex;
            min-width: 0;
            width: 50mm;
            height: 30mm;
            flex-direction: column;
            justify-content: center;
            overflow: hidden;
            padding: 1.5mm;
            border: 1px dashed #adb5bd;
            background: #fff;
            color: #000;
            break-inside: avoid;
        }

        .barcode-product-name {
            overflow: hidden;
            font-size: 8pt;
            font-weight: 700;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .product-barcode {
            display: block;
            width: 100%;
            height: 18mm;
        }

        .barcode-sku {
            overflow: hidden;
            font-family: monospace;
            font-size: 7pt;
            text-align: center;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        @media print {
            body {
                background: #fff !important;
            }

            body > nav,
            #adminMenu,
            .barcode-print-controls {
                display: none !important;
            }

            body > .min-vh-100 {
                display: block !important;
                min-height: 0 !important;
            }

            body > .min-vh-100 > main {
                overflow: visible !important;
            }

            body > .min-vh-100 > main > .container-fluid {
                padding: 0 !important;
            }

            .barcode-print-area {
                width: 50mm;
                margin: 0;
            }

            .barcode-sheet {
                display: block;
            }

            .barcode-label {
                margin: 0;
                border: 0;
                print-color-adjust: exact;
                break-after: page;
                page-break-after: always;
            }

            .barcode-label:last-child {
                break-after: auto;
                page-break-after: auto;
            }
        }
    </style>

    <div class="barcode-print-controls d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Product barcode labels</h1>
            <p class="text-secondary mb-0">{{ $catalogImport->name }} · {{ $labels->count() }} labels · 50 x 30 mm thermal stickers</p>
            <p class="text-secondary small mb-0">Set the printer stock to 50 x 30 mm, scale to 100%, and margins to none.</p>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-dark" href="{{ route('catalog-imports.review', $catalogImport) }}">Back to catalog</a>
            <button class="btn btn-dark" type="button" onclick="window.print()">Print labels</button>
        </div>
    </div>

    <main id="barcode-print-area" class="barcode-print-area">
        @if ($labels->isEmpty())
            <div class="alert alert-light border">This catalog has no products to print barcodes for.</div>
        @else
            <div class="barcode-sheet">
                @foreach ($labels as $label)
                    @include('partials.product-barcode-label', ['product' => $label['product'], 'barcode' => $label['barcode']])
                @endforeach
            </div>
        @endif
    </main>
@endsection
