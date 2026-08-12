<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>We'll be right back · {{ config('app.name') }}</title>
    @include('partials.favicon')
    @php($community = config('support.community') ?: config('support.telegram'))
    <style>
        :root { --pine:#122f29; --pine-600:#1e463c; --gold:#a38857; --gold-bright:#b89b68; --cream:#f1f1f0; --muted:rgba(241,241,240,.62); }
        * { box-sizing:border-box; margin:0; padding:0; }
        body {
            font-family:'Poppins',ui-sans-serif,system-ui,sans-serif;
            background:radial-gradient(1200px 600px at 50% -10%, #1b4238 0%, var(--pine) 55%), var(--pine);
            color:var(--cream); min-height:100vh;
            display:flex; align-items:center; justify-content:center; padding:1.5rem; overflow-x:hidden;
        }
        .card { width:100%; max-width:34rem; text-align:center; }
        .brand { margin-bottom:2rem; }
        .brand img { height:2.25rem; width:auto; display:inline-block; }
        .badge {
            display:inline-flex; align-items:center; gap:.5rem;
            background:rgba(163,136,87,.15); color:var(--gold-bright);
            border:1px solid rgba(163,136,87,.3); border-radius:9999px;
            padding:.4rem 1rem; font-size:.8rem; font-weight:600; margin-bottom:1.25rem;
        }
        .dot { width:.5rem; height:.5rem; border-radius:50%; background:var(--gold); animation:pulse 1.6s ease-in-out infinite; }
        @keyframes pulse { 0%,100%{opacity:1;} 50%{opacity:.35;} }
        h1 { font-size:clamp(1.75rem,6vw,2.6rem); font-weight:700; letter-spacing:-.02em; margin-bottom:.85rem; color:#fff; }
        .lead { color:var(--muted); font-size:1rem; line-height:1.7; margin-bottom:2rem; }

        .timer { display:flex; align-items:flex-start; justify-content:center; gap:.5rem; margin-bottom:2.25rem; }
        .unit { display:flex; flex-direction:column; align-items:center; gap:.5rem; }
        .num {
            font-family:'JetBrains Mono',ui-monospace,monospace; font-weight:700;
            font-size:clamp(1.6rem,7vw,2.4rem); line-height:1; color:#fff;
            background:linear-gradient(180deg, rgba(255,255,255,.08), rgba(255,255,255,.02));
            border:1px solid rgba(163,136,87,.28); border-radius:.9rem;
            padding:.7rem .55rem; min-width:clamp(3rem,15vw,4.25rem);
            box-shadow:inset 0 1px 0 rgba(255,255,255,.06);
        }
        .lbl { font-size:.62rem; letter-spacing:.14em; text-transform:uppercase; color:var(--muted); }
        .sep { font-family:'JetBrains Mono',monospace; font-weight:700; font-size:clamp(1.3rem,6vw,2rem); color:var(--gold); padding-top:.6rem; }

        .cta {
            display:inline-flex; align-items:center; gap:.6rem;
            background:var(--gold); color:var(--pine); font-weight:600; font-size:.98rem;
            text-decoration:none; padding:.8rem 1.6rem; border-radius:9999px;
            transition:transform .15s ease, background .15s ease, box-shadow .15s ease;
        }
        .cta:hover { background:var(--gold-bright); transform:translateY(-2px); box-shadow:0 12px 28px rgba(0,0,0,.28); }
        .cta:active { transform:translateY(0) scale(.98); }

        /* Live "just joined" toast */
        .toast {
            position:fixed; left:1rem; bottom:1rem; z-index:50;
            display:flex; align-items:center; gap:.7rem; max-width:min(20rem,calc(100vw - 2rem));
            background:var(--cream); color:var(--pine);
            border-radius:.85rem; padding:.6rem .85rem;
            box-shadow:0 16px 40px rgba(0,0,0,.35);
            transform:translateY(140%); opacity:0; transition:transform .45s cubic-bezier(.22,1,.36,1), opacity .45s ease;
        }
        .toast.show { transform:translateY(0); opacity:1; }
        .toast .av {
            flex:0 0 auto; width:2.1rem; height:2.1rem; border-radius:50%;
            background:linear-gradient(135deg,var(--pine),var(--pine-600)); color:var(--gold-bright);
            display:flex; align-items:center; justify-content:center; font-weight:700; font-size:.85rem;
        }
        .toast .tx { min-width:0; text-align:left; line-height:1.25; }
        .toast .tx b { font-weight:600; }
        .toast .tx small { display:block; color:#5b6b65; font-size:.72rem; margin-top:.1rem; }

        @media (prefers-reduced-motion:reduce){
            .dot{animation:none;} .cta{transition:none;}
            .toast{transition:opacity .2s ease;}
        }
    </style>
    @include('partials.tiktok-pixel')
</head>
<body>
    <main class="card">
        <div class="brand"><img src="{{ asset('Logo/logo-white.png') }}" alt="{{ config('app.name') }}"></div>
        <div class="badge"><span class="dot"></span> Launching soon</div>
        <h1>We'll be right back</h1>
        <p class="lead">We're putting the finishing touches on Valusplus. Verification numbers, travel eSIMs, and a vetted marketplace, all from one Naira wallet. Join the community so you're first in when we open.</p>

        <div class="timer" role="timer" aria-label="Countdown">
            <div class="unit"><span class="num" data-t="d">00</span><span class="lbl">Days</span></div>
            <div class="sep">:</div>
            <div class="unit"><span class="num" data-t="h">00</span><span class="lbl">Hours</span></div>
            <div class="sep">:</div>
            <div class="unit"><span class="num" data-t="m">00</span><span class="lbl">Minutes</span></div>
            <div class="sep">:</div>
            <div class="unit"><span class="num" data-t="s">00</span><span class="lbl">Seconds</span></div>
        </div>

        @if ($community)
            <a class="cta" href="{{ $community }}" target="_blank" rel="noopener noreferrer">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.9 4.3 18.7 19.4c-.24 1.06-.87 1.32-1.76.82l-4.86-3.58-2.35 2.26c-.26.26-.48.48-.98.48l.35-4.94 9-8.13c.39-.35-.09-.54-.6-.2L6.14 13.1l-4.78-1.5c-1.04-.32-1.06-1.04.22-1.54L20.55 2.8c.86-.32 1.62.2 1.35 1.5Z"/></svg>
                Join the community
            </a>
        @endif
    </main>

    <div class="toast" id="joinToast" aria-live="polite">
        <span class="av" data-av>A</span>
        <span class="tx"><b data-name>Someone</b> just joined<small data-meta>the community</small></span>
    </div>

    <script>
    (function () {
        // Perpetual countdown: loops over a fixed period so it always shows time
        // remaining and never stops on zero.
        var PERIOD = 3 * 24 * 3600; // 3 days, in seconds
        var pad = function (n) { return String(n).padStart(2, '0'); };
        var el = {
            d: document.querySelector('[data-t="d"]'), h: document.querySelector('[data-t="h"]'),
            m: document.querySelector('[data-t="m"]'), s: document.querySelector('[data-t="s"]'),
        };
        function tick() {
            var rem = PERIOD - (Math.floor(Date.now() / 1000) % PERIOD);
            var d = Math.floor(rem / 86400); rem %= 86400;
            var h = Math.floor(rem / 3600); rem %= 3600;
            var m = Math.floor(rem / 60); var s = rem % 60;
            el.d.textContent = pad(d); el.h.textContent = pad(h);
            el.m.textContent = pad(m); el.s.textContent = pad(s);
        }
        tick(); setInterval(tick, 1000);

        // Live "just joined" notifications: shuffled, non-repeating until the
        // pool empties, then reshuffled.
        var NAMES = ['Chinedu','Amaka','Tunde','Zainab','Emeka','Bisi','Ifeanyi','Ngozi','Kelvin','Fatima',
            'Segun','Adaeze','Musa','Chioma','David','Blessing','Uche','Halima','Femi','Nkechi',
            'Ibrahim','Temi','Obinna','Grace','Yusuf','Sandra','Kunle','Aisha','Victor','Ada',
            'Samuel','Peace','Gozie','Rita','Bola','Esther','Danladi','Joy','Chidi','Mercy',
            'Frank','Evare','Saint','Precious','Tobi','Hauwa','Ekene','Lola'];
        var CITIES = ['Lagos','Abuja','Port Harcourt','Ibadan','Kano','Benin City','Enugu','Kaduna','Accra','Nairobi','London'];
        var pool = [];
        function shuffle(a) { for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = a[i]; a[i] = a[j]; a[j] = t; } return a; }
        function nextName() { if (!pool.length) pool = shuffle(NAMES.slice()); return pool.pop(); }

        var toast = document.getElementById('joinToast');
        var nameEl = toast.querySelector('[data-name]');
        var metaEl = toast.querySelector('[data-meta]');
        var avEl = toast.querySelector('[data-av]');
        var hideTimer;
        function showJoin() {
            var name = nextName();
            var city = CITIES[Math.floor(Math.random() * CITIES.length)];
            nameEl.textContent = name;
            metaEl.textContent = 'from ' + city;
            avEl.textContent = name.charAt(0).toUpperCase();
            toast.classList.add('show');
            clearTimeout(hideTimer);
            hideTimer = setTimeout(function () { toast.classList.remove('show'); }, 4200);
        }
        setTimeout(showJoin, 1800);
        setInterval(showJoin, 6000);
    })();
    </script>
</body>
</html>
