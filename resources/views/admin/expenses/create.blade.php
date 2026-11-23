@extends('layouts.admin')
@section('title', $expense->exists ? 'Expense ' . $expense->expense_number : 'Record expense')

@section('content')
@php
    $editing = $expense->exists;
    $locked = $editing && $expense->approval_status === 'approved' && !auth()->user()->isSuperAdmin();
@endphp

<div class="section_header">
    <div class="d-flex align-items-center mb-2 justify-content-between">
        <h4>{{ $editing ? 'Expense ' . $expense->expense_number : 'Record expense' }}</h4>
        @if($editing)
            <span class="os-pill is-{{ $expense->approval_status }}">{{ ucfirst($expense->approval_status) }}</span>
        @endif
    </div>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.expenses.index') }}">Expenses</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $editing ? $expense->expense_number : 'Record expense' }}</li>
        </ol>
    </nav>
</div>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
@if($errors->any() && !$errors->has('comment') && !$errors->has('approval'))
    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@if($editing)
    @include('partials.approval-box', [
        'approval' => $approval ?? null,
        'canDecide' => $canDecide ?? false,
        'submitRoute' => $expense->approval_status !== 'approved' && $expense->approval_status !== 'pending' ? route('admin.expenses.submit-approval', $expense) : null,
        'submitLabel' => 'Send for approval again',
    ])
@endif

<form method="POST" action="{{ $editing ? route('admin.expenses.update', $expense) : route('admin.expenses.store') }}">
    @csrf
    @if($editing) @method('PUT') @endif
    <fieldset @disabled($locked)>
    <div class="row">
        <div class="col-lg-8">
            <div class="postbox">
                <div class="postbox_header"><h3>Expense details</h3></div>
                <div class="postbox_body">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <div class="form_group">
                                <label for="expense_category_id">Category</label>
                                <select name="expense_category_id" id="expense_category_id" class="textbox w-100" required>
                                    <option value="">Select category</option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category->id }}" @selected(old('expense_category_id', $expense->expense_category_id) == $category->id)>{{ $category->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form_group">
                                <label for="expense_date">Date</label>
                                <input type="date" name="expense_date" id="expense_date" class="textbox w-100"
                                       value="{{ old('expense_date', $expense->expense_date ? \Carbon\Carbon::parse($expense->expense_date)->toDateString() : now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form_group">
                                <label for="amount">Amount (₹)</label>
                                <input type="number" step="0.01" min="0.01" name="amount" id="amount" class="textbox w-100" value="{{ old('amount', $expense->amount) }}" placeholder="0.00" inputmode="decimal" required>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form_group">
                                <label for="payment_method">Payment method</label>
                                <input type="text" name="payment_method" id="payment_method" class="textbox w-100" list="payment-methods" value="{{ old('payment_method', $expense->payment_method) }}" placeholder="Choose or type">
                                <datalist id="payment-methods">
                                    <option value="Bank Transfer"><option value="UPI"><option value="Cash"><option value="Cheque"><option value="Card">
                                </datalist>
                            </div>
                        </div>
                        <div class="col-12"><div class="os-form-divider"><span>Where it is booked</span></div></div>
                        @include('partials.costing-fields', ['projects' => $projects, 'costCodes' => $costCodes, 'wbsLines' => $wbsLines, 'model' => $expense, 'col' => 'col-md-4'])
                        <div class="col-12">
                            <div class="form_group">
                                <label for="note">Note</label>
                                <textarea name="note" id="note" class="textbox w-100" rows="3" placeholder="What was this for?">{{ old('note', $expense->note) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="postbox">
                <div class="postbox_header"><h3>Save</h3></div>
                <div class="postbox_body px-0 pb-0">
                    <p class="px-3 mb-0 text-muted" style="font-size:13px">
                        @if($locked)
                            This expense is approved and locked. Only a Super Admin can change it.
                        @else
                            Expenses of ₹10,000 or more go to Accounts for approval (₹50,000+ also to the Director).
                            Smaller ones are approved straight away. Changing the amount of a pending expense restarts its approval.
                        @endif
                    </p>
                    <div class="action_box">
                        <a href="{{ route('admin.expenses.index') }}" class="btn">{{ $locked ? 'Back' : 'Cancel' }}</a>
                        @unless($locked)
                            <button type="submit" class="btn btn-theme">{{ $editing ? 'Save changes' : 'Save expense' }}</button>
                        @endunless
                    </div>
                </div>
            </div>
        </div>
    </div>
    </fieldset>
</form>
@endsection
