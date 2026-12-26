<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        $credentials = $request->validated();
        $login = $credentials['login'];

        $user = User::query()
            ->where('username', $login)
            ->orWhere('email', $login)
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $auditLogger->log(
                action: 'auth.login_failed',
                newValues: ['login' => $login],
            );

            return back()
                ->withErrors(['login' => 'بيانات الدخول غير صحيحة. تأكد من اسم المستخدم وكلمة المرور وحاول مجدداً.'])
                ->onlyInput('login');
        }

        if (! $user->is_active) {
            $auditLogger->log(
                action: 'auth.login_blocked',
                auditable: $user,
                userId: $user->id,
            );

            return back()
                ->withErrors(['login' => 'هذا الحساب موقوف حالياً. راجع المدير العام لتفعيله.'])
                ->onlyInput('login');
        }

        Auth::login($user, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate();

        $auditLogger->log('auth.login', auditable: $user, userId: $user->id);

        return redirect()->intended('/');
    }

    public function logout(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $auditLogger->log('auth.logout', auditable: $user, userId: $user->id);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'تم تسجيل الخروج بنجاح.');
    }
}
