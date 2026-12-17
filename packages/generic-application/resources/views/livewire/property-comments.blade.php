<div style="display: flex; flex-direction: column; gap: 24px;">
    <!-- Form Card -->
    <div style="background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); padding: 20px;">
        <h3 style="font-size: 18px; font-weight: 600; margin-bottom: 16px;">Add Comment</h3>

        <div style="margin-bottom: 16px;">
            {{ $this->form }}
        </div>

        <div style="display: flex; align-items: center; justify-content: space-between;">
            <x-filament::button wire:click="submit" color="primary">
                Submit
            </x-filament::button>

            @if (session('message'))
                <x-filament::badge color="success">
                    {{ session('message') }}
                </x-filament::badge>
            @endif
        </div>
    </div>

    <!-- Comments Section -->
    <div style="background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); padding: 20px;">
        <h3 style="font-size: 18px; font-weight: 600; margin-bottom: 20px;">
            Comments ({{ $comments->count() }})
        </h3>

        @forelse ($comments as $comment)
            <div style="background: #f9fafb; border: 1px solid #eee; border-radius: 10px; padding: 12px 16px; margin-bottom: 12px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <strong style="font-size: 14px; color: #111;">
                        {{ $comment->user->name ?? 'Unknown User' }}
                    </strong>
                    <span style="font-size: 12px; color: #6b7280;">
                        {{ $comment->created_at->diffForHumans() }}
                    </span>
                </div>
                <p style="font-size: 14px; color: #374151; margin: 0; white-space: pre;-wrap">
{{ $comment->content }}
                </p>
                @if ($comment->image)
                    <img 
                        src="{{ $comment->image }}" 
                        alt="Comment Image" 
                        style="margin-top: 8px; border-radius: 8px; max-width: 100%; height: auto;"
                    >
                @endif
            </div>
        @empty
            <p style="font-size: 14px; color: #6b7280; font-style: italic; margin: 0;">
                No comments yet. Be the first to comment!
            </p>
        @endforelse
    </div>
</div>
