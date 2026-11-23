{{--
    Project discussion thread, shared by the client, contractor and staff portals.
    Params: $project, $comments (top-level, with replies/images/user loaded),
            $routes = ['store' => name, 'update' => name, 'delete' => name, 'image' => name]
--}}
@php
    $me = auth()->id();
    $initials = fn ($n) => \Illuminate\Support\Str::of($n ?: '?')->explode(' ')->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->join('');
    $roleLabel = ['admin' => 'ChiselWood team', 'staff' => 'ChiselWood team', 'client' => 'Client', 'vendor' => 'Contractor'];
    $roleTone  = ['admin' => 'is-brand', 'staff' => 'is-brand', 'client' => 'is-info', 'vendor' => 'is-warn'];
@endphp

<div class="thread">
    {{-- New message --}}
    <form method="POST" action="{{ route($routes['store']) }}" enctype="multipart/form-data" class="thread-compose">
        @csrf
        <input type="hidden" name="project_id" value="{{ $project->id }}">
        <span class="thread-avatar is-me">{{ $initials(auth()->user()->name) }}</span>
        <div class="thread-compose-body">
            <label for="new-comment" class="visually-hidden">Write a message</label>
            <textarea id="new-comment" name="comment" class="textbox w-100" rows="3" required placeholder="Write a message to the team - questions, approvals, site updates…"></textarea>
            <div class="thread-compose-actions">
                <label class="thread-attach"><i class="fa-solid fa-paperclip"></i> Attach photos
                    <input type="file" name="images[]" multiple accept="image/png,image/jpeg" hidden onchange="this.parentElement.querySelector('span').textContent = this.files.length ? this.files.length + ' selected' : ''">
                    <span></span>
                </label>
                <button class="btn btn-theme" type="submit"><i class="fa-solid fa-paper-plane" style="font-size:11px"></i> Post message</button>
            </div>
        </div>
    </form>

    @forelse($comments as $comment)
        @foreach(collect([$comment])->concat($comment->replies) as $msg)
            @php $isReply = $msg->parent_id !== null; $mine = (int) $msg->user_id === (int) $me; @endphp
            <article class="thread-item {{ $isReply ? 'is-reply' : '' }} {{ $mine ? 'is-mine' : '' }}">
                <span class="thread-avatar">{{ $initials($msg->user->name ?? ucfirst($msg->user_type)) }}</span>
                <div class="thread-bubble">
                    <div class="thread-meta">
                        <strong>{{ $mine ? 'You' : ($msg->user->name ?? ucfirst($msg->user_type)) }}</strong>
                        <span class="ins-pill {{ $roleTone[$msg->user_type] ?? '' }}">{{ $roleLabel[$msg->user_type] ?? ucfirst($msg->user_type) }}</span>
                        <time datetime="{{ $msg->created_at->toIso8601String() }}" title="{{ $msg->created_at->format('d M Y, h:i A') }}">{{ $msg->created_at->diffForHumans() }}</time>
                    </div>
                    <p class="thread-text">{{ $msg->comment }}</p>

                    @if($msg->images->count())
                        <div class="thread-images">
                            @foreach($msg->images as $img)
                                <figure>
                                    <a href="{{ secure_file_url($img->image) }}" target="_blank"><img src="{{ secure_file_url($img->image) }}" alt="Attachment"></a>
                                    @if($mine)
                                        <form method="POST" action="{{ route($routes['image'], $img->id) }}" onsubmit="return confirm('Remove this photo?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="thread-img-del" aria-label="Remove photo"><i class="fa-solid fa-xmark"></i></button>
                                        </form>
                                    @endif
                                </figure>
                            @endforeach
                        </div>
                    @endif

                    @if($mine)
                        <div class="thread-actions">
                            <a href="#" data-bs-toggle="modal" data-bs-target="#editMsg{{ $msg->id }}">Edit</a>
                            <form method="POST" action="{{ route($routes['delete'], $msg->id) }}" onsubmit="return confirm('Delete this message?')">
                                @csrf @method('DELETE')
                                <button type="submit">Delete</button>
                            </form>
                        </div>

                        <div class="modal fade" id="editMsg{{ $msg->id }}" tabindex="-1" aria-labelledby="editMsgLabel{{ $msg->id }}" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <form method="POST" action="{{ route($routes['update'], $msg->id) }}" enctype="multipart/form-data">
                                        @csrf
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="editMsgLabel{{ $msg->id }}">Edit message</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <textarea name="comment" class="textbox w-100 mb-2" rows="4" required>{{ $msg->comment }}</textarea>
                                            <label class="form-label">Add photos</label>
                                            <input type="file" name="images[]" multiple accept="image/png,image/jpeg" class="textbox w-100">
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-theme">Save changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </article>
        @endforeach

        {{-- Reply to this conversation --}}
        <form method="POST" action="{{ route($routes['store']) }}" enctype="multipart/form-data" class="thread-reply">
            @csrf
            <input type="hidden" name="project_id" value="{{ $project->id }}">
            <input type="hidden" name="parent_id" value="{{ $comment->id }}">
            <input type="text" name="comment" class="textbox" placeholder="Reply…" required aria-label="Reply to this message">
            <label class="thread-attach" title="Attach photos"><i class="fa-solid fa-paperclip"></i>
                <input type="file" name="images[]" multiple accept="image/png,image/jpeg" hidden onchange="this.parentElement.querySelector('span').textContent = this.files.length || ''"><span></span>
            </label>
            <button class="btn" type="submit">Reply</button>
        </form>
    @empty
        <div class="ins-empty"><i class="fa-regular fa-comments" style="color:var(--ins-muted)"></i><strong>No messages yet</strong>Start the conversation - the team will be notified when they open the project.</div>
    @endforelse
</div>
