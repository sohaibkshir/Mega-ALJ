@extends('layouts.app')

@section('title', 'تسجيل مصروف')

@section('content')
<h1 class="page-title">تسجيل مصروف</h1>

<div class="card">
    <form method="post" action="{{ route('expenses.store') }}">
        @csrf
        <div class="field">
            <label for="amount">المبلغ بالدينار</label>
            <input id="amount" name="amount" type="number" class="input" min="0.001" step="0.001" value="{{ old('amount') }}" required>
        </div>
        <div class="field">
            <label for="reason">سبب المصروف</label>
            <input id="reason" name="reason" type="text" class="input" maxlength="255" value="{{ old('reason') }}" required>
        </div>
        <div class="field">
            <label for="expense_date">التاريخ</label>
            <input id="expense_date" name="expense_date" type="date" class="input" value="{{ old('expense_date', today()->toDateString()) }}" required>
        </div>
        <button type="submit" class="btn btn-primary">تسجيل المصروف النقدي</button>
        <a class="btn" href="{{ route('expenses.index') }}">رجوع</a>
    </form>
</div>
@endsection
