@extends($user->role === 'admin' ? 'layouts.admin' : 'layouts.portal')
@section('title', 'Change password')

@section('content')
<x-ins.page title="Change password" eyebrow="My account" :printable="false"
            subtitle="Signed in as {{ $user->email }}. Use at least 8 characters with letters and numbers.">

    @if($user->must_change_password)
        <div class="ins-note is-warn"><i class="fa-solid fa-key"></i>
            <div><strong>Please choose your own password to continue.</strong>
                Your account was created with a starting password from the office. For your security, set a private password now; you'll use it from your next sign-in.</div>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="ins-grid ins-g-main">
        <x-ins.panel title="New password">
            <form method="POST" action="{{ route('account.password.update') }}" id="pw-form" novalidate>
                @csrf
                @method('PUT')

                <div class="form_group mb-3">
                    <label for="current_password">{{ $user->must_change_password ? 'Starting password (from the office)' : 'Current password' }}</label>
                    <div class="pw-field">
                        <input type="password" id="current_password" name="current_password" class="textbox w-100 @error('current_password') is-invalid @enderror"
                               autocomplete="current-password" required>
                        <button type="button" class="pw-eye" aria-label="Show password" data-toggle="current_password"><i class="fa-regular fa-eye"></i></button>
                    </div>
                </div>

                <div class="form_group mb-2">
                    <label for="password">New password</label>
                    <div class="pw-field">
                        <input type="password" id="password" name="password" class="textbox w-100 @error('password') is-invalid @enderror"
                               autocomplete="new-password" minlength="8" required aria-describedby="pw-rules">
                        <button type="button" class="pw-eye" aria-label="Show password" data-toggle="password"><i class="fa-regular fa-eye"></i></button>
                    </div>
                    <div class="pw-meter" aria-hidden="true"><span id="pw-meter-bar"></span></div>
                </div>

                <ul class="pw-rules" id="pw-rules">
                    <li data-rule="len">At least 8 characters</li>
                    <li data-rule="letter">Contains a letter</li>
                    <li data-rule="number">Contains a number</li>
                    <li data-rule="diff">Different from your current password</li>
                </ul>

                <div class="form_group mb-3">
                    <label for="password_confirmation">Confirm new password</label>
                    <div class="pw-field">
                        <input type="password" id="password_confirmation" name="password_confirmation" class="textbox w-100" autocomplete="new-password" required>
                        <button type="button" class="pw-eye" aria-label="Show password" data-toggle="password_confirmation"><i class="fa-regular fa-eye"></i></button>
                    </div>
                    <small id="pw-match" class="d-block mt-1" aria-live="polite"></small>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-theme"><i class="fa-solid fa-key" style="font-size:11px"></i> Save new password</button>
                    @unless($user->must_change_password)
                        <a href="{{ route('dashboard') }}" class="btn">Cancel</a>
                    @endunless
                </div>
            </form>
        </x-ins.panel>

        <div style="display:grid;gap:16px;align-content:start;min-width:0">
            <x-ins.panel title="Your account">
                <dl class="mb-0" style="font-size:13px">
                    <dt>Name</dt><dd>{{ $user->name }}</dd>
                    <dt>Email (sign-in)</dt><dd>{{ $user->email }}</dd>
                    <dt>Account type</dt><dd>{{ ucfirst($user->role) }}</dd>
                    <dt>Password last changed</dt><dd>{{ $user->password_changed_at ? $user->password_changed_at->format('d M Y, h:i A') : 'Never - still the starting password' }}</dd>
                </dl>
            </x-ins.panel>
            <x-ins.panel title="Tips">
                <ul class="mb-0 ps-3" style="font-size:13px;color:var(--cw-ink-2);line-height:1.7">
                    <li>Use a phrase only you know, e.g. three unrelated words plus a number.</li>
                    <li>Don't reuse a password from email or banking.</li>
                    <li>Changing your password signs you out on other devices.</li>
                </ul>
            </x-ins.panel>
        </div>
    </div>
</x-ins.page>
@endsection

@push('scripts')
<script>
(function () {
    var pw = document.getElementById('password'), cur = document.getElementById('current_password'),
        conf = document.getElementById('password_confirmation'), bar = document.getElementById('pw-meter-bar'),
        match = document.getElementById('pw-match');

    document.querySelectorAll('.pw-eye').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = document.getElementById(b.dataset.toggle), show = f.type === 'password';
            f.type = show ? 'text' : 'password';
            b.innerHTML = '<i class="fa-regular ' + (show ? 'fa-eye-slash' : 'fa-eye') + '"></i>';
            b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });

    function check() {
        var v = pw.value, rules = {
            len: v.length >= 8, letter: /[A-Za-z]/.test(v), number: /\d/.test(v), diff: v.length > 0 && v !== cur.value
        };
        var ok = 0;
        Object.keys(rules).forEach(function (k) {
            var li = document.querySelector('[data-rule="' + k + '"]');
            li.classList.toggle('is-ok', rules[k]);
            if (rules[k]) ok++;
        });
        var bonus = (v.length >= 12 ? 1 : 0) + (/[^A-Za-z0-9]/.test(v) ? 1 : 0);
        var score = v ? Math.min(100, (ok / 4) * 70 + bonus * 15) : 0;
        bar.style.width = score + '%';
        bar.style.background = score < 50 ? 'var(--cw-neg)' : score < 85 ? 'var(--cw-warn)' : 'var(--cw-pos)';

        if (!conf.value) { match.textContent = ''; }
        else if (conf.value === v) { match.textContent = '✓ Passwords match'; match.style.color = 'var(--cw-pos)'; }
        else { match.textContent = 'Passwords do not match yet'; match.style.color = 'var(--cw-neg)'; }
    }
    [pw, cur, conf].forEach(function (el) { el.addEventListener('input', check); });
})();
</script>
@endpush
