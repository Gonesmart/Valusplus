<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Page not found · {{ config('app.name') }}</title>
    @include('partials.favicon')
    <style>
        :root { --pine:#122f29; --pine-600:#1e463c; --gold:#a38857; --gold-bright:#b89b68; --cream:#f1f1f0; --sand:#e9dfcc; --muted:#5b6b65; }
        * { box-sizing:border-box; margin:0; padding:0; }
        body {
            font-family:'Poppins',ui-sans-serif,system-ui,sans-serif;
            background:var(--cream); color:var(--pine);
            min-height:100vh; display:flex; align-items:center; justify-content:center; padding:1.5rem;
        }
        .card { width:100%; max-width:32rem; text-align:center; }
        .brand { margin-bottom:3rem; }
        .brand img { height:2.25rem; width:auto; display:inline-block; }

        .icon {
            width:4rem; height:4rem; margin:0 auto 1.5rem;
            display:flex; align-items:center; justify-content:center;
            border-radius:1.25rem; background:var(--sand); color:var(--pine);
            box-shadow:0 8px 22px rgba(18,47,41,.10);
        }
        .code {
            font-weight:800; letter-spacing:-.05em; line-height:.9; color:var(--pine);
            font-size:clamp(4.5rem,20vw,8rem);
        }
        .code .z { color:var(--gold); }
        .rule { width:3rem; height:4px; border-radius:9999px; background:var(--gold); margin:1.25rem auto 0; }
        h1 { font-size:1.5rem; font-weight:700; letter-spacing:-.02em; margin:1.5rem 0 .5rem; }
        p { color:var(--muted); font-size:.95rem; line-height:1.7; margin-bottom:2rem; }

        .actions { display:flex; flex-wrap:wrap; gap:.75rem; justify-content:center; align-items:center; }
        .btn {
            display:inline-flex; align-items:center; gap:.5rem;
            background:var(--pine); color:var(--cream); font-weight:600; font-size:.95rem;
            text-decoration:none; padding:.75rem 1.5rem; border-radius:9999px;
            transition:transform .15s ease, background .15s ease, box-shadow .15s ease;
        }
        .btn:hover { background:var(--pine-600); transform:translateY(-2px); box-shadow:0 10px 24px rgba(18,47,41,.20); }
        .btn:active { transform:translateY(0) scale(.98); }
        .link { color:var(--pine); font-weight:600; font-size:.95rem; text-decoration:none; padding:.75rem .5rem; border-bottom:2px solid transparent; }
        .link:hover { border-bottom-color:var(--gold); }
        @media (prefers-reduced-motion:reduce){ .btn{transition:none;} }
    </style>
    @include('partials.tiktok-pixel')
</head>
<body>
    <main class="card">
        <div class="brand"><img src="{{ asset('Logo/logo.png') }}" alt="{{ config('app.name') }}"></div>

        <div class="icon" aria-hidden="true">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/><path d="M11 8v3"/><path d="M11 14h.01"/>
            </svg>
        </div>

        <div class="code">4<span class="z">0</span>4</div>
        <div class="rule"></div>

        <h1>Page not found</h1>
        <p>The page you're looking for doesn't exist, or it may have moved. Let's get you back on track.</p>

        <div class="actions">
            <a class="btn" href="{{ url('/') }}">
                <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 10H5m0 0l5-5m-5 5l5 5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Back to homepage
            </a>
            <a class="link" href="{{ url('/contact') }}">Contact support</a>
        </div>
    </main>
</body>
</html>
