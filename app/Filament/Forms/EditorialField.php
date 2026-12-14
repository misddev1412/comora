<?php

namespace App\Filament\Forms;

use App\Models\MediaFile;
use App\Support\EditorialHtml;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Icons\Heroicon;

class EditorialField
{
    public static function make(string $name, bool $supportsPlainText = false, string $mediaDirectory = 'articles'): RichEditor
    {
        $field = RichEditor::make($name)
            ->fileAttachments(false)
            ->tools([
                RichEditorTool::make('insertLibraryImage')->label('Chèn ảnh')->icon(Heroicon::OutlinedPhoto)->action(),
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
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'link'],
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
