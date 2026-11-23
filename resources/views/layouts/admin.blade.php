@extends('layouts.app')

@section('body')

    @include('partials.sidebar-admin')

    <content>
        <header>
            <a href="#" class="sidebar_toggle"><i class="fa fa-bars"></i></a>
            <div class="header_content">
                <h6>Welcome Back</h6>
                <h4>{{ auth()->user()->name }}</h4>
            </div>
            @isset($hdrCompanies)
                @if($hdrCompanies->count() > 1 || $hdrCompanyFilter)
                    <form method="POST" action="{{ route('admin.company.switch') }}" class="hdr-company m-0" title="Company you are working in">
                        @csrf
                        <i class="fa-solid fa-building"></i>
                        <select name="company" onchange="this.form.submit()" aria-label="Company">
                            <option value="all" @selected(!$hdrCompanyFilter)>All companies</option>
                            @foreach($hdrCompanies as $co)
                                <option value="{{ $co->id }}" @selected($hdrCompanyFilter == $co->id)>{{ $co->code }} · {{ $co->displayName() }}</option>
                            @endforeach
                        </select>
                    </form>
                @else
                    <span class="hdr-company d-none d-md-inline-flex align-items-center gap-2 os-muted" title="{{ $hdrCompanies->first()?->legal_name }}">
                        <i class="fa-solid fa-building" style="position:static;transform:none"></i> {{ $hdrCompanies->first()?->code }}
                    </span>
                @endif

                <a href="{{ route('admin.approvals.index') }}" class="hdr-icon" title="Approvals waiting for you" aria-label="Approvals">
                    <i class="fa-solid fa-stamp"></i>
                    @if($hdrApprovals)<span class="hdr-badge is-warn">{{ $hdrApprovals > 99 ? '99+' : $hdrApprovals }}</span>@endif
                </a>

                <div class="dropdown">
                    <button type="button" class="hdr-icon" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications" title="Notifications">
                        <i class="fa-regular fa-bell"></i>
                        @if($hdrUnread)<span class="hdr-badge">{{ $hdrUnread > 99 ? '99+' : $hdrUnread }}</span>@endif
                    </button>
                    <div class="dropdown-menu dropdown-menu-end hdr-menu">
                        <div class="hdr-menu-head">
                            <span>Notifications</span>
                            @if($hdrUnread)
                                <form method="POST" action="{{ route('admin.notifications.read-all') }}" class="m-0">@csrf<button>Mark all read</button></form>
                            @endif
                        </div>
                        @forelse($hdrNotifications as $n)
                            <a href="{{ route('admin.notifications.open', $n->id) }}" class="hdr-note {{ $n->read_at ? '' : 'is-unread' }}">
                                <span class="hdr-note-icon"><i class="{{ $n->data['icon'] ?? 'fa-solid fa-bell' }}"></i></span>
                                <span>
                                    <span class="hdr-note-title d-block">{{ $n->data['title'] ?? 'Notification' }}</span>
                                    @if(!empty($n->data['body']))<span class="hdr-note-body d-block">{{ \Illuminate\Support\Str::limit($n->data['body'], 110) }}</span>@endif
                                    <span class="hdr-note-time d-block">{{ $n->created_at->diffForHumans() }}</span>
                                </span>
                            </a>
                        @empty
                            <div class="hdr-empty"><i class="fa-regular fa-bell-slash d-block mb-2" style="font-size:20px"></i>You're all caught up.</div>
                        @endforelse
                        <a href="{{ route('admin.notifications.index') }}" class="hdr-menu-foot">See all notifications</a>
                    </div>
                </div>
            @endisset
            <a href="{{ route('account.password') }}" class="header_btn" title="Change password" aria-label="Change password"><i class="fa-solid fa-key" style="color:#4a423c;font-size:15px"></i></a>
            <a href="{{ route('admin.logout') }}" class="header_btn"
                onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                    <img src="{{ asset('build/assets/images/exit.svg') }}">
                </a>

                <form id="logout-form" action="{{ route('admin.logout') }}" method="POST" style="display:none;">
                    @csrf
                </form>
        </header>

        <div class="content_area">
            @if(session('account_status'))<div class="alert alert-success">{{ session('account_status') }}</div>@endif
            @if(session('error') && request()->routeIs('admin.dashboard'))<div class="alert alert-warning">{{ session('error') }}</div>@endif
            @yield('content')
        </div>

        <footer>
            <p class="copyright">© {{ now()->year }} {{ setting('company_name') }}. All rights reserved.</p>
            <ul>
                <li><a href="#">Privacy Policy</a></li>
                <li>|</li>
                <li><a href="#">Terms & Conditions</a></li>
            </ul>
        </footer>
    </content>
    

@endsection
