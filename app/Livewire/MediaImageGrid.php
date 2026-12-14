<?php

namespace App\Livewire;

use App\Models\MediaFile;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class MediaImageGrid extends Component
{
    use WithoutUrlPagination, WithPagination;

    public string $search = '';

    #[Locked]
    public array $selectedIds = [];

    #[Locked]
    public bool $multiple = false;

    #[Locked]
    public bool $includeVideos = false;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $user = Filament::auth()->user();
        Gate::forUser($user)->authorize('viewAny', MediaFile::class);

        $search = Str::substr(trim($this->search), 0, 120);
        $files = MediaFile::publicLibrary($user, $this->includeVideos)
            ->when($search !== '', fn ($query) => $query->whereLike('original_name', '%'.addcslashes($search, '\\%_').'%'))
            ->latest('id')->paginate(12);

        return view('livewire.media-image-grid', compact('files', 'search'));
    }
}
