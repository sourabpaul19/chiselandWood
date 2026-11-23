{{-- Site tabs for one project. $project, $active. Only shows the screens this user may open. --}}
@php
    $tabs = ['hub' => ['Overview', 'fa-helmet-safety', 'site.view'], 'dpr.index' => ['Daily reports', 'fa-clipboard-list', 'site.view'], 'schedule' => ['Schedule', 'fa-chart-gantt', 'site.view'],
        'attendance' => ['Attendance', 'fa-user-check', 'site.view'], 'snags' => ['Snags', 'fa-screwdriver-wrench', 'quality.view'], 'inspections' => ['QA/QC', 'fa-list-check', 'quality.view'], 'safety' => ['Safety', 'fa-hard-hat', 'quality.view']];
    $navUser = auth()->user();
@endphp
<nav class="os-tabs" style="margin-top:0">
    @foreach($tabs as $r => [$label, $icon, $perm])
        @if(\App\Support\SiteAccess::can($navUser, $project, $perm))
            <a href="{{ route('site.' . $r, $project) }}" class="{{ $active === $r ? 'is-on' : '' }}"><i class="fa-solid {{ $icon }}"></i> {{ $label }}</a>
        @endif
    @endforeach
</nav>
