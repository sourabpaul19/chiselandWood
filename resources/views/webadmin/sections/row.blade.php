{{-- One row of a list field. $key is the row index, or __KEY__ in the "add row" template. --}}
@php $first = collect($f['item'])->keys()->first(); @endphp
<div class="row-card" data-row>
    <div class="row-head">
        <span class="num" data-row-num>{{ $n }}</span>
        <b data-row-title>{{ is_string($row[$first] ?? null) ? $row[$first] : 'New item' }}</b>
        <button type="button" class="b sm" data-row-up title="Move up" aria-label="Move up"><i class="fa-solid fa-arrow-up"></i></button>
        <button type="button" class="b sm" data-row-down title="Move down" aria-label="Move down"><i class="fa-solid fa-arrow-down"></i></button>
        <button type="button" class="b sm" data-row-toggle title="Show / hide" aria-label="Show or hide"><i class="fa-solid fa-chevron-down"></i></button>
        <button type="button" class="b sm danger" data-row-del title="Delete" aria-label="Delete"><i class="fa-regular fa-trash-can"></i></button>
    </div>
    <div class="row-body">
        @foreach($f['item'] as $k => $sub)
            @include('webadmin.sections.field', [
                'f' => $sub, 'value' => $row[$k] ?? ($sub[0] === 'images' || $sub[0] === 'lines' ? [] : null),
                'name' => $name . '[' . $key . '][' . $k . ']', 'file' => $file . '[' . $key . '][' . $k . ']', 'rm' => $name . '[' . $key . '][_remove_' . $k . ']',
            ])
        @endforeach
    </div>
</div>
