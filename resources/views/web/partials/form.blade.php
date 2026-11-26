{{--
    Website enquiry form → creates a Lead in the portal.
    @include('web.partials.form', ['form' => 'contact', 'subject' => null, 'button' => 'Send', 'message' => true, 'city' => false, 'id' => 'x'])
--}}
@php
    $id = $id ?? $form;
    $sent = session('enquiry_sent') && session('enquiry_form') === $form;
    $mine = old('form') === $form;             // only show errors under the form that was sent
    $err = fn ($k) => $mine && $errors->has($k) ? $errors->first($k) : null;
@endphp
@if($sent)
    <div class="alert alert-ok" role="status"><i class="fa-solid fa-circle-check" style="margin-top:3px"></i> <span>{{ session('enquiry_sent') }}</span></div>
@else
<form class="form" method="POST" action="{{ route('web.enquiry') }}" novalidate>
    @csrf
    <input type="hidden" name="form" value="{{ $form }}">
    <input type="hidden" name="_t" value="">
    <input type="hidden" name="subject" value="{{ $mine ? old('subject') : ($subject ?? '') }}">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    @if($mine && $errors->any())<div class="alert alert-err" role="alert">Please check the highlighted fields.</div>@endif

    <div class="field {{ $err('name') ? 'has-err' : '' }}">
        <label for="{{ $id }}-name">Your name</label>
        <input id="{{ $id }}-name" name="name" required autocomplete="name" value="{{ $mine ? old('name') : '' }}">
        @if($e = $err('name'))<div class="err">{{ $e }}</div>@endif
    </div>
    <div class="row2">
        <div class="field {{ $err('phone') ? 'has-err' : '' }}">
            <label for="{{ $id }}-phone">Phone</label>
            <input id="{{ $id }}-phone" name="phone" type="tel" required autocomplete="tel" inputmode="tel" value="{{ $mine ? old('phone') : '' }}">
            @if($e = $err('phone'))<div class="err">{{ $e }}</div>@endif
        </div>
        <div class="field {{ $err('email') ? 'has-err' : '' }}">
            <label for="{{ $id }}-email">Email <span class="muted">(optional)</span></label>
            <input id="{{ $id }}-email" name="email" type="email" autocomplete="email" value="{{ $mine ? old('email') : '' }}">
            @if($e = $err('email'))<div class="err">{{ $e }}</div>@endif
        </div>
    </div>
    @if($city ?? true)
    <div class="row2">
        <div class="field"><label for="{{ $id }}-city">City</label><input id="{{ $id }}-city" name="city" autocomplete="address-level2" value="{{ $mine ? old('city') : '' }}"></div>
        <div class="field {{ $err('pincode') ? 'has-err' : '' }}"><label for="{{ $id }}-pin">Pincode</label><input id="{{ $id }}-pin" name="pincode" inputmode="numeric" maxlength="6" autocomplete="postal-code" value="{{ $mine ? old('pincode') : '' }}">
            @if($e = $err('pincode'))<div class="err">{{ $e }}</div>@endif</div>
    </div>
    @endif
    @if($message ?? false)
    <div class="field"><label for="{{ $id }}-msg">{{ $messageLabel ?? 'How can we help?' }}</label><textarea id="{{ $id }}-msg" name="message" maxlength="2000">{{ $mine ? old('message') : '' }}</textarea></div>
    @endif
    <button class="btn btn-gold btn-block" type="submit">{{ $button ?? 'Send' }} <i class="arr fa-solid fa-arrow-right"></i></button>
    <p class="form-note">By sending this you agree to be contacted about your enquiry. See our <a href="{{ route('web.privacy-policy') }}">privacy policy</a>.</p>
</form>
@endif
