{{--
    Approval status + trail for a document, with the approve / reject form for whoever's turn it is.
    @include('partials.approval-box', ['approval' => $approval, 'canDecide' => $canDecide, 'submitRoute' => route(...)|null, 'submitLabel' => '…'])
--}}
@php
    $stateTone = ['pending' => 'warn', 'approved' => 'pos', 'rejected' => 'neg', 'cancelled' => 'muted'];
    $current = $approval?->status === 'pending' ? $approval->currentStep() : null;
@endphp
<div class="os-approval {{ $approval ? 'is-' . $approval->status : 'is-none' }}">
    <div class="os-approval-head">
        <div>
            <div class="os-approval-kicker"><i class="fa-solid fa-stamp"></i> Approval</div>
            @if(!$approval)
                <div class="os-approval-state">Not sent for approval yet</div>
            @elseif($approval->status === 'pending')
                <div class="os-approval-state">Waiting for <b>{{ $current['label'] ?? 'approver' }}</b>
                    <span class="os-muted">· step {{ $approval->current_step }} of {{ count($approval->steps) }}</span></div>
            @else
                <div class="os-approval-state">{{ ucfirst($approval->status) }}
                    @if($approval->decided_at)<span class="os-muted">· {{ $approval->decided_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>@endif
                </div>
            @endif
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            @if($approval)
                <a href="{{ route('admin.approvals.show', $approval) }}" class="ins-btn"><i class="fa-solid fa-timeline"></i> Full trail</a>
            @endif
            @if(!empty($submitRoute) && (!$approval || in_array($approval->status, ['rejected', 'cancelled'], true)))
                <form method="POST" action="{{ $submitRoute }}" class="m-0">@csrf
                    <button class="ins-btn ins-btn-primary"><i class="fa-solid fa-paper-plane"></i> {{ $submitLabel ?? 'Send for approval' }}</button>
                </form>
            @endif
        </div>
    </div>

    @if($approval)
        <ol class="os-steps">
            @foreach($approval->steps as $s)
                @php
                    $act = $approval->actions->where('step', $s['sequence'])->whereIn('action', ['approved', 'rejected'])->last();
                    $state = $act ? $act->action : ($approval->status === 'pending' && $s['sequence'] == $approval->current_step ? 'current' : 'waiting');
                @endphp
                <li class="is-{{ $state }}">
                    <span class="os-step-dot">
                        @if($state === 'approved')<i class="fa-solid fa-check"></i>@elseif($state === 'rejected')<i class="fa-solid fa-xmark"></i>@else{{ $s['sequence'] }}@endif
                    </span>
                    <div>
                        <div class="os-step-label">{{ $s['label'] }}</div>
                        @if($act)
                            <div class="os-muted">{{ $act->user?->name ?? 'Someone' }} · {{ $act->created_at->timezone('Asia/Kolkata')->format('d M, h:i A') }}
                                @if($act->is_override)<span class="os-tag">override</span>@endif</div>
                            @if($act->comment)<div class="os-step-comment">“{{ $act->comment }}”</div>@endif
                        @elseif($state === 'current')
                            <div class="os-muted">Waiting since {{ $approval->updated_at->diffForHumans() }}</div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>

        @if($approval->status === 'pending' && !empty($canDecide))
            <form method="POST" action="{{ route('admin.approvals.decide', $approval) }}" class="os-decide">
                @csrf
                <input type="hidden" name="back" value="document">
                <textarea name="comment" rows="2" class="form-control" placeholder="Comment (required when rejecting)" maxlength="1000">{{ old('comment') }}</textarea>
                @error('comment')<div class="text-danger small">{{ $message }}</div>@enderror
                @error('approval')<div class="text-danger small">{{ $message }}</div>@enderror
                <div class="d-flex gap-2 justify-content-end">
                    <button name="decision" value="rejected" class="ins-btn os-btn-danger"><i class="fa-solid fa-xmark"></i> Reject</button>
                    <button name="decision" value="approved" class="ins-btn ins-btn-primary"><i class="fa-solid fa-check"></i> Approve{{ auth()->user()->isSuperAdmin() && !app(\App\Services\ApprovalService::class)->canAct($approval, auth()->user()) ? ' (override)' : '' }}</button>
                </div>
            </form>
        @endif
    @endif
</div>
