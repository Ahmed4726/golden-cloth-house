<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order {{ $order->order_number }}</title>
</head>
<body style="margin:0;background:#f6f3ee;color:#17130f;font-family:Arial,sans-serif;line-height:1.6;">
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;background:#f6f3ee;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:620px;border-collapse:separate;background:#fff;border:1px solid #e8e1d8;border-radius:16px;overflow:hidden;">
                    <tr>
                        <td style="padding:28px 32px;background:#201b17;color:#fff;">
                            <div style="font-size:13px;letter-spacing:2px;text-transform:uppercase;color:#d9b875;">Order received</div>
                            <h1 style="margin:8px 0 0;font-size:26px;line-height:1.25;">{{ config('store.name') }}</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:30px 32px 12px;">
                            <p style="margin:0 0 12px;font-size:17px;">Hi {{ $order->customer_name }},</p>
                            <p style="margin:0;color:#5f5a55;">Thank you for shopping with us. We received your Cash on Delivery order and will contact you to confirm it.</p>
                            <div style="margin-top:22px;padding:16px 18px;background:#f8f5ef;border-radius:10px;">
                                <div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#766b5d;">Order number</div>
                                <strong style="display:block;margin-top:3px;font-size:19px;">{{ $order->order_number }}</strong>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:14px 32px 4px;">
                            <h2 style="margin:0 0 10px;font-size:17px;">Your items</h2>
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">
                                @foreach ($order->items as $item)
                                    <tr>
                                        <td style="padding:13px 0;border-bottom:1px solid #eee;color:#39332e;">
                                            <strong>{{ $item->product_name }}</strong>
                                            <div style="font-size:13px;color:#777;">{{ $item->quantity }} × {{ number_format((float) $item->unit_price, 0) }} {{ $order->currency }}</div>
                                        </td>
                                        <td align="right" style="padding:13px 0;border-bottom:1px solid #eee;white-space:nowrap;font-weight:bold;">
                                            {{ number_format((float) $item->line_total, 0) }} {{ $order->currency }}
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 32px 4px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;color:#5f5a55;">
                                <tr>
                                    <td style="padding:5px 0;">Subtotal</td>
                                    <td align="right">{{ number_format((float) $order->subtotal, 0) }} {{ $order->currency }}</td>
                                </tr>
                                @if ((float) $order->discount_amount > 0)
                                    <tr>
                                        <td style="padding:5px 0;">Discount</td>
                                        <td align="right">−{{ number_format((float) $order->discount_amount, 0) }} {{ $order->currency }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td style="padding:5px 0;">Delivery</td>
                                    <td align="right">{{ (float) $order->shipping_amount > 0 ? number_format((float) $order->shipping_amount, 0).' '.$order->currency : 'Free' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:13px 0;border-top:1px solid #ded8cf;font-size:17px;font-weight:bold;color:#201b17;">Pay on delivery</td>
                                    <td align="right" style="padding:13px 0;border-top:1px solid #ded8cf;font-size:17px;font-weight:bold;color:#201b17;">{{ number_format((float) $order->total, 0) }} {{ $order->currency }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:18px 32px 30px;">
                            <div style="padding:17px 18px;background:#f8f5ef;border-radius:10px;">
                                <strong style="display:block;margin-bottom:5px;">Delivery address</strong>
                                <span style="color:#5f5a55;">{{ $order->shipping_address }}@if ($order->shipping_area), {{ $order->shipping_area }}@endif, {{ $order->shipping_city }}</span>
                                <div style="margin-top:8px;color:#5f5a55;">We’ll contact you at {{ $order->customer_phone }} to confirm delivery.</div>
                            </div>
                            <p style="margin:24px 0 0;color:#5f5a55;">Thank you for choosing {{ config('store.name') }}.</p>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:16px;background:#f8f5ef;font-size:12px;color:#82796f;">{{ config('store.name') }}@if (config('store.contact_email')) · {{ config('store.contact_email') }}@endif</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
