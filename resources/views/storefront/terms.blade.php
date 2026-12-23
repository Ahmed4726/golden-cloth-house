@extends('storefront.layout')

@php
    $title = 'Terms of Use | '.config('store.name');
    $contactEmail = config('store.contact_email');
@endphp

@section('content')
    <section class="py-5 text-center">
        <div class="container">
            <div class="small text-uppercase text-secondary fw-bold">Legal</div>
            <h1 class="display-5 fw-normal">Terms of Use</h1>
            <p class="text-secondary mb-0">Last updated: December 23, 2026</p>
        </div>
    </section>

    <section class="container pb-5">
        <article class="mx-auto col-lg-9">
            <p>These Terms of Use apply when you visit or shop through the {{ config('store.name') }} website. By using the website or placing an order, you agree to these terms. If you do not agree, do not use the website.</p>

            <h2 class="h3 mt-4">About this website</h2>
            <p>This website is the online storefront of {{ config('store.name') }} in Gujrat, Pakistan. Its store administration and social publishing tools are operated by authorized store personnel; they are not offered through this website as a third-party social media management service.</p>

            <h2 class="h3 mt-4">Products, prices, and availability</h2>
            <p>We make reasonable efforts to show product descriptions, images, prices, and stock accurately. Colors and appearance may vary between screens, and product details or availability may change. A product displayed on the site is not reserved until an order is accepted. If an item becomes unavailable or a price or listing contains an obvious error, we may contact you to correct, substitute, or cancel the affected order before dispatch.</p>

            <h2 class="h3 mt-4">Orders and payment</h2>
            <p>When placing an order, you must provide accurate contact and delivery information. Submitting an order is a request to purchase; we may contact you to confirm it and may decline or cancel an order where an item is unavailable, the order information cannot be verified, or fulfillment is not possible. The checkout currently offers Cash on Delivery. The amount due, including any displayed delivery charges and discounts, is shown before the order is submitted. Payment is made to the delivery provider when the parcel arrives.</p>

            <h2 class="h3 mt-4">Delivery, cancellations, and returns</h2>
            <p>Delivery estimates are not guarantees and may be affected by location, courier operations, weather, or other events outside our control. Please provide a complete address and reachable phone number. For cancellation, return, exchange, or delivery questions, contact us promptly with your order number. Any applicable consumer rights under local law remain unaffected by these terms.</p>

            <h2 class="h3 mt-4">Acceptable use</h2>
            <p>You may not misuse the website, attempt to access systems or accounts without authorization, interfere with service availability, submit fraudulent orders, or use the site in violation of applicable law. Store administration access is restricted to authorized personnel. Administrators must protect their credentials and use connected social accounts only with the account owner’s authorization.</p>

            <h2 class="h3 mt-4">Social publishing and third-party services</h2>
            <p>Authorized personnel may use the store’s internal tools to publish store content to connected social accounts. They must have the necessary rights to all submitted text, images, and video, and must follow TikTok’s and other platforms’ terms, community rules, and content policies. A social platform independently controls its services and may change, restrict, or remove content or access. We do not guarantee that a platform will accept, display, or retain a post.</p>
            <p>Links to third-party websites and services are provided for convenience. Their content, availability, and privacy practices are governed by their own terms.</p>

            <h2 class="h3 mt-4">Intellectual property</h2>
            <p>Unless otherwise stated, website text, branding, design, and store-created product media belong to or are used with permission by {{ config('store.name') }}. You may not copy or reuse them commercially without permission. Product names, trademarks, and media belonging to others remain the property of their respective owners.</p>

            <h2 class="h3 mt-4">Disclaimers and liability</h2>
            <p>We provide the website and its content on an “as available” basis and take reasonable steps to keep listings and services useful and accurate. To the extent allowed by law, we are not responsible for indirect losses or for interruptions, delivery delays, or third-party service failures beyond our reasonable control. Nothing in these terms excludes liability or consumer rights that cannot legally be excluded or limited.</p>

            <h2 class="h3 mt-4">Suspension and changes</h2>
            <p>We may suspend or restrict website access where needed to protect the store, customers, or services, or to address misuse. We may update these terms by posting a revised version on this page. Changes apply from the date shown above, subject to applicable law.</p>

            <h2 class="h3 mt-4">Governing law</h2>
            <p>These terms are governed by the laws applicable in Pakistan. Any dispute will be handled by the competent courts with jurisdiction, subject to mandatory consumer protections and applicable law.</p>

            <h2 class="h3 mt-4">Contact</h2>
            <p class="mb-1">{{ config('store.name') }}</p>
            <p class="mb-1">{{ config('store.address') }}</p>
            @if ($contactEmail)
                <p class="mb-0">Questions about these terms: <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a></p>
            @endif
        </article>
    </section>
@endsection
