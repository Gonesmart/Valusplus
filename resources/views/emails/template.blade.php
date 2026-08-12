{{-- Shared branded shell for admin-editable transactional emails. Receives a
     plain-text $body (already placeholder-substituted) which is rendered as
     paragraphs, plus an optional call-to-action button. --}}
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f1f1f0;font-family:'Segoe UI',Arial,sans-serif;color:#122f29;">
    <div style="max-width:520px;margin:0 auto;padding:24px 16px;">
        <div style="background:#122f29;color:#fff;border-radius:14px 14px 0 0;padding:22px 24px;">
            <div style="font-weight:800;letter-spacing:-.02em;font-size:18px;">Valus<span style="color:#a38857;">plus</span></div>
        </div>
        <div style="background:#fff;border-radius:0 0 14px 14px;padding:24px;box-shadow:0 8px 24px rgba(18,47,41,.08);">
            @foreach (preg_split('/\n\s*\n/', trim($body)) as $paragraph)
                <p style="margin:0 0 16px;font-size:14px;line-height:1.7;color:#33413c;">{!! nl2br(e($paragraph)) !!}</p>
            @endforeach

            @if (! empty($actionUrl) && ! empty($actionText))
                <a href="{{ $actionUrl }}" style="display:inline-block;margin-top:4px;background:#122f29;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 22px;border-radius:9999px;">{{ $actionText }}</a>
            @endif
        </div>
        <p style="text-align:center;color:#8a968f;font-size:12px;margin:16px 0 0;">{{ config('app.name') }}</p>
    </div>
</body>
</html>
