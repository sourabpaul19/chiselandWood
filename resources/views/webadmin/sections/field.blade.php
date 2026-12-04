{{--
    One section field, drawn from its schema definition.
    $f     the definition: [type, label, extras]      $name   input name, e.g. f[home.about.title] or f[slides][0][title]
    $file  file input name, e.g. files[slides][0][image]   $rm  name of the "remove image" checkbox   $value  current value
--}}
@php
    $type = $f[0]; $label = $f[1]; $id = 'fld' . substr(md5($name), 0, 10);
    $img = fn ($p) => $p ? \App\Support\Website::img($p) : null;
@endphp
<div class="f {{ in_array($type, ['textarea', 'html', 'images', 'lines', 'list'], true) ? 'wide' : '' }}">
    @if($type !== 'bool')<label for="{{ $id }}">{{ $label }}</label>@endif

    @switch($type)
        @case('text')
            <input type="text" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" maxlength="300">
            @break
        @case('number')
            <input type="number" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" min="0" step="1">
            @break
        @case('bool')
            <input type="hidden" name="{{ $name }}" value="0">
            <label class="check" style="margin-top:22px"><input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($value)> {{ $label }}</label>
            @break
        @case('textarea')
        @case('html')
            <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $type === 'html' ? 6 : 3 }}">{{ $value }}</textarea>
            @if($type === 'html')<small>Simple formatting (&lt;b&gt;, lists, links, paragraphs) is kept; anything else is removed.</small>@endif
            @break
        @case('lines')
            <textarea id="{{ $id }}" name="{{ $name }}" rows="5">{{ implode("\n", (array) $value) }}</textarea>
            @break
        @case('image')
            <div class="img-field">
                <div class="prev" style="{{ $value ? 'background-image:url(' . $img($value) . ')' : '' }}" data-preview></div>
                <div class="grid" style="gap:6px">
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    <input type="file" id="{{ $id }}" name="{{ $file }}" accept="image/jpeg,image/png,image/webp,image/gif" data-preview-input>
                    @if($value)<label class="check small"><input type="checkbox" name="{{ $rm }}" value="1"> Remove this image</label>@endif
                </div>
            </div>
            @break
        @case('images')
            <div class="imgs" data-imgs>
                @foreach((array) $value as $p)
                    <div class="it {{ str_contains($p, 'icon') || str_contains($p, 'partner') ? 'contain' : '' }}"><img src="{{ $img($p) }}" alt="" loading="lazy"><input type="hidden" name="{{ $name }}[]" value="{{ $p }}"><button type="button" data-img-remove title="Remove">✕</button></div>
                @endforeach
            </div>
            <input type="file" id="{{ $id }}" name="{{ $file }}[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
            <small>Add photos with the button; ✕ removes one (it stays in the files, just not shown).</small>
            @break
        @case('list')
            <div class="rows" data-rows>
                @foreach((array) $value as $i => $row)
                    @include('webadmin.sections.row', ['f' => $f, 'name' => $name, 'file' => $file, 'key' => $i, 'row' => (array) $row, 'n' => $loop->iteration])
                @endforeach
            </div>
            <template data-row-template>@include('webadmin.sections.row', ['f' => $f, 'name' => $name, 'file' => $file, 'key' => '__KEY__', 'row' => [], 'n' => ''])</template>
            <div><button type="button" class="b sm" data-row-add><i class="fa-solid fa-plus"></i> Add {{ \Illuminate\Support\Str::singular(strtolower($label)) }}</button></div>
            @break
    @endswitch

    @if(! empty($f['help']))<small>{{ $f['help'] }}</small>@endif
</div>
