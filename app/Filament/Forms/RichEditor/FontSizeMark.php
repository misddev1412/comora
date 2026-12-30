<?php

namespace App\Filament\Forms\RichEditor;

use Tiptap\Core\Mark;

class FontSizeMark extends Mark
{
    public static $name = 'fontSize';

    public function parseHTML(): array
    {
        return [['tag' => 'span[data-font-size]']];
    }

    public function addAttributes(): array
    {
        return ['data-font-size' => [
            'parseHTML' => fn ($node): ?string => $node->getAttribute('data-font-size') ?: null,
        ]];
    }

    public function renderHTML($mark, $HTMLAttributes = []): array
    {
        return ['span', $HTMLAttributes, 0];
    }
}
