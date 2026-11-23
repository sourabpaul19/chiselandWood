{{-- Shared layout for the client, contractor and staff portals. The menu comes from partials.sidebar-portal. --}}
@extends('layouts.app')

@section('body')
    @php
        $roleLabel = ['client' => 'Client portal', 'vendor' => 'Contractor portal', 'staff' => 'Staff portal', 'dealer' => 'Dealer portal', 'architect' => 'Architect portal', 'contractor' => 'Contractor portal'][auth()->user()->role] ?? 'Portal';
    @endphp

    @include('partials.sidebar-portal')

    <content>
        <header>
            <a href="#" class="sidebar_toggle" aria-label="Open menu"><i class="fa fa-bars"></i></a>
            <div class="header_content">
                <h6>{{ $roleLabel }}</h6>
                <h4>{{ auth()->user()->name }}</h4>
            </div>
            <span class="d-none d-md-inline" style="font-size:12.5px;color:var(--cw-muted);margin-right:6px">{{ now()->format('l, d M Y') }}</span>
            <a href="{{ route('admin.logout') }}" class="header_btn" title="Sign out" aria-label="Sign out"
               onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                <img src="{{ asset('build/assets/images/exit.svg') }}" alt="">
            </a>
            <form id="logout-form" action="{{ route('admin.logout') }}" method="POST" style="display:none;">@csrf</form>
        </header>

        <div class="content_area">
            @if(session('account_status'))<div class="alert alert-success">{{ session('account_status') }}</div>@endif
            @yield('content')
        </div>

        <footer>
            <p class="copyright">&copy; {{ now()->year }} {{ setting('company_name') }}. All rights reserved.</p>
            <ul>
                @if(setting('admin_email'))
                    <li><a href="mailto:{{ setting('admin_email') }}">Need help? {{ setting('admin_email') }}</a></li>
                @endif
            </ul>
        </footer>
    </content>
@endsection
