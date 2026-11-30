<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>دخول لوحة الإدارة — {{ config('app.name', 'وصلة') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css" rel="stylesheet" crossorigin="anonymous">
    <style>
        body {
            min-height: 100vh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background: radial-gradient(circle at 50% 25%, #14A6B1 0%, #016D77 55%, #013C43 100%);
            font-family: 'Segoe UI', Tahoma, Arial, system-ui, sans-serif;
        }
        .login-card {
            width: 100%;
            max-width: 400px;
            background: #fff;
            border-radius: 18px;
            padding: 32px 28px 28px;
            box-shadow: 0 18px 50px rgba(0, 37, 42, .35);
        }
        .login-mark { display: block; width: 72px; height: 72px; margin: 0 auto 12px; }
        .login-card h1 { font-size: 1.35rem; font-weight: 800; color: #013E45; text-align: center; margin-bottom: 4px; }
        .login-card .sub { text-align: center; color: #5A7275; font-size: .9rem; margin-bottom: 24px; }
        .form-control { border-radius: 10px; padding: .7rem .9rem; }
        .form-control:focus { border-color: #14A6B1; box-shadow: 0 0 0 .2rem rgba(20, 166, 177, .2); }
        .btn-wasla { background: #016D77; border: 0; color: #fff; border-radius: 10px; padding: .75rem; font-weight: 700; }
        .btn-wasla:hover { background: #013E45; color: #fff; }
        .gold-line { width: 56px; height: 4px; border-radius: 4px; background: #FFC933; margin: 0 auto 20px; }
    </style>
</head>
<body>
    <main class="login-card">
        <svg class="login-mark" viewBox="240 150 520 560" aria-hidden="true">
            <path d="M385 300 C385 150 615 150 615 300" fill="none" stroke="#016D77" stroke-width="40" stroke-linecap="round"/>
            <path d="M315 285 H685 a36 36 0 0 1 36 33 L748 520 C752 560 735 590 700 600 H590 L500 700 L410 600 H300 C265 590 248 560 252 520 L279 318 a36 36 0 0 1 36 -33 Z" fill="#016D77"/>
            <path d="M408 445 L474 511 L598 377" fill="none" stroke="#FFC933" stroke-width="50" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <h1>لوحة إدارة وصلة</h1>
        <p class="sub">سجّلي الدخول بحساب الإدارة</p>
        <div class="gold-line"></div>

        @if ($errors->any())
            <div class="alert alert-danger py-2 small" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('admin.login.submit') }}" novalidate>
            @csrf
            <div class="mb-3">
                <label for="email" class="form-label">البريد الإلكتروني</label>
                <input id="email" name="email" type="email" class="form-control" value="{{ old('email') }}" required autofocus autocomplete="username" dir="ltr">
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">كلمة المرور</label>
                <input id="password" name="password" type="password" class="form-control" required autocomplete="current-password" dir="ltr">
            </div>
            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                <label class="form-check-label" for="remember">تذكّرني على هذا الجهاز</label>
            </div>
            <button type="submit" class="btn btn-wasla w-100">دخول</button>
        </form>
    </main>
</body>
</html>
