@extends('layouts.admin')
@section('title', 'Raise RA bill · ' . $wo->wo_no)

@section('content')
<x-ins.page :title="'Raise RA bill'" :eyebrow="$wo->wo_no . ' · ' . $wo->vendor?->displayName()" subtitle="Enter the quantity executed in this period (not the cumulative). The engineer can reduce it at certification.">
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('admin.ra-bills.store', $wo) }}">@csrf
        <x-ins.panel>
            <div class="row g-3 mb-3">
                <div class="col-md-3"><label class="form-label">Period from</label><input type="date" name="period_from" class="form-control" value="{{ old('period_from', $wo->raBills()->max('period_to') ? \Carbon\Carbon::parse($wo->raBills()->max('period_to'))->addDay()->toDateString() : $wo->start_date?->toDateString()) }}"></div>
                <div class="col-md-3"><label class="form-label">Period to *</label><input type="date" name="period_to" class="form-control" required max="{{ today()->toDateString() }}" value="{{ old('period_to', today()->toDateString()) }}"></div>
            </div>
            @include('admin.subcontract._qty-table', ['wo' => $wo, 'certified' => $certified])
        </x-ins.panel>
        <div class="d-flex gap-2 justify-content-end"><a href="{{ route('admin.work-orders.show', $wo) }}" class="ins-btn">Cancel</a><button class="ins-btn ins-btn-primary">Raise bill</button></div>
    </form>
</x-ins.page>
@endsection
