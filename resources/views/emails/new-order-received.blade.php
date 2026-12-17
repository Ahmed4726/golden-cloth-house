<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New order {{ $order->order_number }}</title>
</head>
<body style="margin:0;background:#f3f5f7;color:#202936;font-family:Arial,sans-serif;line-height:1.55;">
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;background:#f3f5f7;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:660px;border-collapse:separate;background:#fff;border:1px solid #e1e6eb;border-radius:14px;overflow:hidden;">
                    <tr>
                        <td style="padding:25px 30px;background:#201b17;color:#fff;">
                            <div style="font-size:12px;letter-spacing:2px;text-transform:uppercase;color:#e3c17d;">Store notification</div>
                            <h1 style="margin:7px 0 0;font-size:25px;line-height:1.3;">New order received</h1>
                            <div style="margin-top:7px;color:#e2ddd6;">{{ config('store.name') }}</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:26px 30px 12px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">
                                <tr>
                                    <td>
                                        <div style="font-size:12px;color:#727d89;text-transform:uppercase;letter-spacing:1px;">Order number</div>
                                        <strong style="font-size:20px;">{{ $order->order_number }}</strong>
                                    </td>
                                    <td align="right">
                                        <span style="display:inline-block;padding:6px 11px;background:#fff4d8;border-radius:20px;color:#785b18;font-size:12px;font-weight:bold;">{{ strtoupper($order->status) }}</span>
                                    </td>
                                </tr>
                            </table>
                            <div style="margin-top:5px;color:#727d89;font-size:13px;">Placed {{ $order->created_at?->format('d M Y, H:i') }}</div>
                            <a href="{{ route('orders.show', $order) }}" style="display:inline-block;margin-top:18px;padding:11px 17px;background:#201b17;border-radius:7px;color:#fff;text-decoration:none;font-weight:bold;">View order in admin</a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:14px 30px;">
                            <h2 style="margin:0 0 12px;font-size:17px;">Customer details</h2>
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;background:#f7f8fa;border-radius:8px;">
                                <tr><td style="padding:12px 14px;color:#727d89;width:130px;">Name</td><td style="padding:12px 14px;font-weight:bold;">{{ $order->customer_name }}</td></tr>
                                <tr><td style="padding:0 14px 12px;color:#727d89;">Phone</td><td style="padding:0 14px 12px;">{{ $order->customer_phone }}</td></tr>
                                <tr><td style="padding:0 14px 12px;color:#727d89;">Email</td><td style="padding:0 14px 12px;">{{ $order->customer_email ?: 'Not provided' }}</td></tr>
                                <tr><td style="padding:0 14px 12px;color:#727d89;">Address</td><td style="padding:0 14px 12px;">{{ $order->shipping_address }}{{ $order->shipping_area ? ', '.$order->shipping_area : '' }}, {{ $order->shipping_city }}</td></tr>
                                @if ($order->customer_note)
                                    <tr><td style="padding:0 14px 12px;color:#727d89;">Note</td><td style="padding:0 14px 12px;">{{ $order->customer_note }}</td></tr>
                                @endif
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:10px 30px 16px;">
                            <h2 style="margin:0 0 10px;font-size:17px;">Items ordered</h2>
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">
                                <thead>
                                    <tr>
                                        <th align="left" style="padding:9px 0;border-bottom:1px solid #e6e9ed;color:#727d89;font-size:12px;text-transform:uppercase;">Product</th>
                                        <th align="center" style="padding:9px 6px;border-bottom:1px solid #e6e9ed;color:#727d89;font-size:12px;text-transform:uppercase;">Qty</th>
                                        <th align="right" style="padding:9px 0;border-bottom:1px solid #e6e9ed;color:#727d89;font-size:12px;text-transform:uppercase;">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($order->items as $item)
                                        <tr>
                                            <td style="padding:12px 0;border-bottom:1px solid #eef0f2;"><strong>{{ $item->product_name }}</strong><div style="font-size:12px;color:#727d89;">{{ $item->sku ?: 'No SKU' }} · {{ number_format((float) $item->unit_price, 0) }} {{ $order->currency }} each</div></td>
                                            <td align="center" style="padding:12px 6px;border-bottom:1px solid #eef0f2;">{{ $item->quantity }}</td>
                                            <td align="right" style="padding:12px 0;border-bottom:1px solid #eef0f2;white-space:nowrap;">{{ number_format((float) $item->line_total, 0) }} {{ $order->currency }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="margin-top:14px;border-collapse:collapse;">
                                <tr><td style="padding:4px 0;color:#727d89;">Subtotal</td><td align="right">{{ number_format((float) $order->subtotal, 0) }} {{ $order->currency }}</td></tr>
                                @if ((float) $order->discount_amount > 0)
                                    <tr>
                                        <td style="padding:4px 0;color:#727d89;">Discount {{ $order->coupon_code ? '('.$order->coupon_code.')' : '' }}</td>
                                        <td align="right">−{{ number_format((float) $order->discount_amount, 0) }} {{ $order->currency }}</td>
                                    </tr>
                                @endif
                                <tr><td style="padding:4px 0;color:#727d89;">Delivery</td><td align="right">{{ number_format((float) $order->shipping_amount, 0) }} {{ $order->currency }}</td></tr>
                                <tr><td style="padding:12px 0 0;border-top:1px solid #dfe3e8;font-size:17px;font-weight:bold;">Total · Cash on Delivery</td><td align="right" style="padding:12px 0 0;border-top:1px solid #dfe3e8;font-size:17px;font-weight:bold;">{{ number_format((float) $order->total, 0) }} {{ $order->currency }}</td></tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:16px;background:#f7f8fa;color:#7a8490;font-size:12px;">Automated order notification from {{ config('store.name') }}.</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
