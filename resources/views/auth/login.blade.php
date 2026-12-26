@extends('layouts.app')

@section('title', 'تسجيل الدخول')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <div class="card">
            <h1 class="page-title">تسجيل الدخول</h1>
            <p class="page-desc">مرحبًا بك مجددًا، يرجى إدخال بياناتك للوصول إلى المنظومة.</p>

            @if(session('status'))
                <div class="alert alert-success" role="status"><strong>تم:</strong> {{ session('status') }}</div>
            @endif

            @if($errors->any())
                <div class="alert alert-error" role="alert"><strong>خطأ:</strong> {{ $errors->first() }}</div>
            @endif

            <form method="post" action="{{ route('login.attempt') }}" onsubmit="const b=this.querySelector('button[type=submit]');b.disabled=true;b.textContent='جارٍ التحقق...';">
                @csrf
                <div class="field">
                    <label for="login">اسم المستخدم أو البريد الإلكتروني</label>
                    <input id="login" name="login" type="text" class="input" value="{{ old('login') }}" required autofocus autocomplete="username" placeholder="مثال: ahmed.ali">
                </div>

                <div class="field">
                    <label for="password">كلمة المرور</label>
                    <div class="password-wrap">
                        <input id="password" name="password" type="password" class="input" required autocomplete="current-password">
                        <button type="button" class="password-toggle" id="password-toggle" aria-label="إظهار كلمة المرور">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <div class="field">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:400">
                        <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                        تذكرني على هذا الجهاز
                    </label>
                </div>

                <button type="submit" class="btn btn-primary btn-block">تسجيل الدخول</button>
            </form>
        </div>
    </div>

    <div class="auth-identity">
        <img src="{{ asset('images/logo.svg') }}" alt="شعار ميقا الجديدة" width="84" height="84">
        <h2>ميقا الجديدة</h2>
        <div class="num" style="letter-spacing:2px">MEGA ALJADIDA</div>
        <p>منظومة إدارة موارد المؤسسة ERP — بوابة المبيعات، العهدات، والشكاوى.</p>
        <div class="auth-chips">
            <span class="auth-chip">الشبكات</span>
            <span class="auth-chip">آمنة ومتاحة</span>
            <span class="auth-chip">بوابة الموظفين والوكلاء</span>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.getElementById('password-toggle');
    const password = document.getElementById('password');
    if (! toggle || ! password) return;

    toggle.addEventListener('click', () => {
        const hidden = password.type === 'password';
        password.type = hidden ? 'text' : 'password';
        toggle.setAttribute('aria-label', hidden ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
    });
});
</script>
@endsection
