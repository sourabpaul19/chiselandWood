<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectComment;
use App\Models\ProjectCommentImage;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Project discussion for vendors. A vendor can only see and post on projects they are
 * assigned to, and can only edit or delete their own messages and photos.
 */
class ProjectCommentController extends Controller
{
    public function index($projectId)
    {
        Portal::authorizeProject((int) $projectId);

        $project = Project::with(['projectStatus', 'client.user', 'staffs.user'])->findOrFail($projectId);
        $comments = ProjectComment::where('project_id', $projectId)
            ->whereNull('parent_id')
            ->with(['user', 'images', 'replies.user', 'replies.images'])
            ->latest()
            ->get();

        return view('vendor.project-comments', compact('project', 'comments'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'project_id' => 'required|integer',
            'comment'    => 'required|string|max:5000',
            'parent_id'  => 'nullable|integer',
            'images.*'   => 'image|mimes:jpg,jpeg,png|max:2048',
        ]);

        Portal::authorizeProject((int) $request->project_id);

        if ($request->filled('parent_id')) {
            abort_unless(ProjectComment::where('id', $request->parent_id)->where('project_id', $request->project_id)->exists(), 422);
        }

        $comment = ProjectComment::create([
            'project_id' => $request->project_id,
            'user_id'    => Auth::id(),
            'user_type'  => 'vendor',
            'comment'    => $request->comment,
            'parent_id'  => $request->parent_id,
        ]);

        $this->storeImages($request, $comment);

        return back()->with('success', 'Message posted.');
    }

    public function update(Request $request, $id)
    {
        $comment = $this->own($id);

        $request->validate([
            'comment'  => 'required|string|max:5000',
            'images.*' => 'image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $comment->update(['comment' => $request->comment]);
        $this->storeImages($request, $comment);

        return back()->with('success', 'Message updated.');
    }

    public function destroy($id)
    {
        $comment = $this->own($id);

        foreach ($comment->images as $img) {
            Storage::disk('secure')->delete($img->image);
        }
        $comment->delete();

        return back()->with('success', 'Message deleted.');
    }

    public function deleteImage($id)
    {
        $image = ProjectCommentImage::findOrFail($id);
        $this->own($image->project_comment_id);

        Storage::disk('secure')->delete($image->image);
        $image->delete();

        return back()->with('success', 'Photo removed.');
    }

    private function own($id): ProjectComment
    {
        $comment = ProjectComment::with('images')->findOrFail($id);
        abort_unless((int) $comment->user_id === (int) Auth::id(), 403, 'You can only change your own messages.');
        Portal::authorizeProject((int) $comment->project_id);

        return $comment;
    }

    private function storeImages(Request $request, ProjectComment $comment): void
    {
        foreach ((array) $request->file('images', []) as $image) {
            ProjectCommentImage::create([
                'project_comment_id' => $comment->id,
                'image'              => $image->store('comment-images', 'secure'),
            ]);
        }
    }
}
