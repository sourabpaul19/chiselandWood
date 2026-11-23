@php
    $role = auth()->user()->role;
    // [route name, Font Awesome icon, label, badge count (optional)]
    $menus = [
        'client' => [
            ['client.dashboard', 'fa-house', 'Dashboard'],
            ['client.projects', 'fa-compass-drafting', 'My Projects'],
            ['client.tasks', 'fa-list-check', 'Tasks'],
            ['client.approvals', 'fa-swatchbook', 'Approvals & Drawings'],
            ['client.ra-bills', 'fa-file-invoice-dollar', 'Running Bills'],
            ['client.service', 'fa-screwdriver-wrench', 'Service & Warranty'],
            ['client.invoices', 'fa-file-invoice', 'Invoices & Payments'],
            ['client.documents.index', 'fa-file-signature', 'Documents'],
        ],
        'vendor' => [
            ['vendor.dashboard', 'fa-house', 'Dashboard'],
            ['vendor.projects', 'fa-helmet-safety', 'Assigned Projects'],
            ['vendor.work-orders', 'fa-file-contract', 'Work Orders & Bills'],
            ['vendor.tasks', 'fa-list-check', 'Tasks'],
            ['vendor.documents.index', 'fa-file-signature', 'Documents'],
        ],
        'staff' => [
            ['staff.dashboard', 'fa-house', 'Dashboard'],
            ['site.index', 'fa-helmet-safety', 'Site Diary'],
            ['tech.mine', 'fa-screwdriver-wrench', 'Service Visits'],
            ['me.index', 'fa-wallet', 'My Pay & Leave'],
            ['staff.tasks', 'fa-list-check', 'My Tasks'],
            ['staff.projects', 'fa-compass-drafting', 'My Projects'],
            ['staff.leads', 'fa-user-group', 'My Leads'],
        ],
        'dealer' => [
            ['partner.dashboard', 'fa-house', 'Dashboard'],
            ['partner.catalogue', 'fa-couch', 'Catalogue & prices'],
            ['partner.list', 'fa-cart-shopping', 'Cart'],
            ['partner.orders', 'fa-truck', 'Orders & dispatch'],
            ['partner.requests', 'fa-inbox', 'Requests'],
        ],
        'architect' => [
            ['partner.dashboard', 'fa-house', 'Dashboard'],
            ['partner.catalogue', 'fa-couch', 'Products & specs'],
            ['partner.list', 'fa-list-check', 'My BOQ'],
            ['partner.requests', 'fa-inbox', 'Requests & projects'],
            ['partner.orders', 'fa-file-invoice', 'Quotations & orders'],
        ],
    ][$role === 'contractor' ? 'architect' : $role] ?? [];

    // Items that need attention, shown as a small count next to the menu entry.
    $badges = [];
    $u = auth()->user();
    if ($role === 'client') {
        $badges['client.ra-bills'] = \App\Models\ClientRaBill::withoutGlobalScope('company')->whereIn('project_id', \App\Support\Portal::projectIds())->where('status', 'submitted')->count();
    }
    if ($role === 'client' || $role === 'vendor') {
        $badges[$role . '.documents.index'] = \App\Models\Document::where('user_id', $u->id)->where('is_signed', false)->count();
        // New task messages from the team since the person last opened each shared task
        $badges[$role . '.tasks'] = array_sum(\App\Support\TaskAccess::unreadCounts(
            $u, \App\Support\TaskAccess::visibleQuery($u)->pluck('t.id')->all()));
    }
    if (in_array($role, ['dealer', 'architect', 'contractor'], true)) {
        $badges['partner.list'] = \App\Models\CatalogueSave::where('user_id', $u->id)->count();
    }
    if ($role === 'staff') {
        $badges['staff.tasks'] = \App\Support\Portal::openTasksQuery($u->id)->count();
    }
@endphp
<aside class="">
    <div class="side_header">
        <img src="{{ asset('build/assets/images/favicon.png') }}" class="thumb" alt="{{ setting('company_name') }}">
        <a href="#" class="sidebar_toggle" aria-label="Close menu">
            <i class="fa-solid fa-angles-left" style="color:#6f665f"></i>
        </a>
    </div>

    <div class="side_content">
        <div class="menu_title">Menu</div>
        <ul class="side_menu">
            @foreach($menus as [$route, $icon, $label])
                @if(\Illuminate\Support\Facades\Route::has($route))
                    <li>
                        <a href="{{ route($route) }}" class="menu_toggle">
                            <figure style="width:20px;text-align:center"><i class="fa-solid {{ $icon }} side-ico" aria-hidden="true"></i></figure>
                            <span>{{ $label }}</span>
                            @if(!empty($badges[$route]))
                                <b class="portal-badge">{{ $badges[$route] }}</b>
                            @endif
                        </a>
                    </li>
                @endif
            @endforeach
        </ul>

        <div class="menu_title">Account</div>
        <ul class="side_menu">
            <li>
                <a href="{{ route('account.password') }}" class="menu_toggle">
                    <figure style="width:20px;text-align:center"><i class="fa-solid fa-key side-ico" aria-hidden="true"></i></figure>
                    <span>Change password</span>
                </a>
            </li>
        </ul>
    </div>

    <div class="side_footer">
        <div class="profile_btn" style="cursor:default">
            <figure>
                <span class="portal-avatar">{{ \Illuminate\Support\Str::of($u->name)->explode(' ')->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->join('') }}</span>
            </figure>
            <figcaption>
                <h5>{{ $u->name }}</h5>
                <h6>{{ $u->email }}</h6>
            </figcaption>
        </div>
    </div>
</aside>
