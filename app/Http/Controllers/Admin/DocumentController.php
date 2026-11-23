<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Documents shared with clients or contractors for viewing / e-signing.
 *
 * A document belongs to a project and is addressed to one recipient:
 *  - role "client": the project's client
 *  - role "vendor": one of the contractors assigned to the project
 * Every screen takes ?role=client|vendor so the two lists are managed separately.
 */
class DocumentController extends Controller
{
    private const ROLES = ['client' => 'Client', 'vendor' => 'Contractor'];

    public function index(Request $request)
    {
        $role  = $this->role($request);
        $query = Document::with(['project', 'user']);

        if ($role) {
            $query->whereHas('user', fn ($q) => $q->where('role', $role));
        }

        if ($request->status === 'signed') {
            $query->where('is_signed', true);
        } elseif ($request->status === 'unsigned') {
            $query->where('is_signed', false);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhereHas('project', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")
                                                     ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $documents = $query->latest()->paginate(10)->appends($request->all());

        // Counts for the status tabs, within the current role.
        $base = Document::query()->when($role, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('role', $role)));
        $counts = [
            'all'      => (clone $base)->count(),
            'signed'   => (clone $base)->where('is_signed', true)->count(),
            'unsigned' => (clone $base)->where('is_signed', false)->count(),
        ];

        $users    = User::whereIn('role', $role ? [$role] : array_keys(self::ROLES))->orderBy('name')->get();
        $projects = Project::orderBy('name')->get();
        $roles    = self::ROLES;

        return view('admin.documents.index', compact('documents', 'users', 'projects', 'role', 'roles', 'counts'));
    }

    public function create(Request $request)
    {
        $role = $this->role($request) ?? 'client';

        return view('admin.documents.create', $this->formData($role, new Document(['project_id' => $request->project_id])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        $data['file_path'] = $request->file('file')->store('documents', 'secure');

        Document::create($data);

        return redirect()->route('admin.documents.index', ['role' => $request->role])
            ->with('success', self::ROLES[$request->role] . ' document uploaded successfully.');
    }

    public function signedIndex(Request $request)
    {
        $role = $this->role($request);

        $documents = Document::with(['project', 'user'])
            ->where('is_signed', true)
            ->when($role, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('role', $role)))
            ->latest('updated_at')
            ->get();

        $roles = self::ROLES;

        return view('admin.documents.signed', compact('documents', 'role', 'roles'));
    }

    public function edit($id)
    {
        $document = Document::with('user')->findOrFail($id);
        $role     = $document->user->role ?? 'client';

        if ($document->is_signed) {
            return redirect()->route('admin.documents.index', ['role' => $role])
                ->with('error', 'Signed document cannot be edited.');
        }

        return view('admin.documents.edit', $this->formData($role, $document));
    }

    public function update(Request $request, $id)
    {
        $document = Document::findOrFail($id);

        if ($document->is_signed) {
            return redirect()->route('admin.documents.index')
                ->with('error', 'Signed document cannot be updated.');
        }

        $data = $this->validated($request, false);

        if ($request->hasFile('file')) {
            if ($document->file_path) {
                Storage::disk('secure')->delete($document->file_path);
            }
            $data['file_path'] = $request->file('file')->store('documents', 'secure');
        }

        $document->update($data);

        return redirect()->route('admin.documents.index', ['role' => $request->role])
            ->with('success', 'Document updated successfully.');
    }

    /* ------------------------------------------------------------------ helpers */

    private function role(Request $request): ?string
    {
        return array_key_exists($request->role, self::ROLES) ? $request->role : null;
    }

    /**
     * Who can receive a document on each project, keyed by project id and role:
     * [project_id => ['client' => [user_id => name], 'vendor' => [user_id => name]]]
     */
    private function recipients(): array
    {
        $map = [];

        foreach (Project::with(['client.user', 'vendors.user'])->orderBy('name')->get() as $project) {
            $client = $project->client?->user;

            $map[$project->id] = [
                'client' => $client ? [$client->id => $client->name] : [],
                'vendor' => $project->vendors
                    ->filter(fn ($v) => $v->user)
                    ->mapWithKeys(fn ($v) => [$v->user->id => $v->user->name . ($v->contact_person ? " ({$v->contact_person})" : '')])
                    ->all(),
            ];
        }

        return $map;
    }

    private function formData(string $role, Document $document): array
    {
        return [
            'document'   => $document,
            'role'       => $role,
            'roles'      => self::ROLES,
            'projects'   => Project::orderBy('name')->get(),
            'recipients' => $this->recipients(),
        ];
    }

    /** Validate the form and make sure the recipient really belongs to the project in that role. */
    private function validated(Request $request, bool $fileRequired): array
    {
        $request->validate([
            'role'       => 'required|in:' . implode(',', array_keys(self::ROLES)),
            'title'      => 'required|string|max:255',
            'project_id' => 'required|exists:projects,id',
            'user_id'    => 'required|exists:users,id',
            'file'       => ($fileRequired ? 'required' : 'nullable') . '|file|mimes:pdf|max:10240',
        ], [
            'file.mimes' => 'Please upload a PDF - only PDFs can be e-signed.',
        ]);

        $allowed = $this->recipients()[$request->project_id][$request->role] ?? [];

        if (!array_key_exists((int) $request->user_id, $allowed)) {
            throw ValidationException::withMessages([
                'user_id' => $request->role === 'vendor'
                    ? 'This contractor is not assigned to the selected project.'
                    : 'This client does not own the selected project.',
            ]);
        }

        return $request->only('title', 'project_id', 'user_id');
    }
}
