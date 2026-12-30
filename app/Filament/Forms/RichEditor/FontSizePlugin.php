<?php

namespace App\Filament\Forms\RichEditor;

use App\Support\EditorialHtml;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\RichEditor\ToolbarButtonGroup;
use Illuminate\Support\HtmlString;

/** "Cỡ chữ" in the rich text editor: a dropdown of fixed sizes, stored as <span data-font-size="20">. */
class FontSizePlugin implements RichContentPlugin
{
    public static function toolbarGroup(): ToolbarButtonGroup
    {
        return ToolbarButtonGroup::make('Cỡ chữ', ['fontSizeDefault', ...array_map(fn (int $size): string => 'fontSize'.$size, EditorialHtml::FONT_SIZES)])
            ->icon(self::icon())
            ->textualButtons();
    }

    /** A small and a large "A": no Heroicon says "text size". */
    private static function icon(): HtmlString
    {
        return new HtmlString('<svg class="fi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 19 15.5 4 22 19M11.4 14h8.2M2 19l3.5-8L9 19M3.3 16.2h4.4"/></svg>');
    }

    public function getTipTapPhpExtensions(): array
    {
        return [new FontSizeMark];
    }

    public function getTipTapJsExtensions(): array
    {
        $path = 'themes/admin/rich-editor-font-size.js';

        return [asset($path).'?v='.filemtime(public_path($path))];
    }

    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('fontSizeDefault')->label('Mặc định')->icon(self::icon())
                ->activeStyling(false)
                ->jsHandler('$getEditor()?.chain().focus().unsetFontSize().run()'),
            ...array_map(fn (int $size): RichEditorTool => RichEditorTool::make('fontSize'.$size)
                ->label($size.' px')->icon(self::icon())
                ->activeKey('fontSize')->activeOptions(['data-font-size' => (string) $size])
                ->jsHandler("\$getEditor()?.chain().focus().setFontSize('{$size}').run()"), EditorialHtml::FONT_SIZES),
        ];
    }

    public function getEditorActions(): array
    {
        return [];
    }
}
