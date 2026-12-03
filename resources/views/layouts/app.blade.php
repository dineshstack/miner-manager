<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Miners') · Miner Manager</title>
    <style>
        :root { --bg:#f6f7f9; --card:#fff; --text:#1d2330; --muted:#5f6b7a; --line:#dde2e8; --accent:#1f6feb; --danger:#c62828; --ok:#1b7f3b; }
        * { box-sizing: border-box; }
        body { margin:0; font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; background:var(--bg); color:var(--text); }
        header { background:var(--card); border-bottom:1px solid var(--line); }
        header .wrap { display:flex; gap:16px; align-items:center; justify-content:space-between; }
        .wrap { max-width:960px; margin:0 auto; padding:14px 16px; }
        nav { display:flex; gap:14px; align-items:center; flex-wrap:wrap; }
        a { color:var(--accent); text-decoration:none; } a:hover { text-decoration:underline; }
        .brand { font-weight:700; color:var(--text); }
        .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:20px; margin:18px 0; }
        .narrow { max-width:420px; margin-left:auto; margin-right:auto; }
        h1 { font-size:22px; margin:0 0 12px; } h2 { font-size:17px; margin:0 0 10px; }
        label { display:block; font-weight:600; margin:12px 0 4px; }
        input[type=text], input[type=email], input[type=password], input[type=file] { width:100%; padding:9px 10px; border:1px solid var(--line); border-radius:7px; font:inherit; background:#fff; }
        button, .button { display:inline-block; margin-top:14px; padding:9px 16px; border:0; border-radius:7px; background:var(--accent); color:#fff; font:inherit; font-weight:600; cursor:pointer; }
        button.secondary { background:#e9edf2; color:var(--text); } button.danger { background:var(--danger); }
        .link-button { background:none; color:var(--accent); padding:0; margin:0; font-weight:400; }
        .hint { color:var(--muted); font-size:13px; margin-top:4px; }
        .error { color:var(--danger); font-size:13px; margin-top:4px; }
        .flash { background:#e8f5ec; color:var(--ok); border:1px solid #c5e6cf; padding:10px 14px; border-radius:8px; margin-top:18px; }
        .table-wrap { overflow-x:auto; }
        table { width:100%; border-collapse:collapse; } th, td { text-align:left; padding:9px 8px; border-bottom:1px solid var(--line); vertical-align:top; }
        th { font-size:13px; color:var(--muted); font-weight:600; }
        code, .mono { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:13px; word-break:break-all; }
        .avatar { width:96px; height:96px; border-radius:50%; object-fit:cover; background:#e9edf2; display:block; }
        .row { display:flex; gap:12px; align-items:center; flex-wrap:wrap; }
        .qr svg { width:180px; height:180px; }
        ul.codes { columns:2; font-family:ui-monospace,Menlo,monospace; }
    </style>
</head>
<body>
<header>
    <div class="wrap">
        <a class="brand" href="{{ url('/') }}">⛏ Miner Manager</a>
        <nav>
            @auth
                <a href="{{ route('miners.index') }}">Miners</a>
                <a href="{{ route('profile.show') }}">Profile &amp; security</a>
                <form method="POST" action="{{ url('/logout') }}">
                    @csrf
                    <button type="submit" class="link-button">Log out</button>
                </form>
            @else
                <a href="{{ url('/login') }}">Log in</a>
                <a href="{{ url('/register') }}">Register</a>
            @endauth
        </nav>
    </div>
</header>

<main class="wrap">
    @php
        $statusMessages = [
            'two-factor-authentication-enabled' => 'Scan the QR code with your authenticator app, then enter a code to finish turning on two-factor authentication.',
            'two-factor-authentication-confirmed' => 'Two-factor authentication is now on.',
            'two-factor-authentication-disabled' => 'Two-factor authentication is now off.',
            'recovery-codes-generated' => 'New recovery codes generated. Store them somewhere safe.',
        ];
    @endphp

    @if (session('status'))
        <div class="flash" role="status">{{ $statusMessages[session('status')] ?? session('status') }}</div>
    @endif

    @yield('content')
</main>
</body>
</html>
