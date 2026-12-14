<?php

namespace App\Filament\Concerns;

use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

trait GeneratesSlug
{
    #[Locked]
    public ?string $generatedSlug = null;

    #[Unexposed]
    public function usesGeneratedSlug(?string $slug): bool
    {
        return blank($slug) || $slug === $this->generatedSlug;
    }

    #[Unexposed]
    public function generateSlug(?string $name): ?string
    {
        if (blank($name)) {
            return $this->generatedSlug = null;
        }

        $model = static::getResource()::getModel();
        $base = Str::slug($name) ?: $this->slugFallback();
        $slug = rtrim(substr($base, 0, 255), '-');

        for ($number = 2; $model::query()->where('slug', $slug)->exists(); $number++) {
            $suffix = '-'.$number;
            $slug = rtrim(substr($base, 0, 255 - strlen($suffix)), '-').$suffix;
        }

        return $this->generatedSlug = $slug;
    }

    protected function beforeValidate(): void
    {
        if ($this->usesGeneratedSlug($this->data['slug'] ?? null)) {
            $this->data['slug'] = $this->generateSlug($this->data[$this->slugSource()] ?? null);
        }
    }

    abstract protected function slugSource(): string;

    abstract protected function slugFallback(): string;
}
