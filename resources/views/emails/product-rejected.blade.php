<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f1f1f0;font-family:'Segoe UI',Arial,sans-serif;color:#122f29;">
    <div style="max-width:520px;margin:0 auto;padding:24px 16px;">
        <div style="background:#122f29;color:#fff;border-radius:14px 14px 0 0;padding:22px 24px;">
            <div style="font-weight:800;letter-spacing:-.02em;font-size:18px;">Valus<span style="color:#a38857;">plus</span></div>
        </div>
        <div style="background:#fff;border-radius:0 0 14px 14px;padding:24px;box-shadow:0 8px 24px rgba(18,47,41,.08);">
            <p style="margin:0 0 4px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#e11d48;font-weight:700;">Not approved</p>
            <h1 style="margin:0 0 12px;font-size:20px;color:#122f29;">"{{ $product->name }}" needs changes</h1>
            <p style="margin:0 0 16px;font-size:14px;line-height:1.7;color:#33413c;">An admin reviewed your product and it wasn't approved for the marketplace yet.</p>
            @if ($reason)
                <div style="background:#fff1f2;border:1px solid #fecdd3;border-radius:10px;padding:12px 14px;margin:0 0 16px;">
                    <p style="margin:0 0 4px;font-size:12px;color:#9f1239;font-weight:700;">Reason</p>
                    <p style="margin:0;font-size:14px;color:#9f1239;">{{ $reason }}</p>
                </div>
            @endif
            <p style="margin:0 0 20px;font-size:14px;line-height:1.7;color:#33413c;">You can edit the product to address this and resubmit it for review.</p>
            <a href="{{ route('vendor.products.show', $product) }}" style="display:inline-block;background:#122f29;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 22px;border-radius:9999px;">Edit product</a>
        </div>
        <p style="text-align:center;color:#8a968f;font-size:12px;margin:16px 0 0;">{{ config('app.name') }} marketplace</p>
    </div>
</body>
</html>
