<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Launching soon · {{ config('app.name') }}</title>
    @include('partials.favicon')
    @php($community = config('support.community') ?: config('support.telegram'))
    <style>
        :root {
            --pine:#0c1f19; --pine-2:#122f29; --pine-3:#1e463c;
            --gold:#a38857; --gold-bright:#c4a86a; --cream:#f4f2ec; --muted:rgba(244,242,236,.6);
        }
        * { box-sizing:border-box; margin:0; padding:0; }
        html,body { height:100%; }
        body {
            font-family:'Poppins',ui-sans-serif,system-ui,sans-serif;
            background:var(--pine); color:var(--cream);
            min-height:100vh; display:flex; align-items:center; justify-content:center;
            padding:2rem 1.5rem; position:relative; overflow:hidden;
        }

        /* Layered background: a warm off-centre glow, concentric "signal" rings
           (a nod to verification / connectivity), and a fine grain for depth. */
        .bg { position:fixed; inset:0; z-index:0; pointer-events:none; }
        .glow {
            position:absolute; left:50%; top:-8%; width:min(90rem,150vw); aspect-ratio:1;
            transform:translateX(-50%);
            background:radial-gradient(circle at 50% 40%, rgba(163,136,87,.22), rgba(18,47,41,0) 55%);
        }
        .rings { position:absolute; left:50%; top:52%; transform:translate(-50%,-50%); width:min(150vh,150vw); height:min(150vh,150vw); }
        .rings circle { fill:none; stroke:rgba(163,136,87,.14); stroke-width:1; }
        .rings .pulse { transform-origin:center; animation:ripple 6s ease-out infinite; }
        @keyframes ripple { 0%{transform:scale(.35);opacity:.55;} 70%{opacity:0;} 100%{transform:scale(1);opacity:0;} }
        .grain {
            position:absolute; inset:0; opacity:.05; mix-blend-mode:overlay;
            background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='140'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='2'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
        }
        .vignette { position:absolute; inset:0; background:radial-gradient(120% 90% at 50% 30%, rgba(12,31,25,0) 40%, rgba(6,17,13,.75) 100%); }

        .card { position:relative; z-index:1; width:100%; max-width:36rem; text-align:center; }
        .logo { height:2.3rem; width:auto; margin-bottom:2.5rem; }

        .eyebrow {
            display:inline-flex; align-items:center; gap:.55rem;
            font-size:.72rem; font-weight:600; letter-spacing:.28em; text-transform:uppercase;
            color:var(--gold-bright); margin-bottom:1.5rem;
        }
        .eyebrow .live { position:relative; width:.5rem; height:.5rem; }
        .eyebrow .live::before, .eyebrow .live::after { content:''; position:absolute; inset:0; border-radius:50%; background:var(--gold-bright); }
        .eyebrow .live::after { animation:ping 1.8s cubic-bezier(0,0,.2,1) infinite; }
        @keyframes ping { 0%{transform:scale(1);opacity:.8;} 80%,100%{transform:scale(2.4);opacity:0;} }
        .eyebrow .bar { width:2rem; height:1px; background:linear-gradient(90deg,var(--gold-bright),transparent); }

        h1 {
            font-size:clamp(2.1rem,7.5vw,3.6rem); font-weight:800; line-height:1.02;
            letter-spacing:-.035em; color:#fff; margin-bottom:1.1rem;
        }
        h1 .accent { color:var(--gold-bright); }
        .lead { color:var(--muted); font-size:1.02rem; line-height:1.7; max-width:30rem; margin:0 auto 2.5rem; }

        /* Countdown: borderless mono numerals on a slim frosted strip with a
           gold hairline top edge, hairline dividers between units. */
        .timer {
            display:inline-flex; align-items:stretch; gap:0;
            padding:1.1rem .5rem .85rem; margin-bottom:2.5rem;
            background:rgba(255,255,255,.035); backdrop-filter:blur(6px);
            border-radius:1.1rem; border:1px solid rgba(244,242,236,.08);
            box-shadow:0 20px 50px rgba(0,0,0,.35);
            position:relative;
        }
        .timer::before { content:''; position:absolute; left:18%; right:18%; top:0; height:1px; background:linear-gradient(90deg,transparent,var(--gold),transparent); }
        .unit { display:flex; flex-direction:column; align-items:center; gap:.55rem; padding:0 clamp(.85rem,4vw,1.6rem); position:relative; }
        .unit + .unit::before { content:''; position:absolute; left:0; top:12%; bottom:28%; width:1px; background:rgba(244,242,236,.10); }
        .num {
            font-family:'JetBrains Mono',ui-monospace,monospace; font-weight:700;
            font-size:clamp(1.9rem,8vw,2.9rem); line-height:1; color:#fff; font-variant-numeric:tabular-nums;
        }
        .lbl { font-size:.6rem; letter-spacing:.18em; text-transform:uppercase; color:var(--muted); }

        .cta {
            display:inline-flex; align-items:center; gap:.6rem;
            background:linear-gradient(180deg,var(--gold-bright),var(--gold)); color:#241c0e;
            font-weight:700; font-size:.98rem; text-decoration:none;
            padding:.85rem 1.7rem; border-radius:9999px;
            box-shadow:0 10px 30px rgba(163,136,87,.35), inset 0 1px 0 rgba(255,255,255,.35);
            transition:transform .16s ease, box-shadow .16s ease, filter .16s ease;
        }
        .cta:hover { transform:translateY(-2px); filter:brightness(1.05); box-shadow:0 16px 38px rgba(163,136,87,.45), inset 0 1px 0 rgba(255,255,255,.4); }
        .cta:active { transform:translateY(0) scale(.98); }

        /* Live "just joined" toast — frosted glass */
        .toast {
            position:fixed; left:1rem; bottom:1rem; z-index:5;
            display:flex; align-items:center; gap:.7rem; max-width:min(20rem,calc(100vw - 2rem));
            background:rgba(244,242,236,.94); color:var(--pine-2); backdrop-filter:blur(8px);
            border:1px solid rgba(163,136,87,.35); border-radius:.9rem; padding:.6rem .85rem;
            box-shadow:0 18px 44px rgba(0,0,0,.4);
            transform:translateY(160%); opacity:0;
            transition:transform .5s cubic-bezier(.22,1,.36,1), opacity .5s ease;
        }
        .toast.show { transform:translateY(0); opacity:1; }
        .toast .av { flex:0 0 auto; width:2.15rem; height:2.15rem; border-radius:50%;
            background:linear-gradient(135deg,var(--pine-2),var(--pine-3)); color:var(--gold-bright);
            display:flex; align-items:center; justify-content:center; font-weight:700; font-size:.85rem; }
        .toast .tx { min-width:0; text-align:left; line-height:1.25; font-size:.9rem; }
        .toast .tx b { font-weight:700; }
        .toast .tx small { display:block; color:#5b6b65; font-size:.72rem; margin-top:.1rem; }

        @media (prefers-reduced-motion:reduce){
            .rings .pulse,.eyebrow .live::after{animation:none;}
            .cta{transition:none;} .toast{transition:opacity .2s ease;}
        }
    </style>
</head>
<body>
    <div class="bg" aria-hidden="true">
        <div class="glow"></div>
        <svg class="rings" viewBox="0 0 1000 1000" preserveAspectRatio="xMidYMid meet">
            <circle cx="500" cy="500" r="150"/>
            <circle cx="500" cy="500" r="250"/>
            <circle cx="500" cy="500" r="350"/>
            <circle cx="500" cy="500" r="450"/>
            <circle class="pulse" cx="500" cy="500" r="450" stroke="rgba(163,136,87,.35)"/>
        </svg>
        <div class="grain"></div>
        <div class="vignette"></div>
    </div>

    <main class="card">
        <img class="logo" src="{{ asset('Logo/logo-white.png') }}" alt="{{ config('app.name') }}">

        <div class="eyebrow"><span class="live"></span> Launching soon <span class="bar"></span></div>
        <h1>Something good is<br><span class="accent">almost ready.</span></h1>
        <p class="lead">One Naira wallet for verification numbers, travel eSIMs, and a vetted marketplace. We're putting on the finishing touches, join the community and be first in when the doors open.</p>

        <div class="timer" role="timer" aria-label="Countdown to launch">
            <div class="unit"><span class="num" data-t="d">00</span><span class="lbl">Days</span></div>
            <div class="unit"><span class="num" data-t="h">00</span><span class="lbl">Hours</span></div>
            <div class="unit"><span class="num" data-t="m">00</span><span class="lbl">Minutes</span></div>
            <div class="unit"><span class="num" data-t="s">00</span><span class="lbl">Seconds</span></div>
        </div>

        @if ($community)
            <div>
                <a class="cta" href="{{ $community }}" target="_blank" rel="noopener noreferrer">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.9 4.3 18.7 19.4c-.24 1.06-.87 1.32-1.76.82l-4.86-3.58-2.35 2.26c-.26.26-.48.48-.98.48l.35-4.94 9-8.13c.39-.35-.09-.54-.6-.2L6.14 13.1l-4.78-1.5c-1.04-.32-1.06-1.04.22-1.54L20.55 2.8c.86-.32 1.62.2 1.35 1.5Z"/></svg>
                    Join the community
                </a>
            </div>
        @endif
    </main>

    <div class="toast" id="joinToast" aria-live="polite">
        <span class="av" data-av>A</span>
        <span class="tx"><b data-name>Someone</b> just joined<small data-meta>the community</small></span>
    </div>

    <script>
    (function () {
        var PERIOD = 3 * 24 * 3600;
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
        setTimeout(showJoin, 2000);
        setInterval(showJoin, 6500);
    })();
    </script>
</body>
</html>
