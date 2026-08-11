<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f1f1f0;font-family:'Segoe UI',Arial,sans-serif;color:#122f29;">
    <div style="max-width:520px;margin:0 auto;padding:24px 16px;">
        <div style="background:#122f29;color:#fff;border-radius:14px 14px 0 0;padding:22px 24px;">
            <div style="font-weight:800;letter-spacing:-.02em;font-size:18px;">Valus<span style="color:#a38857;">plus</span></div>
        </div>
        <div style="background:#fff;border-radius:0 0 14px 14px;padding:24px;box-shadow:0 8px 24px rgba(18,47,41,.08);">
            <p style="margin:0 0 4px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#059669;font-weight:700;">Approved</p>
            <h1 style="margin:0 0 12px;font-size:20px;color:#122f29;">"{{ $product->name }}" is live</h1>
            <p style="margin:0 0 20px;font-size:14px;line-height:1.7;color:#33413c;">Good news, an admin reviewed and approved your product. It's now live on the marketplace and available for customers to buy. Make sure you have accounts in stock so orders can be fulfilled instantly.</p>
            <a href="{{ route('vendor.products.show', $product) }}" style="display:inline-block;background:#122f29;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 22px;border-radius:9999px;">View product</a>
        </div>
        <p style="text-align:center;color:#8a968f;font-size:12px;margin:16px 0 0;">{{ config('app.name') }} marketplace</p>
    </div>
</body>
</html>
