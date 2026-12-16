<?php

namespace App\Filament\Forms;

use App\Media\ImageSize;
use App\Models\MediaFile;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

class ImageField
{
    public static function make(
        string $name,
        string $directory,
        ?Closure $fallback = null,
        string $preview = 'photo',
        ?string $pickerLabel = null,
        ?array $size = null,
    ): TextInput {
        $size ??= match ($preview) {
            'logo' => ImageSize::LOGO,
            'banner' => ImageSize::WIDE,
            default => ImageSize::PHOTO,
        };
        $field = TextInput::make($name)->maxLength(2048)->live(debounce: 500);
        $previewContent = function (TextInput $component, Get $get) use ($fallback, $preview, $size) {
            $value = trim((string) $component->getState());
            if ($value === '') {
                $src = $fallback ? $fallback($get) : null;
            } elseif (preg_match('~^https://[^\s\\\\]+$~i', $value) && filter_var($value, FILTER_VALIDATE_URL)) {
                $src = $value;
            } else {
                $src = preg_match('~^/(?:catalog|themes/forklift)/[a-z0-9._-]+\.(?:jpg|jpeg|png|webp|avif|gif)$~i', $value)
                    ? asset(ltrim($value, '/'))
                    : null;
            }

            return view('components.admin.image-preview', [
                'src' => $src,
                'size' => $size,
                'variant' => $preview,
                'label' => $component->getLabel(),
                'previewKey' => $component->getStatePath(),
            ]);
        };
        $picker = ImagePickerAction::make('selectUploadedImage', $directory, function (MediaFile $file, Action $action): void {
            $component = $action->getSchemaComponent();
            $component->makeSetUtility()($component, $file->publicUrl(), shouldCallUpdatedHooks: true);
        }, $size);

        if ($pickerLabel !== null) {
            return $field->aboveContent($previewContent)
                ->belowContent($picker->label($pickerLabel)->button()->color('gray')->outlined());
        }

        return $field->suffixAction($picker)->belowContent($previewContent);
    }
}
