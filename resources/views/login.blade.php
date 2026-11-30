<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Sign in · Butchery log</title>
<link rel="stylesheet" href="{{ asset('css/butchery.css') }}?v={{ filemtime(public_path('css/butchery.css')) }}">
<style>
.login{min-height:100vh;display:grid;place-items:center;padding:16px}
.login .card{width:min(420px,100%)}
.login .top{margin-bottom:18px}
.login form{background:var(--sf);border:1px solid var(--ln);border-radius:14px;padding:20px}
.login .go{margin:8px 0 0}
.login .chk{margin:6px 0 12px}
</style>
</head>
<body>
<div class="login">
<div class="card">
<header class="top">
<div class="brand">
<div class="logo" aria-hidden="true">🐐</div>
<div>
<h1>Butchery log</h1>
<p class="sub">Receiving, slaughter, sales and payments</p>
</div>
</div>
</header>
<form method="post" action="{{ url('/login') }}">
@csrf
@if ($errors->any())
<div class="msg warn" role="alert">{{ $errors->first() }}</div>
@endif
<label>Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
<label>Password<input type="password" name="password" autocomplete="current-password" required></label>
<label class="chk"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
<button class="go" type="submit">Sign in</button>
</form>
</div>
</div>
</body>
</html>
