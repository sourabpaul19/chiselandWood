{{--
    Contacts & decision makers for a client or lead (blueprint §5).
    @include('partials.contacts-panel', ['owner' => $client|$lead, 'storeRoute' => …, 'canEdit' => bool, 'decisionMakerId' => ?int])
--}}
@php
    $contacts = $owner->contacts;
    $decisionMakerId ??= null;
    $modalId = 'contactModal' . $owner->getKey() . class_basename($owner);
    $roleTone = ['high' => 'is-neg', 'medium' => 'is-warn', 'low' => 'is-muted'];
@endphp
<x-ins.panel title="People & decision makers" :sub="$contacts->count() ? $contacts->where('is_decision_maker', true)->count() . ' of ' . $contacts->count() . ' decide' : 'Who influences and signs off this business'">
    @if($canEdit)
        <x-slot:head>
            <button type="button" class="ins-btn" data-bs-toggle="modal" data-bs-target="#{{ $modalId }}" data-mode="create"><i class="fa-solid fa-user-plus"></i> Add</button>
        </x-slot:head>
    @endif
    @forelse($contacts as $c)
        <div class="d-flex gap-2 align-items-start py-2" style="border-bottom:1px solid var(--ins-line)">
            <span class="os-avatar" style="width:34px;height:34px;font-size:12px;border-radius:50%">{{ $c->initials() }}</span>
            <div class="flex-grow-1" style="min-width:0">
                <div class="fw-semibold" style="font-size:13.5px">
                    {{ $c->name }}
                    @if($c->is_primary)<span class="os-pill is-info ms-1">Primary</span>@endif
                    @if($c->is_decision_maker)<span class="os-pill is-brand ms-1">Decides</span>@endif
                    @if($decisionMakerId === $c->id)<span class="os-pill is-pos ms-1">Key decision maker</span>@endif
                </div>
                <div class="os-muted">{{ collect([$c->designation, $c->decision_role])->filter()->unique()->implode(' · ') ?: '—' }}
                    @if($c->influence)<span class="os-pill {{ $roleTone[$c->influence] ?? '' }} ms-1" style="font-size:10.5px;padding:3px 7px">{{ ucfirst($c->influence) }} influence</span>@endif</div>
                <div style="font-size:12.5px">
                    @if($c->phone)<a href="tel:{{ $c->phone }}" class="me-2"><i class="fa-solid fa-phone" style="font-size:11px"></i> {{ $c->phone }}</a>@endif
                    @if($c->email)<a href="mailto:{{ $c->email }}"><i class="fa-regular fa-envelope" style="font-size:11px"></i> {{ $c->email }}</a>@endif
                </div>
                @if($c->notes)<div class="os-muted mt-1" style="font-style:italic">{{ $c->notes }}</div>@endif
            </div>
            @if($canEdit)
                <div class="text-nowrap">
                    <button type="button" class="os-icon-btn" title="Edit" data-bs-toggle="modal" data-bs-target="#{{ $modalId }}" data-mode="edit"
                            data-record="{{ json_encode($c->only(['id', 'name', 'designation', 'decision_role', 'phone', 'email', 'is_decision_maker', 'is_primary', 'influence', 'notes']) + ['key_dm' => $decisionMakerId === $c->id]) }}"><i class="fa-solid fa-pen"></i></button>
                    <form method="POST" action="{{ route('admin.contacts.destroy', $c) }}" class="d-inline" onsubmit="return confirm('Remove {{ $c->name }}?')">
                        @csrf @method('DELETE')<button class="os-icon-btn" title="Remove"><i class="fa-regular fa-trash-can"></i></button>
                    </form>
                </div>
            @endif
        </div>
    @empty
        <p class="os-muted mb-0">No people recorded yet. Add the owner, architect, purchase head - everyone who influences the decision.</p>
    @endforelse
</x-ins.panel>

@if($canEdit)
    @push('scripts')
    <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content" data-create="{{ $storeRoute }}" data-update="{{ route('admin.contacts.update', '__ID__') }}">
                @csrf <input type="hidden" name="_method" value="POST">
                <div class="modal-header"><h5 class="modal-title" data-title-create="Add person" data-title-edit="Edit person">Person</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label">Name *</label><input name="name" class="form-control" required maxlength="255"></div>
                        <div class="col-md-6"><label class="form-label">Designation</label><input name="designation" class="form-control" maxlength="100" placeholder="e.g. GM Projects"></div>
                        <div class="col-md-6"><label class="form-label">Role in the decision</label>
                            <select name="decision_role" class="form-select"><option value="">—</option>@foreach(\App\Models\Contact::DECISION_ROLES as $r)<option>{{ $r }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control" maxlength="20" inputmode="tel"></div>
                        <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Influence</label>
                            <select name="influence" class="form-select"><option value="">—</option><option value="high">High</option><option value="medium">Medium</option><option value="low">Low</option></select></div>
                        <div class="col-md-6 d-flex flex-column justify-content-end gap-1">
                            <label class="form-check mb-0"><input type="checkbox" name="is_decision_maker" value="1" class="form-check-input"> Takes part in the decision</label>
                            <label class="form-check mb-0"><input type="checkbox" name="is_primary" value="1" class="form-check-input"> Primary contact</label>
                            @if($owner instanceof \App\Models\Lead)
                                <label class="form-check mb-0"><input type="checkbox" name="key_dm" value="1" class="form-check-input"> Key decision maker for this lead</label>
                            @endif
                        </div>
                        <div class="col-12"><label class="form-label">Notes</label><input name="notes" class="form-control" maxlength="500" placeholder="e.g. Signs off budgets above ₹10 lakh; prefers WhatsApp"></div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="ins-btn" data-bs-dismiss="modal">Cancel</button><button class="ins-btn ins-btn-primary">Save</button></div>
            </form>
        </div>
    </div>
    <script>
    (function () {
        var modal = document.getElementById(@json($modalId));
        document.body.appendChild(modal); // keep the modal out of any transformed panel
        modal.addEventListener('show.bs.modal', function (ev) {
            var btn = ev.relatedTarget, form = modal.querySelector('form'), title = modal.querySelector('.modal-title');
            var edit = btn && btn.dataset.mode === 'edit', rec = edit ? JSON.parse(btn.dataset.record) : {};
            form.reset();
            form.action = edit ? form.dataset.update.replace('__ID__', rec.id) : form.dataset.create;
            form.querySelector('[name=_method]').value = edit ? 'PUT' : 'POST';
            title.textContent = edit ? title.dataset.titleEdit : title.dataset.titleCreate;
            Object.keys(rec).forEach(function (k) {
                var el = form.elements[k]; if (!el) return;
                if (el.type === 'checkbox') el.checked = !!rec[k]; else el.value = rec[k] === null ? '' : rec[k];
            });
        });
    })();
    </script>
    @endpush
@endif
