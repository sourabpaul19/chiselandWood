@extends('webadmin.layout')
@php use App\Models\WebAdmin; @endphp
@section('title', 'Admin users')
@section('sub', 'People who can sign in to the website admin. These accounts are separate from the ERP portal. Editors manage everything except this page.')

@section('content')
<div class="main-side">
    <div class="grid">
        @foreach($users as $u)
            <form method="POST" action="{{ route('webadmin.users.update', $u) }}" class="card">
                @csrf @method('PUT')
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px">
                    <div><b style="color:var(--ink);font-weight:500">{{ $u->name }}</b> @if($u->is($me))<span class="pill gold">You</span>@endif @if(! $u->is_active)<span class="pill">Switched off</span>@endif
                        <div class="muted small">Last sign-in: {{ $u->last_login_at?->diffForHumans() ?? 'never' }}</div></div>
                    <button class="b sm gold" type="submit">Save</button>
                </div>
                <div class="grid g2">
                    <div class="f"><label>Name</label><input type="text" name="name" value="{{ $u->name }}" required></div>
                    <div class="f"><label>Email</label><input type="email" name="email" value="{{ $u->email }}" required></div>
                    <div class="f"><label>Role</label><select name="role">@foreach(WebAdmin::ROLES as $k => $l)<option value="{{ $k }}" @selected($u->role === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="f"><label>New password <span class="muted">(leave blank to keep)</span></label><input type="password" name="password" autocomplete="new-password"></div>
                </div>
                <label class="check" style="margin-top:12px"><input type="checkbox" name="is_active" value="1" @checked($u->is_active)> Can sign in</label>
            </form>
        @endforeach
    </div>
    <form method="POST" action="{{ route('webadmin.users.store') }}" class="card grid">
        @csrf
        <h2 style="margin:0">Add a user</h2>
        <div class="f"><label for="an">Name</label><input type="text" id="an" name="name" required value="{{ old('name') }}"></div>
        <div class="f"><label for="ae">Email</label><input type="email" id="ae" name="email" required value="{{ old('email') }}"></div>
        <div class="f"><label for="ar">Role</label><select id="ar" name="role">@foreach(WebAdmin::ROLES as $k => $l)<option value="{{ $k }}" @selected(old('role', 'editor') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="f"><label for="ap">Password</label><input type="password" id="ap" name="password" required autocomplete="new-password"><small>At least 10 characters with letters and numbers. Share it with them privately.</small></div>
        <div class="f"><label for="ap2">Repeat password</label><input type="password" id="ap2" name="password_confirmation" required autocomplete="new-password"></div>
        <button class="b gold" type="submit"><i class="fa-solid fa-user-plus"></i> Add user</button>
    </form>
</div>
@endsection
