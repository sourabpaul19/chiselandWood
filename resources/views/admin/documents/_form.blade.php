{{--
    Shared upload / edit form.
    Expects: $document, $role, $roles, $projects, $recipients, $action, $submitLabel
--}}
@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form action="{{ $action }}" method="POST" enctype="multipart/form-data">
    @csrf
    <div class="row">
        <div class="col-sm-8">
            <div class="postbox">
                <div class="postbox_header">
                    <h3>Document Information</h3>
                    <a href="javascript:void(0)" class="postbox_toggle">
                        <img src="{{ asset('build/assets/images/chevron-down.svg') }}">
                    </a>
                </div>
                <div class="postbox_body">
                    <div class="row g-3">

                        <div class="col-sm-12">
                            <div class="form_group">
                                <label>Document For</label>
                                <div class="d-flex gap-4 pt-1">
                                    @foreach($roles as $key => $label)
                                        <label class="d-flex align-items-center gap-2 mb-0" style="cursor:pointer">
                                            <input type="radio" name="role" value="{{ $key }}"
                                                   {{ old('role', $role) === $key ? 'checked' : '' }}
                                                   {{ $document->exists ? 'disabled' : '' }}>
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                                @if($document->exists)
                                    {{-- The recipient type is fixed once a document is created. --}}
                                    <input type="hidden" name="role" value="{{ $role }}">
                                @endif
                            </div>
                        </div>

                        <div class="col-sm-12">
                            <div class="form_group">
                                <label>Title</label>
                                <input type="text" name="title" class="textbox w-100" placeholder="e.g. Work Order - Wardrobe Carpentry"
                                       value="{{ old('title', $document->title) }}" required>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="form_group">
                                <label>Project</label>
                                <select name="project_id" id="doc_project" class="textbox w-100" required>
                                    <option value="">Select Project</option>
                                    @foreach($projects as $project)
                                        <option value="{{ $project->id }}"
                                            {{ (string) old('project_id', $document->project_id) === (string) $project->id ? 'selected' : '' }}>
                                            {{ $project->project_id }} - {{ $project->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="form_group">
                                <label id="doc_user_label">{{ $roles[old('role', $role)] }}</label>
                                <select name="user_id" id="doc_user" class="textbox w-100" required
                                        data-selected="{{ old('user_id', $document->user_id) }}">
                                </select>
                                <small class="text-muted" id="doc_user_hint"></small>
                            </div>
                        </div>

                        <div class="col-sm-12">
                            <div class="form_group">
                                <label>{{ $document->exists ? 'Replace File (optional)' : 'Document File' }}</label>
                                <input type="file" name="file" class="textbox w-100" accept="application/pdf" {{ $document->exists ? '' : 'required' }}>
                                <small class="text-muted">PDF only, up to 10 MB. The recipient signs it in their portal.</small>
                                @if($document->exists && $document->file_path)
                                    <div class="mt-2">
                                        Current file:
                                        <a href="{{ secure_file_url($document->file_path) }}" target="_blank">{{ basename($document->file_path) }}</a>
                                    </div>
                                @endif
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-4">
            <div class="postbox">
                <div class="postbox_header">
                    <h3>Publish</h3>
                    <a href="javascript:void(0)" class="postbox_toggle">
                        <img src="{{ asset('build/assets/images/chevron-down.svg') }}">
                    </a>
                </div>
                <div class="postbox_body px-0 pb-0">
                    <div class="action_box">
                        <a href="{{ route('admin.documents.index', ['role' => $role]) }}" class="btn">Cancel</a>
                        <input type="submit" class="btn btn-theme" value="{{ $submitLabel }}">
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

@push('scripts')
<script>
(function () {
    const recipients = @json($recipients);
    const labels     = @json($roles);
    const project    = document.getElementById('doc_project');
    const user       = document.getElementById('doc_user');
    const label      = document.getElementById('doc_user_label');
    const hint       = document.getElementById('doc_user_hint');
    const radios     = document.querySelectorAll('input[name="role"][type="radio"]');
    let selected     = user.dataset.selected;

    function currentRole() {
        const checked = document.querySelector('input[name="role"]:checked') || document.querySelector('input[name="role"][type="hidden"]');
        return checked ? checked.value : 'client';
    }

    function fill() {
        const role    = currentRole();
        const options = (recipients[project.value] || {})[role] || {};
        const ids     = Object.keys(options);

        label.textContent = labels[role];
        user.innerHTML = '';

        if (!project.value) {
            user.add(new Option('Select a project first', ''));
            hint.textContent = '';
        } else if (!ids.length) {
            user.add(new Option(role === 'vendor' ? 'No vendors assigned to this project' : 'Project has no client', ''));
            hint.textContent = role === 'vendor' ? 'Assign vendors on the project first.' : '';
        } else {
            if (ids.length > 1) user.add(new Option('Select ' + labels[role], ''));
            ids.forEach(id => user.add(new Option(options[id], id, false, String(id) === String(selected))));
            hint.textContent = '';
        }
        selected = null; // only pre-select on first render
    }

    project.addEventListener('change', fill);
    radios.forEach(r => r.addEventListener('change', fill));
    fill();
})();
</script>
@endpush
