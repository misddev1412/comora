<?php

namespace App\Storefront;

use App\Models\Category;
use App\Models\StorefrontHomeLayout;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class HomeLayout
{
    private const COLOR = 'regex:/^#[0-9a-f]{6}$/i';

    public const ITEM_LIMIT = 60;

    public const HOTLINE_PATTERN = '/^\+?(?=(?:[^0-9]*[0-9]){8})[0-9][0-9 ()-]{7,19}$/D';

    public const SECTION_LIMIT = 60;

    public const DOCK_DEFAULTS = ['side' => 'right', 'first' => 'cart', 'offset' => 0];

    public readonly array $sections;

    public readonly array $layout;

    public readonly array $dataFields;

    public readonly array $itemLists;

    public readonly ?string $revision;

    private ?Collection $catalogCategories = null;

    public function __construct(string $theme)
    {
        $this->sections = config("storefront-home.{$theme}");
        $this->dataFields = config("storefront-home-data.{$theme}", []);
        $this->itemLists = config("storefront-home-items.{$theme}", []);
        $saved = StorefrontHomeLayout::find($theme);
        $this->revision = $saved?->revision;
        $layout = $saved?->layout ?? [];
        $defaultOrder = array_keys(array_filter($this->sections, fn (array $section): bool => $section[2] ?? true));
        $layout['order'] = array_values(array_unique(array_filter(
            $layout['order'] ?? $defaultOrder,
            fn ($section): bool => $this->sectionType($section) !== null,
        )));
        $this->layout = $layout;
    }

    public function visible(string $section): bool
    {
        return in_array($section, $this->layout['order'], true)
            && ! ($this->layout['sections'][$section]['hidden'] ?? false);
    }

    public function dock(): array
    {
        return ($this->layout['dock'] ?? []) + self::DOCK_DEFAULTS;
    }

    public function heroImages(string $section, array $defaults): array
    {
        return array_map(function (array $image, int $index) use ($section): array {
            $suffix = $index === 0 ? '' : '-'.($index + 1);

            return [
                'desktop' => $this->value($section, 'image'.$suffix, $image['desktop']),
                'mobile' => $this->value($section, 'image-mobile'.$suffix, $image['mobile']),
            ];
        }, $defaults, array_keys($defaults));
    }

    public function firstVisible(string $type): ?string
    {
        foreach ($this->layout['order'] as $section) {
            if ($this->sectionType($section) === $type && $this->visible($section)) {
                return $section;
            }
        }

        return null;
    }

    public function anchor(string $type, string $id): ?string
    {
        $section = $this->firstVisible($type);

        return $section === null ? null : '#'.$this->elementId($section, $id);
    }

    public function elementId(string $section, string $id): string
    {
        return $section === $this->sectionType($section) ? $id : $id.'--'.$section;
    }

    public function sectionType(mixed $section): ?string
    {
        if (! is_string($section)) {
            return null;
        }
        if (isset($this->sections[$section])) {
            return $section;
        }

        return preg_match('/^([a-z]+)--[0-9a-f]{12}$/D', $section, $matches)
            && isset($this->sections[$matches[1]]) ? $matches[1] : null;
    }

    public function renderedSections(bool $preview): array
    {
        return $preview
            ? array_values(array_unique([...$this->layout['order'], ...array_keys($this->sections)]))
            : array_values(array_filter($this->layout['order'], $this->visible(...)));
    }

    public function text(string $section, string $field, string $default): string
    {
        return $this->layout['sections'][$section]['text'][$field] ?? $default;
    }

    public function value(string $section, string $field, ?string $default = null): ?string
    {
        return $this->layout['sections'][$section]['data'][$field] ?? $default;
    }

    /** @return array{header: array, footer: array} */
    public function outerPhones(): array
    {
        $legacy = $this->items('phones');

        return [
            'header' => $this->layout['contact_phones']['header'] ?? $legacy,
            'footer' => $this->layout['contact_phones']['footer'] ?? $legacy,
        ];
    }

    public function items(string $section): array
    {
        if (isset($this->layout['sections'][$section]['items'])) {
            return $this->layout['sections'][$section]['items'];
        }

        $type = $this->sectionType($section);
        $defaults = $this->itemLists[$type]['defaults'];
        if ($type === 'services') {
            foreach (['parts', 'repair', 'rental'] as $index => $field) {
                $defaults[$index]['title'] = $this->text($section, $field, $defaults[$index]['title']);
                $defaults[$index]['description'] = $this->text($section, $field.'-detail', $defaults[$index]['description']);
            }

            return $defaults;
        }
        if ($type === 'catalog') {
            $defaults = $this->catalogDefaults();
            $defaults[0]['title'] = $this->text($section, 'title', $defaults[0]['title']);
            $defaults[0]['action'] = $this->text($section, 'browse', $defaults[0]['action']);
            $defaults[1]['title'] = $this->text($section, 'promotion-title', $defaults[1]['title']);
            $defaults[1]['action'] = $this->text($section, 'promotion-action', $defaults[1]['action']);
            $defaults[1]['eyebrow'] = $this->text($section, 'promotion-label', $defaults[1]['eyebrow']);
            $defaults[1]['url'] = $this->value($section, 'promotion-url', $defaults[1]['url']);

            return $defaults;
        }

        return array_map(function (array $item, int $index) use ($section): array {
            foreach ($item as $field => $default) {
                $item[$field] = $this->value($section, $field.'-'.($index + 1), $default);
            }

            return $item;
        }, $defaults, array_keys($defaults));
    }

    public function editorItemLists(): array
    {
        $lists = [];
        foreach ($this->itemLists as $section => $definition) {
            $lists[$section] = [
                'label' => $definition['label'],
                'fields' => $definition['fields'],
                'items' => $this->items($section),
                'defaults' => $definition['defaults'],
            ];
            if (isset($definition['options'])) {
                $lists[$section]['options'] = $definition['options'];
            }
            if ($section === 'catalog') {
                $lists[$section]['defaults'] = $this->catalogDefaults();
                $lists[$section]['sources'] = [
                    'browse' => 'Tra cứu phụ tùng',
                    'latest' => 'Sản phẩm mới nhất',
                    'featured' => 'Sản phẩm nổi bật',
                    'promotion' => 'Khuyến mãi',
                    'category' => 'Sản phẩm theo danh mục',
                ];
                $lists[$section]['categories'] = $this->catalogCategories()->mapWithKeys(fn (Category $category): array => [
                    'category-'.$category->id => [
                        'name' => $category->name,
                        'label' => $category->parent ? $category->parent->name.' › '.$category->name : $category->name,
                    ],
                ])->all();
            }
        }

        return $lists;
    }

    public function catalogCategories(): Collection
    {
        return $this->catalogCategories ??= Category::query()->with('parent')->inTreeOrder()->get()
            ->sortBy(fn (Category $category): array => [
                ($category->parent ?? $category)->sort_order, $category->parent_id ?? $category->id,
                $category->parent_id !== null, $category->sort_order, $category->id,
            ]);
    }

    private function catalogDefaults(): array
    {
        $defaults = $this->itemLists['catalog']['defaults'];

        return [...$defaults, ...$this->catalogCategories()->where('show_on_home', true)->take(self::ITEM_LIMIT - count($defaults))
            ->map(fn (Category $category): array => ['source' => 'category-'.$category->id, 'title' => $category->name])->values()->all()];
    }

    public function color(string $section, string $property, ?string $field = null): ?string
    {
        $settings = $this->layout['sections'][$section] ?? [];
        $value = $field === null ? ($settings[$property] ?? null) : ($settings['colors'][$field] ?? null);

        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) ? $value : null;
    }

    public function rules(mixed $order = []): array
    {
        $typesById = array_combine(array_keys($this->sections), array_keys($this->sections));
        foreach (is_array($order) ? array_slice($order, 0, self::SECTION_LIMIT) : [] as $section) {
            if (($type = $this->sectionType($section)) !== null) {
                $typesById[$section] = $type;
            }
        }
        $sections = array_keys($typesById);
        $rules = [
            'layout' => ['required', 'array:order,sections,dock'],
            'layout.order' => ['present', 'array', 'list', 'max:'.self::SECTION_LIMIT],
            'layout.order.*' => ['required', 'string', 'distinct', Rule::in($sections)],
            'layout.sections' => ['present', 'array:'.implode(',', $sections)],
            'layout.dock' => ['sometimes', 'array:side,first,offset'],
            'layout.dock.side' => ['sometimes', Rule::in(['left', 'right'])],
            'layout.dock.first' => ['sometimes', Rule::in(['phone', 'cart'])],
            'layout.dock.offset' => ['sometimes', 'integer', 'min:0', 'max:160'],
        ];

        foreach ($typesById as $section => $type) {
            [, $fields] = $this->sections[$type];
            $path = "layout.sections.{$section}";
            $itemFields = $this->itemLists[$type]['fields'] ?? [];
            $rules[$path] = ['array:background,color,text,colors,data,hidden'.($itemFields ? ',items' : '')];
            $rules["{$path}.hidden"] = ['boolean'];
            $rules["{$path}.background"] = [$this::COLOR];
            $rules["{$path}.color"] = [$this::COLOR];
            $keys = implode(',', array_keys($fields));
            $rules["{$path}.text"] = ['array:'.$keys];
            $rules["{$path}.colors"] = ['array:'.$keys];

            foreach ($fields as $field => $label) {
                $rules["{$path}.text.{$field}"] = ['sometimes', 'required', 'string', 'max:300'];
                $rules["{$path}.colors.{$field}"] = [$this::COLOR];
            }

            $dataFields = $this->dataFields[$type] ?? [];
            $rules["{$path}.data"] = ['array:'.implode(',', array_keys($dataFields))];
            foreach ($dataFields as $field => [, $type]) {
                $rule = match ($type) {
                    'phone' => 'regex:'.self::HOTLINE_PATTERN,
                    'image', 'video' => 'url:https',
                    'url' => 'regex:~^(?:https://[a-z0-9][^\s\\\\]*|/(?![/\\\\])[^\s\\\\]*|#[a-zA-Z][a-zA-Z0-9_-]*)$~iD',
                    default => 'string',
                };
                $rules["{$path}.data.{$field}"] = ['sometimes', 'required', 'string', 'max:'.($type === 'text' ? 500 : 2048), $rule];
            }

            if ($itemFields) {
                $rules["{$path}.items"] = ['array', 'list', 'max:'.self::ITEM_LIMIT];
                $rules["{$path}.items.*"] = ['required', 'array:'.implode(',', array_keys($itemFields))];
                foreach ($itemFields as $field => $definition) {
                    [, $type] = $definition;
                    $rules["{$path}.items.*.{$field}"] = [
                        'bail',
                        ($definition[2] ?? true) ? 'required' : 'nullable',
                        'string',
                        'max:'.($type === 'text' ? 500 : 2048),
                        match ($type) {
                            'service-icon', 'service-link' => Rule::in(array_keys($this->itemLists['services']['options'][$type])),
                            'phone' => 'regex:'.self::HOTLINE_PATTERN,
                            'catalog-source' => 'regex:/^(?:browse|promotion|latest|featured|category-[1-9][0-9]{0,17})$/D',
                            'url' => 'regex:~^(?:https://[a-z0-9][^\s\\\\]*|/(?![/\\\\])[^\s\\\\]*|#[a-zA-Z][a-zA-Z0-9_-]*)$~iD',
                            'image', 'video' => function (string $attribute, string $value, \Closure $fail) use ($type): void {
                                $extension = $type === 'image' ? 'webp|png|jpe?g|avif' : 'mp4|webm';
                                $bundledAsset = preg_match("~^/themes/forklift/[a-z0-9_-]+\.(?:{$extension})$~iD", $value);
                                if (! $bundledAsset && ! (str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL))) {
                                    $fail('URL ảnh hoặc video phải dùng HTTPS hoặc là tệp có sẵn của giao diện.');
                                }
                            },
                            default => 'string',
                        },
                    ];
                }
                if (isset($itemFields['link_type'])) {
                    $rules["{$path}.items.*.url"] = [
                        "required_if:{$path}.items.*.link_type,external,internal", 'nullable', 'string', 'max:2048',
                        function (string $attribute, string $value, \Closure $fail): void {
                            $linkType = request()->input(Str::beforeLast($attribute, '.').'.link_type');
                            $external = str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL);
                            $internal = preg_match('~^(?:/(?![/\\\\])[^\s\\\\]*|#[a-z][a-z0-9_-]*)$~iD', $value);
                            if (preg_match('~[\x00-\x20\\\\]~', $value)
                                || ($linkType === 'external' ? ! $external : ($linkType === 'internal' ? ! $internal : ! ($external || $internal)))) {
                                $fail('Nhập đường dẫn phù hợp với loại liên kết đã chọn.');
                            }
                        },
                    ];
                }
            }
        }

        return $rules;
    }
}
