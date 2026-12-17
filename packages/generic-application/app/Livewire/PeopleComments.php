<?php

namespace App\Livewire;

use App\Filament\Resources\People\PeopleResource;
use App\Models\Comment;
use App\Models\People;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class PeopleComments extends Component implements HasForms
{
    use InteractsWithForms, WithFileUploads;

    #[Locked]
    public $record;

    public $content = '';

    public $image;

    public $tempUrl;

    public function mount($record): void
    {
        $this->record = $record;
        $this->authorizeRecord();
    }

    private function authorizeRecord(): void
    {
        abort_unless(auth()->check() && $this->record instanceof People
            && $this->record->exists
            && PeopleResource::canAccess()
            && PeopleResource::canView($this->record), 403);
    }

    protected function getFormSchema(): array
    {
        return [
            Forms\Components\Textarea::make('content')
                ->label('Comment')
                ->rows(3)
                ->required(),
            // Forms\Components\FileUpload::make('image')
            //     ->label('Add Image (Optional)')
            //     ->image()
            //     ->directory('comments')
            //     ->maxSize(10240)
            //     ->disk('s3')
            //     ->visibility('public')
            //     ->preserveFilenames(),
        ];
    }

    public function submit()
    {
        $this->authorizeRecord();
        $data = $this->form->getState();

        $comment = Comment::create([
            'content' => $this->content,
            'user_id' => auth()->id(),
            'people_id' => $this->record->id,
            // 'image' => $data['image'] ? $data['image']->store('comments', 's3') : null,
        ]);

        $this->reset(['content', 'image']);
        $this->form->fill();

        session()->flash('message', 'Comment added!');
        $this->dispatch('comment-added');
    }

    public function render()
    {
        $this->authorizeRecord();

        return view('livewire.people-comments', [
            'comments' => Comment::where('people_id', $this->record->id)
                ->with('user')
                ->latest()
                ->get(),
        ]);
    }
}
