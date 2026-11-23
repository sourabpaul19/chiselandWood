@extends('layouts.admin')
@section('title', 'Notifications')

@section('content')
<x-ins.page title="Notifications" eyebrow="Inbox" :printable="false" subtitle="Approval requests, decisions on your documents and other updates meant for you.">
    <x-slot:actions>
        <form method="POST" action="{{ route('admin.notifications.read-all') }}" class="m-0">@csrf
            <button class="ins-btn"><i class="fa-solid fa-check-double"></i> Mark all read</button>
        </form>
    </x-slot:actions>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

    <x-ins.panel :flush="true">
        @forelse($items as $n)
            <a href="{{ route('admin.notifications.open', $n->id) }}" class="hdr-note {{ $n->read_at ? '' : 'is-unread' }}">
                <span class="hdr-note-icon"><i class="{{ $n->data['icon'] ?? 'fa-solid fa-bell' }}"></i></span>
                <span>
                    <span class="hdr-note-title d-block">{{ $n->data['title'] ?? 'Notification' }}</span>
                    @if(!empty($n->data['body']))<span class="hdr-note-body d-block">{{ $n->data['body'] }}</span>@endif
                    <span class="hdr-note-time d-block">{{ $n->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} · {{ $n->created_at->diffForHumans() }}</span>
                </span>
            </a>
        @empty
            <div class="hdr-empty"><i class="fa-regular fa-bell-slash d-block mb-2" style="font-size:22px"></i>No notifications yet.</div>
        @endforelse
    </x-ins.panel>
    <div class="mt-3">{{ $items->links() }}</div>
</x-ins.page>
@endsection
