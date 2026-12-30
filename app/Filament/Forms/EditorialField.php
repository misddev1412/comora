<?php

namespace App\Filament\Forms;

use App\Filament\ActionIcons;
use App\Filament\Forms\RichEditor\FontSizePlugin;
use App\Models\MediaFile;
use App\Support\EditorialHtml;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\RichEditorTool;

class EditorialField
{
    /** Keyed by the colour itself: the key is what gets stored (see EditorialHtml). */
    private const TEXT_COLORS = [
        '#d92d20' => 'Đỏ',
        '#0167c1' => 'Xanh dương',
        '#b45309' => 'Vàng đậm',
        '#feb916' => 'Vàng',
        '#15803d' => 'Xanh lá',
        '#0d1d32' => 'Xanh đen',
        '#667085' => 'Xám',
    ];

    public static function make(string $name, bool $supportsPlainText = false, string $mediaDirectory = 'articles'): RichEditor
    {
        $field = RichEditor::make($name)
            ->fileAttachments(false)
            ->tools([
                RichEditorTool::make('insertLibraryImage')->label('Chèn ảnh')->icon(ActionIcons::IMAGE)->action(),
            ])
            ->registerActions([
                ImagePickerAction::make('insertLibraryImage', $mediaDirectory, function (MediaFile $file, Action $action, array $arguments): void {
                    $action->getSchemaComponent()->runCommands([
                        EditorCommand::make('insertContent', arguments: [[
                            'type' => 'image',
                            'attrs' => ['src' => $file->publicUrl(), 'alt' => pathinfo($file->original_name, PATHINFO_FILENAME)],
                        ]]),
                    ], editorSelection: $arguments['editorSelection'] ?? null);
                })->modalHeading('Chèn ảnh từ thư viện')->modalSubmitActionLabel('Chèn ảnh'),
            ])
            ->plugins([new FontSizePlugin])
            ->textColors(self::TEXT_COLORS)
            ->customTextColors()
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'link'],
                ['textColor', FontSizePlugin::toolbarGroup()],
                ['insertLibraryImage'],
                ['paragraph', 'h2', 'h3'],
                ['bulletList', 'orderedList', 'blockquote'],
                ['clearFormatting', 'undo', 'redo'],
            ])
            ->columnSpanFull();

        if ($supportsPlainText) {
            $field->formatStateUsing(fn (?string $state): ?string => app(EditorialHtml::class)->fromPlainTextOrHtml($state));
        }

        return $field;
    }
}
