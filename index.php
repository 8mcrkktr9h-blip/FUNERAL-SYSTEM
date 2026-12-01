<?php
session_start();
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/classes/User.php';

$user = new User();

// Check if already logged in
if ($user->isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

// Check remember me cookie
if ($user->checkRememberMe()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        if ($user->login($username, $password, $remember)) {
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?></title>
    <link rel="icon" type="image/png" href="assets/images/funero.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,500;1,600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        /* ============ Tokens ============ */
        :root {
            --green-900: #0f211b;
            --green-800: #1d322d;
            --green-700: #1d3a30;
            --sage:      #4f6b5c;
            --gold:      #c9b48a;
            --gold-soft: #d4b06a;
            --gold-text: #7a5a1c;   /* gold dark enough for cream backgrounds (≈5.6:1) */
            --cream:     #fbf7ef;
            --ink:       #1f2a26;
            --muted:     #4d5a54;   /* ≈7:1 on cream */
            --line:      #ddd3bf;
            --danger:    #9b2c2c;
        }

        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body {
            font-family: 'Inter', system-ui, sans-serif;
            color: var(--ink);
            background: var(--green-900);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 16px;
            overflow-x: hidden;
        }

        /* ============ Sky ============ */
        .sky {
            position: fixed;
            inset: 0;
            z-index: 0;
            overflow: hidden;
            pointer-events: none;
            background: linear-gradient(180deg, #0f211b 0%, #1d3a30 35%, #4f6b5c 70%, #c9b48a 100%);
        }
        .ray {
            position: absolute;
            top: -10%;
            width: 22vw;
            height: 120%;
            background: linear-gradient(180deg, rgba(255, 244, 214, .22), rgba(255, 244, 214, 0) 75%);
            transform-origin: top center;
            filter: blur(6px);
            animation: ray-pulse 9s ease-in-out infinite;
        }
        .ray-1 { left: 12%; transform: rotate(18deg); }
        .ray-2 { left: 42%; transform: rotate(4deg);  animation-delay: -3s; }
        .ray-3 { left: 70%; transform: rotate(-14deg); animation-delay: -6s; }
        @keyframes ray-pulse {
            0%, 100% { opacity: .25; }
            50%      { opacity: .7; }
        }

        /* ============ Doves ============ */
        /* .dove   = travels across the screen (translate)
           .dove-bob = gentle up/down bob
           .wing   = flap around the shoulder                    */
        .dove {
            position: absolute;
            left: 0;
            will-change: transform;
            animation: fly-straight linear infinite;
        }
        .dove svg {
            display: block;
            width: 100%;
            height: auto;
            overflow: visible;
            filter: drop-shadow(0 8px 10px rgba(10, 20, 16, .28));
        }
        .dove-bob { animation: bob 1.1s ease-in-out infinite; }

        .dove-1 { width: 110px; top: 18%; animation-duration: 22s; animation-delay: -4s; }
        .dove-2 { width: 78px;  top: 62%; animation-name: fly-rise; animation-duration: 28s; animation-delay: -15s; }
        .dove-3 { width: 56px;  top: 34%; animation-duration: 34s; animation-delay: -26s; opacity: .6; }
        .dove-3 svg { filter: drop-shadow(0 4px 5px rgba(10, 20, 16, .18)); }

        @keyframes fly-straight {
            from { transform: translate3d(-160px, 0, 0); }
            to   { transform: translate3d(calc(100vw + 160px), -30px, 0); }
        }
        @keyframes fly-rise {           /* diagonal climb */
            from { transform: translate3d(-160px, 0, 0); }
            to   { transform: translate3d(calc(100vw + 160px), -42vh, 0); }
        }
        @keyframes bob {
            0%, 100% { transform: translateY(0); }
            50%      { transform: translateY(-6px); }
        }

        .wing {
            transform-box: fill-box;          /* origin is measured on the wing itself */
            transform-origin: 85% 95%;        /* the shoulder: bottom-right of the wing */
            animation: flap .55s ease-in-out infinite;
        }
        .wing-back { animation-delay: -.05s; }
        @keyframes flap {
            0%, 100% { transform: rotate(0deg)   scaleY(1); }
            50%      { transform: rotate(-38deg) scaleY(.55); }  /* swing down + fold */
        }

        /* ============ Feathers ============ */
        .feather {
            position: absolute;
            top: -60px;
            width: 26px;
            opacity: 0;
            animation: drift 19s linear infinite;
        }
        .feather svg { display: block; width: 100%; height: auto; }
        .feather-1 { left: 22%; animation-delay: -3s; }
        .feather-2 { left: 78%; width: 20px; animation-duration: 24s; animation-delay: -14s; }
        @keyframes drift {
            0%   { transform: translate3d(0, 0, 0) rotate(0deg);        opacity: 0; }
            8%   { opacity: .85; }
            25%  { transform: translate3d(40px, 25vh, 0) rotate(90deg); }
            50%  { transform: translate3d(-30px, 50vh, 0) rotate(200deg); }
            75%  { transform: translate3d(35px, 75vh, 0) rotate(290deg); }
            92%  { opacity: .7; }
            100% { transform: translate3d(0, 108vh, 0) rotate(380deg);  opacity: 0; }
        }

        /* ============ Card ============ */
        .login-card {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 960px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            border-radius: 28px;
            overflow: hidden;
            box-shadow: 0 30px 70px rgba(5, 15, 11, .45), 0 4px 14px rgba(5, 15, 11, .25);
            animation: card-in .8s cubic-bezier(.2, .8, .2, 1) both;
        }
        @keyframes card-in {
            from { opacity: 0; transform: translateY(28px) scale(.98); }
            to   { opacity: 1; transform: none; }
        }

        /* Left panel */
        .brand {
            background: var(--green-800);
            color: #e9e3d6;
            padding: 52px 44px;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .brand-logo {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: #f6efe1;
            border: 4px solid var(--gold);
            box-shadow: 0 0 0 6px rgba(201, 180, 138, .15), 0 14px 26px rgba(0, 0, 0, .3);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            margin-bottom: 24px;
        }
        .brand-logo img { width: 100%; height: 100%; object-fit: cover; }
        .brand-eyebrow {
            font-size: .72rem;
            font-weight: 600;
            letter-spacing: .32em;
            color: var(--gold);
            margin: 0 0 10px;
        }
        .brand-title {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-weight: 700;
            font-size: clamp(1.7rem, 3vw, 2.2rem);
            line-height: 1.15;
            color: #fff;
            margin: 0 0 20px;
        }
        .brand-desc {
            font-size: .8rem;
            line-height: 1.65;
            color: #cfc8b8;   /* ≈9:1 on #1d322d */
            max-width: 340px;
            margin: 0;
        }

        /* Right panel */
        .form-panel {
            background: var(--cream);
            padding: 56px 48px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .form-title {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-style: italic;
            font-weight: 600;
            font-size: 2.6rem;
            color: var(--green-800);
            margin: 0 0 6px;
        }
        .form-sub { color: var(--muted); font-size: .92rem; margin: 0 0 28px; }

        .alert {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            border-radius: 12px;
            font-size: .88rem;
            margin-bottom: 20px;
        }
        .alert svg { flex: 0 0 auto; }
        .alert-error   { background: #fbeaea; color: var(--danger); border: 1px solid #efc7c7; }
        .alert-success { background: #e8f3ec; color: #1e5b3a; border: 1px solid #bfdcc9; }

        .field { margin-bottom: 18px; }
        .field label {
            display: block;
            font-size: .78rem;
            font-weight: 600;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: var(--green-800);
            margin-bottom: 8px;
        }
        .field input {
            width: 100%;
            height: 50px;
            padding: 0 16px;
            border-radius: 12px;
            border: 1.5px solid var(--line);
            background: #fff;
            font: inherit;
            font-size: .95rem;
            color: var(--ink);
            transition: border-color .2s, box-shadow .2s;
        }
        .field input::placeholder { color: #7c8580; }
        .field input:focus {
            outline: none;
            border-color: var(--gold-soft);
            box-shadow: 0 0 0 4px rgba(212, 176, 106, .35);
        }

        .options {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin: 4px 0 26px;
            font-size: .88rem;
        }
        .remember { display: inline-flex; align-items: center; gap: 8px; color: var(--muted); cursor: pointer; }
        .remember input { width: 17px; height: 17px; accent-color: var(--green-800); }
        .forgot { color: var(--gold-text); font-weight: 500; text-decoration: none; }
        .forgot:hover { text-decoration: underline; }

        .btn-login {
            width: 100%;
            height: 52px;
            border: 0;
            border-radius: 999px;
            background: var(--green-800);
            color: #fff;
            font: inherit;
            font-weight: 600;
            letter-spacing: .18em;
            cursor: pointer;
            box-shadow: 0 10px 22px rgba(29, 50, 45, .3);
            transition: transform .2s, box-shadow .2s, background .2s;
        }
        .btn-login:hover { transform: translateY(-2px); background: #24423a; box-shadow: 0 14px 28px rgba(29, 50, 45, .38); }
        .btn-login:active { transform: translateY(0); }

        /* ── Show password + Caps Lock ── */
        .pw-field { position: relative; display: flex; }
        .pw-field input { padding-right: 52px; }
        .pw-toggle {
            position: absolute;
            right: 3px;
            top: 50%;
            transform: translateY(-50%);
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 0;
            border-radius: 10px;
            background: transparent;
            color: #5f6b65;
            cursor: pointer;
            transition: color .2s, background-color .2s;
        }
        .pw-toggle:hover { color: #13261f; background: #f3ede1; }
        .pw-toggle:focus-visible { outline: 3px solid #c9a35a; outline-offset: 1px; }
        .pw-slash {
            stroke-dasharray: 23;
            stroke-dashoffset: 23;          /* fully hidden */
            transition: stroke-dashoffset .3s ease;
        }
        .pw-toggle.is-on .pw-slash { stroke-dashoffset: 0; }   /* drawn in */
        .pw-caps {
            min-height: 18px;
            margin: 6px 0 0;
            font-size: 13px;
            color: #854F0B;                 /* ≈6:1 on cream */
        }
        .pw-caps:not(:empty)::before { content: "\26A0\FE0E  "; }
        @media (prefers-reduced-motion: reduce) {
            .pw-toggle, .pw-slash { transition: none; }
        }

        /* Visible keyboard focus everywhere */
        .remember input:focus-visible,
        .forgot:focus-visible,
        .btn-login:focus-visible {
            outline: 3px solid var(--gold-soft);
            outline-offset: 3px;
        }

        /* Fields appear one by one after the card */
        .reveal { animation: rise-in .6s ease both; }
        .reveal:nth-child(1) { animation-delay: .45s; }
        .reveal:nth-child(2) { animation-delay: .55s; }
        .reveal:nth-child(3) { animation-delay: .65s; }
        .reveal:nth-child(4) { animation-delay: .75s; }
        .login-form > * { animation: rise-in .6s ease both; }
        .login-form > :nth-child(1) { animation-delay: .7s; }
        .login-form > :nth-child(2) { animation-delay: .82s; }
        .login-form > :nth-child(3) { animation-delay: .94s; }
        .login-form > :nth-child(4) { animation-delay: 1.06s; }
        @keyframes rise-in {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: none; }
        }

        /* ============ Responsive ============ */
        @media (max-width: 820px) {
            body { align-items: flex-start; padding: 24px 16px; }
            .login-card { grid-template-columns: 1fr; max-width: 480px; }
            .brand { padding: 36px 24px 30px; }
            .brand-logo { width: 110px; height: 110px; margin-bottom: 16px; }
            .brand-desc { display: none; }        /* keeps the form close to the top */
            .form-panel { padding: 36px 24px 40px; }
            .form-title { font-size: 2.2rem; }
            /* doves stay in the sky above / below the card, smaller */
            .dove-1 { width: 80px; top: 3%; }
            .dove-2 { width: 58px; top: 92%; }
            .dove-3 { width: 42px; top: 8%; }
        }

        /* ============ Reduced motion ============ */
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation: none !important;
                transition: none !important;
            }
            .feather { display: none; }
            .dove-1 { transform: translateX(6vw); }
            .dove-2 { transform: translateX(80vw); }
            .dove-3 { display: none; }
        }
    </style>
</head>
<body class="login-page">

    <!-- ===== Decorative sky (hidden from screen readers, not clickable) ===== -->
    <div class="sky" aria-hidden="true">
        <span class="ray ray-1"></span>
        <span class="ray ray-2"></span>
        <span class="ray ray-3"></span>

        <!-- Reusable dove drawing; each <use> below is one dove -->
        <svg width="0" height="0" style="position:absolute">
            <defs>
                <symbol id="dove" viewBox="0 0 120 80">
                    <!-- back wing (grey) -->
                    <path class="wing wing-back" fill="#dcd8cc"
                          d="M66 36 C58 22 44 10 22 4 C26 9 24 12 28 15 C24 16 26 20 31 22 C27 24 30 27 36 28 C34 31 40 33 48 36 Z"/>
                    <!-- tail (fanned) -->
                    <path fill="#f1eee6"
                          d="M30 44 L6 36 C9 40 7 42 10 44 C6 46 8 49 11 50 C8 53 11 55 14 55 L34 50 Z"/>
                    <!-- body -->
                    <path fill="#ffffff"
                          d="M28 46 C38 36 60 34 80 36 C88 37 94 40 96 44 C92 52 78 58 58 58 C44 58 34 53 28 46 Z"/>
                    <!-- head -->
                    <circle cx="94" cy="36" r="10" fill="#ffffff"/>
                    <!-- beak -->
                    <path fill="#d4b06a" d="M103 34 L112 37 L103 40 Z"/>
                    <!-- eye -->
                    <circle cx="97" cy="34" r="1.8" fill="#1d2622"/>
                    <!-- front wing (white, scalloped tips) -->
                    <path class="wing wing-front" fill="#ffffff" stroke="#e7e2d6" stroke-width=".8"
                          d="M74 40 C66 26 52 12 30 2 C33 8 31 11 35 14 C31 16 34 20 39 21 C35 24 39 27 45 28 C43 31 48 34 55 36 C54 39 60 41 66 42 Z"/>
                </symbol>
                <symbol id="olive" viewBox="0 0 40 24">
                    <path d="M2 4 C14 8 26 14 38 22" stroke="#6b7a3a" stroke-width="1.6" fill="none"/>
                    <ellipse cx="12" cy="5"  rx="5" ry="2.2" fill="#7f9145" transform="rotate(-20 12 5)"/>
                    <ellipse cx="18" cy="15" rx="5" ry="2.2" fill="#6f8340" transform="rotate(35 18 15)"/>
                    <ellipse cx="26" cy="10" rx="5" ry="2.2" fill="#7f9145" transform="rotate(-10 26 10)"/>
                    <ellipse cx="32" cy="20" rx="4.5" ry="2" fill="#6f8340" transform="rotate(40 32 20)"/>
                </symbol>
                <symbol id="feather" viewBox="0 0 20 60">
                    <path fill="#ffffff" d="M10 0 C18 12 18 34 10 52 C2 34 2 12 10 0 Z"/>
                    <path d="M10 4 L10 60" stroke="#d8d2c4" stroke-width="1"/>
                </symbol>
            </defs>
        </svg>

        <div class="dove dove-1"><div class="dove-bob">
            <svg viewBox="0 0 132 84">
                <use href="#dove" width="120" height="80"/>
                <use href="#olive" x="100" y="36" width="32" height="20"/>
            </svg>
        </div></div>
        <div class="dove dove-2"><div class="dove-bob">
            <svg viewBox="0 0 120 80"><use href="#dove" width="120" height="80"/></svg>
        </div></div>
        <div class="dove dove-3"><div class="dove-bob">
            <svg viewBox="0 0 120 80"><use href="#dove" width="120" height="80"/></svg>
        </div></div>

        <div class="feather feather-1"><svg viewBox="0 0 20 60"><use href="#feather"/></svg></div>
        <div class="feather feather-2"><svg viewBox="0 0 20 60"><use href="#feather"/></svg></div>
    </div>

    <!-- ===== Login card ===== -->
    <main class="login-card">
        <section class="brand">
            <div class="brand-logo">
                <img src="assets/images/funero.png" alt="San Guillermo Funeral Services logo"
                     onerror="this.style.display='none'">
            </div>
            <p class="brand-eyebrow">ST. PETER CHAPEL</p>
            <h1 class="brand-title">San Guillermo Funeral Services</h1>
            <p class="brand-desc">Web-Based Funeral Home Management System with Descriptive Service Demand Analysis for San Guillermo Funeral Parlor</p>
        </section>

        <section class="form-panel">
            <h2 class="form-title reveal">Welcome back</h2>
            <p class="form-sub reveal">Log in to access your management portal.</p>

            <?php if ($error): ?>
                <div class="alert alert-error reveal" role="alert">
                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                    </svg>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success reveal" role="status">
                    <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                    </svg>
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" class="login-form">
                <div class="field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" placeholder="Enter your username"
                           autocomplete="username" required
                           value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="pw-field">
                        <input type="password" id="password" name="password" placeholder="Enter your password"
                               autocomplete="current-password" aria-describedby="pwCaps" required>
                        <button type="button" class="pw-toggle" id="pwToggle" aria-label="Show password"
                                aria-pressed="false" aria-controls="password">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/>
                                <circle cx="12" cy="12" r="3"/>
                                <path class="pw-slash" d="M4 4l16 16"/>
                            </svg>
                        </button>
                    </div>
                    <p class="pw-caps" id="pwCaps" aria-live="polite"></p>
                </div>

                <div class="options">
                    <label class="remember">
                        <input type="checkbox" name="remember" id="remember">
                        <span>Remember me</span>
                    </label>
                    <a href="#" class="forgot" onclick="alert('Please contact your administrator to reset your password.'); return false;">Forgot password?</a>
                </div>

                <button type="submit" name="login" class="btn-login">LOG IN</button>
            </form>
        </section>
    </main>

    <script>
    (function () {
        var input  = document.getElementById('password');
        var toggle = document.getElementById('pwToggle');
        var caps   = document.getElementById('pwCaps');
        if (!input || !toggle) return;

        function setVisible(show) {
            input.type = show ? 'text' : 'password';
            toggle.classList.toggle('is-on', show);
            toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
            toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        }

        // Eye button: show/hide, keep the cursor at the end of the text
        toggle.addEventListener('click', function () {
            setVisible(input.type === 'password');
            input.focus();
            var end = input.value.length;
            try { input.setSelectionRange(end, end); } catch (e) {}
        });

        // Caps Lock warning
        function checkCaps(e) {
            if (!e.getModifierState) return;
            caps.textContent = e.getModifierState('CapsLock') ? 'Caps Lock is on' : '';
        }
        input.addEventListener('keydown', checkCaps);
        input.addEventListener('keyup', checkCaps);
        input.addEventListener('blur', function () { caps.textContent = ''; });

        // Never leave the password visible after submitting
        if (input.form) {
            input.form.addEventListener('submit', function () { setVisible(false); });
        }
    })();
    </script>
</body>
</html>
