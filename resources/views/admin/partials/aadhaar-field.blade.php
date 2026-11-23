{{--
    Aadhaar input for client / vendor forms.
    Pass $model (Client or Vendor) on edit forms; omit it on create forms.
    The full number is never echoed back into the page - edit forms only show the masked value.
--}}
@php $onFile = isset($model) && $model?->has_aadhaar; @endphp

<div class="col-sm-6">
    <div class="form_group">
        <label>Aadhaar Number</label>
        <input type="text" name="aadhaar" class="textbox w-100 js-aadhaar"
               inputmode="numeric" autocomplete="off" maxlength="14"
               placeholder="{{ $onFile ? 'On file: ' . $model->masked_aadhaar . ' - leave blank to keep' : 'XXXX XXXX XXXX' }}"
               value="{{ old('aadhaar') }}">
        @error('aadhaar')
            <small class="text-danger d-block">{{ $message }}</small>
        @enderror
        @if($onFile)
            <label class="d-flex align-items-center gap-2 mt-2 mb-0" style="font-weight:normal;cursor:pointer">
                <input type="checkbox" name="remove_aadhaar" value="1" {{ old('remove_aadhaar') ? 'checked' : '' }}>
                <small>Remove Aadhaar number on file</small>
            </label>
        @else
            <small class="text-muted d-block">Optional. Stored encrypted and shown masked.</small>
        @endif
    </div>
</div>

@once
    @push('scripts')
    <script>
        // Group digits as "1234 5678 9012" while typing.
        document.querySelectorAll('.js-aadhaar').forEach(function (el) {
            el.addEventListener('input', function () {
                const digits = el.value.replace(/\D/g, '').slice(0, 12);
                el.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
            });
        });
    </script>
    @endpush
@endonce
