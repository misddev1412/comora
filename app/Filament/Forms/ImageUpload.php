<?php

namespace App\Filament\Forms;

use App\Media\ImageSize;
use Filament\Forms\Components\FileUpload;

class ImageUpload
{
    public static function configure(FileUpload $field, array $size, string $prompt = 'Kéo thả ảnh hoặc'): FileUpload
    {
        [$width, $height] = $size;

        return $field->imageEditor()
            ->imageEditorViewportWidth($width)
            ->imageEditorViewportHeight($height)
            ->imageEditorAspectRatioOptions(["{$width}:{$height}", null])
            ->extraAlpineAttributes(['x-init' => 'queueUploadedImageCrops($el, $data, $watch)'])
            ->placeholder(e($prompt).' <span class="filepond--label-action">chọn tệp</span><br>Ảnh gợi ý '.ImageSize::label($size));
    }
}
