<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Serves files from the private "secure" disk (Phase 8 security fix - these used to sit in the public folder, readable by anyone with the link).
 * Each folder has its own rule for who may open it; anything not matched is refused.
 */
class FileController extends Controller
{
    /** Types a browser may show inline; anything else is always downloaded (an uploaded .html / .svg must never run on our domain). */
    private const INLINE = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'];

    public function show(Request $request, string $path)
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        abort_if(str_contains($path, '..') || !Storage::disk('secure')->exists($path), 404);
        abort_unless($this->allowed($request->user(), $path), 403);

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $name = file_safe(\Illuminate\Support\Str::after(basename($path), '_') ?: basename($path)) ?: 'file';
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=600'];

        return isset(self::INLINE[$ext]) && !$request->boolean('download')
            ? response()->file(Storage::disk('secure')->path($path), $headers + ['Content-Type' => self::INLINE[$ext], 'Content-Disposition' => 'inline; filename="' . $name . '"'])
            : Storage::disk('secure')->download($path, $name, $headers);
    }

    private function allowed($u, string $path): bool
    {
        $top = explode('/', $path)[0];
        $admin = $u->role === 'admin';
        $can = fn (string $perm) => $admin && $u->hasPermission($perm);

        return match ($top) {
            // documents sent for signature, and their signed copies: the office, or the person they were sent to
            'documents', 'signed_documents' => $can('documents.view') || Document::where('user_id', $u->id)
                ->where(fn ($q) => $q->where('file_path', $path)->orWhere('signed_file_path', $path))->exists(),
            // KYC / profile documents: the office (that module), or the owner of the profile
            'clients' => $can('clients.view') || ($u->client?->document === $path),
            'staff' => $can('staff.view') || $can('hr.view') || (DB::table('staff')->where('user_id', $u->id)->value('document') === $path),
            'vendor', 'vendors' => $can('vendors.view') || ($u->vendor?->document === $path),
            'inventory-vendors' => $can('inventory_vendors.view') || ($u->inventoryVendor?->document === $path),
            // project design files and comment photos: the office, or a client / vendor / staff member on that project
            'projects' => $can('projects.view') || $this->onProject($u, DB::table('projects')->where('design_file', $path)->value('id')),
            'comment-images' => $can('projects.view') || $this->onProject($u, DB::table('project_comment_images as i')
                ->join('project_comments as c', 'c.id', '=', 'i.project_comment_id')->where('i.image', $path)->value('c.project_id')),
            // attachments added on the old task form
            'uploads' => $can('tasks.view') || $this->taskVisible($u, $path),
            default => false,
        };
    }

    private function onProject($u, $projectId): bool
    {
        if (!$projectId || !in_array($u->role, ['client', 'vendor', 'staff'], true)) {
            return false;
        }
        try {
            return in_array((int) $projectId, array_map('intval', Portal::projectIds()), true);
        } catch (\Throwable) {
            return false;
        }
    }

    private function taskVisible($u, string $path): bool
    {
        $task = \App\Models\Task::where('documents', 'like', '%' . addcslashes(basename($path), '%_\\') . '%')->first();

        return $task && \App\Support\TaskAccess::canView($u, $task);
    }
}
