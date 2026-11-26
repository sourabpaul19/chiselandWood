{{-- Career application → HR → Careers in the portal. --}}
@if(session('applied'))
    <div class="alert alert-ok" role="status"><i class="fa-solid fa-circle-check"></i> <span>Thank you - we have your application. Our HR team will contact you if your profile matches.</span></div>
@else
<form class="form" method="POST" action="{{ route('web.apply') }}" enctype="multipart/form-data" novalidate>
    @csrf
    <input type="hidden" name="_t" value="">
    @if(isset($job))<input type="hidden" name="job_opening_id" value="{{ $job->id }}">@endif
    <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
    @if($errors->any())<div class="alert alert-err" role="alert">Please check the highlighted fields.</div>@endif
    <div class="field {{ $errors->has('name') ? 'has-err' : '' }}"><label for="a-name">Full name</label><input id="a-name" name="name" required value="{{ old('name') }}" autocomplete="name">@error('name')<div class="err">{{ $message }}</div>@enderror</div>
    <div class="row2">
        <div class="field {{ $errors->has('email') ? 'has-err' : '' }}"><label for="a-email">Email</label><input id="a-email" name="email" type="email" required value="{{ old('email') }}" autocomplete="email">@error('email')<div class="err">{{ $message }}</div>@enderror</div>
        <div class="field {{ $errors->has('phone') ? 'has-err' : '' }}"><label for="a-phone">Phone</label><input id="a-phone" name="phone" type="tel" required value="{{ old('phone') }}" autocomplete="tel">@error('phone')<div class="err">{{ $message }}</div>@enderror</div>
    </div>
    <div class="field {{ $errors->has('resume') ? 'has-err' : '' }}"><label for="a-cv">CV (PDF or Word, max 5 MB)</label><input id="a-cv" name="resume" type="file" required accept=".pdf,.doc,.docx">@error('resume')<div class="err">{{ $message }}</div>@enderror</div>
    <div class="field"><label for="a-msg">A few words about you (optional)</label><textarea id="a-msg" name="message" maxlength="2000">{{ old('message') }}</textarea></div>
    <button class="btn btn-gold btn-block" type="submit">Send application <i class="arr fa-solid fa-arrow-right"></i></button>
    <p class="form-note">We use your CV only to assess your application. See our <a href="{{ route('web.privacy-policy') }}">privacy policy</a>.</p>
</form>
@endif
