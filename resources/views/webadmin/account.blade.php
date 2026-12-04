@extends('webadmin.layout')
@section('title', 'My account')
@section('sub', 'Your name and password for the website admin.')

@section('content')
<form method="POST" action="{{ route('webadmin.account.update') }}" class="card grid" style="max-width:560px">
    @csrf @method('PUT')
    <div class="f"><label for="n">Name</label><input type="text" id="n" name="name" required value="{{ old('name', $me->name) }}"></div>
    <div class="f"><label>Email</label><input type="email" value="{{ $me->email }}" disabled><small>Ask an administrator to change your email.</small></div>
    <h2 style="margin:10px 0 0">Change password</h2>
    <div class="f"><label for="cp">Current password</label><input type="password" id="cp" name="current_password" autocomplete="current-password"></div>
    <div class="f"><label for="np">New password</label><input type="password" id="np" name="password" autocomplete="new-password"><small>At least 10 characters with letters and numbers.</small></div>
    <div class="f"><label for="np2">Repeat new password</label><input type="password" id="np2" name="password_confirmation" autocomplete="new-password"></div>
    <button class="b gold" type="submit" style="justify-self:start"><i class="fa-solid fa-floppy-disk"></i> Save</button>
</form>
@endsection
