<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f1f1f0;font-family:'Segoe UI',Arial,sans-serif;color:#122f29;">
    <div style="max-width:520px;margin:0 auto;padding:24px 16px;">
        <div style="background:#122f29;color:#fff;border-radius:14px 14px 0 0;padding:22px 24px;">
            <div style="font-weight:800;letter-spacing:-.02em;font-size:18px;">Valus<span style="color:#a38857;">plus</span></div>
        </div>
        <div style="background:#fff;border-radius:0 0 14px 14px;padding:24px;box-shadow:0 8px 24px rgba(18,47,41,.08);">
            <p style="margin:0 0 4px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#a38857;font-weight:700;">New vendor application</p>
            <h1 style="margin:0 0 16px;font-size:20px;color:#122f29;">{{ $application->display_name }} wants to sell</h1>

            <table style="width:100%;border-collapse:collapse;font-size:14px;color:#33413c;">
                <tr><td style="padding:8px 0;color:#5b6b65;width:130px;">Applicant</td><td style="padding:8px 0;">{{ $application->user->email ?? '—' }}</td></tr>
                <tr><td style="padding:8px 0;color:#5b6b65;">Product type</td><td style="padding:8px 0;">{{ $application->product_type }}</td></tr>
                <tr><td style="padding:8px 0;color:#5b6b65;vertical-align:top;">Description</td><td style="padding:8px 0;">{{ \Illuminate\Support\Str::limit($application->description, 240) }}</td></tr>
                <tr><td style="padding:8px 0;color:#5b6b65;">Submitted</td><td style="padding:8px 0;">{{ $application->created_at->format('M j, Y · g:ia') }}</td></tr>
            </table>

            <p style="margin:16px 0 20px;font-size:13px;color:#5b6b65;">Applications are never auto-approved. Review the details and approve or reject from the admin panel.</p>

            <a href="{{ route('admin.vendors.applications') }}" style="display:inline-block;background:#122f29;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 22px;border-radius:9999px;">Review application</a>
        </div>
        <p style="text-align:center;color:#8a968f;font-size:12px;margin:16px 0 0;">You're receiving this because you're an admin on {{ config('app.name') }}.</p>
    </div>
</body>
</html>
