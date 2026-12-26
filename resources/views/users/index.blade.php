@extends('layouts.app')

@section('title', 'الموظفون والصلاحيات')

@section('content')
<h1 class="page-title">الموظفون والصلاحيات</h1>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">إضافة موظف جديد</h2>
    <form method="post" action="{{ route('users.store') }}">
        @csrf
        <div class="grid-2">
            <div class="field">
                <label for="name">الاسم الكامل</label>
                <input id="name" name="name" type="text" class="input" value="{{ old('name') }}" required>
            </div>
            <div class="field">
                <label for="username">اسم المستخدم</label>
                <input id="username" name="username" type="text" class="input" value="{{ old('username') }}" required>
            </div>
            <div class="field">
                <label for="job_title">المسمى الوظيفي (للعرض فقط)</label>
                <input id="job_title" name="job_title" type="text" class="input" value="{{ old('job_title') }}">
            </div>
            <div class="field">
                <label for="email">البريد الإلكتروني</label>
                <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required>
            </div>
            <div class="field">
                <label for="password">كلمة المرور</label>
                <input id="password" name="password" type="password" class="input" required>
            </div>
            <div class="field">
                <label for="password_confirmation">تأكيد كلمة المرور</label>
                <input id="password_confirmation" name="password_confirmation" type="password" class="input" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">حفظ الموظف</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0;font-size:18px">قائمة الموظفين</h2>
    @if($users->isEmpty())
        <p>لا يوجد موظفون مسجلون حالياً.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>الاسم</th>
                    <th>اسم المستخدم</th>
                    <th>المسمى</th>
                    <th>الحالة</th>
                    <th>الإجراءات</th>
                </tr>
            </thead>
            <tbody>
                @foreach($users as $user)
                    <tr>
                        <td>{{ $user->name }}</td>
                        <td><span class="num">{{ $user->username }}</span></td>
                        <td>{{ $user->job_title ?? '—' }}</td>
                        <td>
                            @if($user->is_active)
                                <span class="badge badge-success">نشط</span>
                            @else
                                <span class="badge badge-warning">موقوف</span>
                            @endif
                        </td>
                        <td style="display:flex;gap:8px;flex-wrap:wrap">
                            @can('managePermissions', \App\Models\User::class)
                                <a class="btn" href="{{ route('users.permissions.edit', $user) }}">الصلاحيات</a>
                            @endcan
                            @can('toggleActive', $user)
                                <form method="post" action="{{ route('users.toggle-active', $user) }}" onsubmit="return confirm('هل أنت متأكد من تغيير حالة هذا الحساب؟')">
                                    @csrf
                                    <button type="submit" class="btn">{{ $user->is_active ? 'إيقاف' : 'تفعيل' }}</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
