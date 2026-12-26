@extends('layouts.app')

@section('title', "صلاحيات: {$user->name}")

@section('content')
<h1 class="page-title">صلاحيات الموظف: {{ $user->name }}</h1>

<div class="card">
    <form method="post" action="{{ route('users.permissions.update', $user) }}">
        @csrf
        <div class="field">
            <label for="reason">سبب التعديل (اختياري، يُحفظ في سجل العمليات)</label>
            <input id="reason" name="reason" type="text" class="input" value="{{ old('reason') }}">
        </div>

        @foreach($permissions as $group => $items)
            <div style="margin-bottom:18px">
                <h2 style="font-size:17px;margin-bottom:8px">{{ $group }}</h2>
                <table>
                    <thead>
                        <tr>
                            <th>منح</th>
                            <th>الصلاحية</th>
                            <th>المفتاح</th>
                            <th>صلاحية مؤقتة تنتهي في (اختياري)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $permission)
                            @php
                                $pivot = $assigned->get($permission->id)?->pivot;
                                $isChecked = (bool) $pivot;
                                $expiresValue = $pivot?->expires_at
                                    ? \Illuminate\Support\Carbon::parse($pivot->expires_at)->format('Y-m-d\TH:i')
                                    : '';
                            @endphp
                            <tr>
                                <td>
                                    <input
                                        type="checkbox"
                                        id="perm_{{ $permission->id }}"
                                        name="permissions[{{ $permission->id }}][enabled]"
                                        value="1"
                                        {{ $isChecked ? 'checked' : '' }}
                                    >
                                </td>
                                <td>
                                    <label for="perm_{{ $permission->id }}">{{ $permission->label }}</label>
                                </td>
                                <td><span class="num">{{ $permission->key }}</span></td>
                                <td>
                                    <input
                                        type="datetime-local"
                                        class="input"
                                        name="permissions[{{ $permission->id }}][expires_at]"
                                        value="{{ $expiresValue }}"
                                    >
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach

        <div style="display:flex;gap:10px">
            <button type="submit" class="btn btn-primary">حفظ الصلاحيات</button>
            <a class="btn" href="{{ route('users.index') }}">رجوع</a>
        </div>
    </form>
</div>
@endsection
