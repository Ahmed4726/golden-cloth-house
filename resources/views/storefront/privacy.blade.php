@extends('storefront.layout')

@php
    $title = 'Privacy Policy | '.config('store.name');
    $contactEmail = config('store.contact_email');
    $contactAddress = config('store.address');
@endphp

@section('content')
    <section class="py-5 text-center">
        <div class="container">
            <div class="small text-uppercase text-secondary fw-bold">Legal</div>
            <h1 class="display-5 fw-normal">Privacy Policy</h1>
            <p class="text-secondary mb-0">Last updated: December 23, 2026</p>
        </div>
    </section>

    <section class="container pb-5">
        <article class="mx-auto col-lg-9">
            <p>This Privacy Policy explains how {{ config('store.name') }} (“we”, “us”, or “our”) collects, uses, stores, and shares personal information when you visit our website, place or track an order, contact us, or interact with our store’s social publishing features. Our business is based in Pakistan at {{ $contactAddress }}.</p>

            <h2 class="h3 mt-4">Information we collect</h2>
            <p>Depending on how you use the website, we may collect:</p>
            <ul>
                <li><strong>Order and delivery details:</strong> your name, phone number, optional email address, city, area, delivery address, order notes, items ordered, coupon details, order status, and payment status.</li>
                <li><strong>Customer-service details:</strong> information you provide when asking about a product, delivery, return, or other issue.</li>
                <li><strong>Website and device information:</strong> information processed by the website, hosting and security services, and tags loaded through Google Tag Manager. Depending on the tags configured, this may include browser/device details, approximate usage events, cookies, and network identifiers.</li>
                <li><strong>Store administration and social publishing:</strong> administrator account details; product and media information; TikTok account identifiers and authorization tokens when an authorized store administrator connects an account; and publishing records needed to perform and track requested posts.</li>
            </ul>

            <h2 class="h3 mt-4">How we use information</h2>
            <p>We use information to accept, confirm, prepare, deliver, and track orders; contact customers about an order or support request; maintain customer and transaction records; apply coupons; operate and secure the website; understand website usage; maintain products and media; and publish or monitor content on a social account when an authorized administrator requests it.</p>

            <h2 class="h3 mt-4">Cookies and analytics</h2>
            <p>The website uses session storage for essential functions such as keeping a shopping cart and processing secure administration and checkout requests. Google Tag Manager is also loaded on the website to manage measurement tags. Tags configured through that service may use cookies or similar technologies and may send usage information to their providers. Your browser can restrict cookies, although essential website functions may then not work as expected. Please also review Google’s privacy information for its services.</p>

            <h2 class="h3 mt-4">When we share information</h2>
            <p>We do not sell personal information. We share only information needed for the following purposes:</p>
            <ul>
                <li>With delivery or courier providers, to deliver an order.</li>
                <li>With email, hosting, storage, security, and website-support providers that help us operate the store.</li>
                <li>With Google and providers of tags configured in Google Tag Manager, as described above.</li>
                <li>With TikTok when an authorized administrator connects an account or asks the store tool to publish content. TikTok processes account information and content under its own terms and privacy policy.</li>
                <li>When required by law, to respond to valid legal requests, protect people or the store, or establish or defend legal claims.</li>
            </ul>
            <p>Some service providers may process information in countries other than Pakistan. Where this occurs, the information may be subject to the laws of those locations.</p>

            <h2 class="h3 mt-4">Cash on Delivery</h2>
            <p>Website orders currently use Cash on Delivery. We do not request or process card numbers or online payment credentials through this checkout. The customer pays the delivery provider when the order arrives.</p>

            <h2 class="h3 mt-4">Retention and security</h2>
            <p>We keep information for as long as reasonably necessary to provide the requested service, maintain business and order records, resolve disputes, meet legal obligations, and protect the website. Order and transaction records may need to be retained for business, tax, or other legal requirements. Social authorization tokens are stored encrypted and retained while the social connection is in use; an administrator can disconnect and remove a connected account. Backups and security records may remain for a limited period under the systems’ normal retention cycles.</p>
            <p>We use safeguards intended to protect information, including access controls and encryption for stored social authorization tokens. No website or storage system can be guaranteed completely secure.</p>

            <h2 class="h3 mt-4">Your choices and requests</h2>
            <p>You may ask us to provide access to, correct, or delete personal information, or raise an objection or concern about its use. You may also withdraw TikTok authorization through TikTok’s account settings and ask us to remove the store’s connection. We may need to verify your identity before acting. Some information may have to be retained to complete an order, meet legal obligations, or resolve a dispute. Contact us using the details below to make a request.</p>

            <h2 class="h3 mt-4">Children</h2>
            <p>This store is not designed to knowingly collect personal information from children under 13. If you believe a child has provided personal information, contact us so we can review and address the request.</p>

            <h2 class="h3 mt-4">Changes to this policy</h2>
            <p>We may update this policy when our practices or legal requirements change. The revised policy will be posted on this page with an updated date.</p>

            <h2 class="h3 mt-4">Contact</h2>
            <p class="mb-1">{{ config('store.name') }}</p>
            <p class="mb-1">{{ $contactAddress }}</p>
            @if ($contactEmail)
                <p class="mb-0">Privacy requests: <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a></p>
            @endif
        </article>
    </section>
@endsection
