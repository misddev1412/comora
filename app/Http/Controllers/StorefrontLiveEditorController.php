<?php

namespace App\Http\Controllers;

use App\Filament\Pages\StorefrontAppearance;
use App\Models\StorefrontHomeLayout;
use App\Storefront\HomeLayout;
use App\Storefront\Storefront;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StorefrontLiveEditorController extends Controller
{
    public function show(Request $request, Storefront $storefront)
    {
        if (! $request->user()) {
            return redirect()->guest(route('filament.admin.auth.login'));
        }

        $this->authorizeAdmin($request);

        return response()->view('filament.pages.storefront-live-editor', [
            'theme' => $storefront->theme,
            'themeLabel' => Storefront::THEMES[$storefront->theme],
            'home' => new HomeLayout($storefront->theme),
            'backUrl' => StorefrontAppearance::getUrl(['theme' => $storefront->theme], panel: 'admin'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, Storefront $storefront, CatalogController $catalog)
    {
        $this->authorizeAdmin($request);

        return response($catalog->home($request, $storefront))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function themePreview(Request $request, string $theme, Storefront $storefront, CatalogController $catalog)
    {
        $this->authorizeAdmin($request);
        abort_unless(isset(Storefront::THEMES[$theme]), 404);

        $options = $storefront->options;
        if ($request->isMethod('post')) {
            $draft = $request->input('draft');
            abort_unless(is_string($draft) && strlen($draft) <= 32768, 422);
            $draft = json_decode($draft, true);
            abort_unless(is_array($draft), 422);

            $options['themes'][$theme] = array_replace($options['themes'][$theme] ?? [], [
                'name' => $this->previewText($draft['name'] ?? null, 100),
                'logo_url' => $this->previewImage($draft['logo_url'] ?? null),
                'hero_title' => $this->previewText($draft['hero_title'] ?? null, 100),
                'hero_accent' => $this->previewText($draft['hero_accent'] ?? null, 100),
                'hero_description' => $this->previewText($draft['hero_description'] ?? null, 250),
                'hero_url' => $this->previewImage($draft['hero_url'] ?? null),
            ]);

            $placeholder = $draft['product_placeholder'] ?? [];
            $mode = $placeholder['mode'] ?? null;
            $options['product_placeholders'][$theme] = [
                'mode' => in_array($mode, ['theme', 'generic', 'custom'], true) ? $mode : 'theme',
                'url' => $this->previewImage($placeholder['url'] ?? null),
            ];
        }

        $preview = new Storefront($theme, $options);
        // The storefront's image components also resolve the current theme.
        app()->instance(Storefront::class, $preview);
        try {
            return response($catalog->home($request, $preview)->render())
                ->header('Cache-Control', 'private, no-store')
                ->header('X-Robots-Tag', 'noindex, nofollow');
        } finally {
            app()->instance(Storefront::class, $storefront);
        }
    }

    private function previewText(mixed $value, int $maxLength): ?string
    {
        return is_string($value) ? mb_substr($value, 0, $maxLength) : null;
    }

    private function previewImage(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 2048
            && str_starts_with(strtolower($value), 'https://') && filter_var($value, FILTER_VALIDATE_URL)
            ? $value
            : null;
    }

    public function publish(Request $request, Storefront $storefront)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'theme' => ['required', 'string', Rule::in(array_keys(Storefront::THEMES))],
            'revision' => ['present', 'nullable', 'uuid'],
        ]);

        abort_if($data['theme'] !== $storefront->theme, 409, 'Theme đang dùng đã thay đổi. Tải lại trình chỉnh sửa.');

        $home = new HomeLayout($storefront->theme);
        $layout = $request->validate($home->rules($request->input('layout.order')))['layout'];
        $layout['sections'] = array_intersect_key($layout['sections'], array_flip($layout['order']));
        $revision = (string) Str::uuid();
        $values = [
            'revision' => $revision,
            'layout' => json_encode($layout, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ];
        $written = $data['revision'] === null
            ? StorefrontHomeLayout::query()->insertOrIgnore($values + ['theme' => $storefront->theme, 'created_at' => now()])
            : StorefrontHomeLayout::query()->whereKey($storefront->theme)->where('revision', $data['revision'])->update($values);

        abort_unless($written, 409, 'Trang chủ đã được cập nhật ở nơi khác. Tải lại trình chỉnh sửa để xem bản mới.');

        return response()->json(['revision' => $revision]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->is_admin === true, 403);
    }
}
