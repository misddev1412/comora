<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\StorefrontMenu;
use App\Storefront\StorefrontMenus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RestoreDemoCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $engine = $this->category('Động cơ xe nâng', 'dong-co');
            $steering = $this->category('Phụ kiện & hệ thống lái', 'phu-kien-va-lai');
            $electrical = $this->category('Điện xe nâng', 'dien-xe-nang');
            $maintenance = $this->category('Phụ tùng bảo trì', 'bao-tri');
            $hydraulics = $this->category('Thủy lực', 'thuy-luc');

            $engineItems = [$this->link($this->category('Cụm động cơ', 'cum-dong-co', $engine))];
            foreach ([
                'Bộ đầu xy-lanh', 'Nắp đầu xy-lanh', 'Van', 'Van mở', 'Trục cam', 'Bơm phun',
                'Khoang bánh răng định giờ', 'Khối xy-lanh', 'Lớp lót xy-lanh', 'Thanh nối', 'Trục khuỷu',
                'Ống thông hơi', 'Máng dầu', 'Bơm dầu', 'Cảm biến nhiệt độ nước', 'Bánh đà',
                'Động cơ khởi động xe nâng', 'Máy phát điện forklift', 'Các bộ phận động cơ khác',
            ] as $name) {
                $engineItems[] = $this->link($this->category($name, Str::slug($name), $engine));
            }
            $engineItems[] = $this->link($engine);

            $maintenanceLinks = $maintenance->children()->inTreeOrder()->get()
                ->reject(fn (Category $category): bool => $category->slug === 'lam-mat' || ! $category->show_in_sidebar)
                ->map(fn (Category $category): array => $this->link($category))->values()->all();

            $sidebar = [
                $this->link($engine) + ['children' => $engineItems],
                $this->link($this->category('Làm mát', 'lam-mat', $maintenance), 'Hệ thống làm mát động cơ'),
                $this->link($this->category('Mâm bánh xe', 'mam-banh-xe', $steering)),
                $this->link($this->category('Phanh xe nâng', 'phanh-xe-nang')),
                $this->link($hydraulics, 'Truyền động thủy lực'),
                $this->link($this->category('Truyền động', 'truyen-dong'), 'Hộp số cơ khí'),
                $this->link($steering, 'Trục lái xe nâng'),
                $this->link($hydraulics, 'Các thành phần thủy lực'),
                $this->link($electrical, 'Bộ phận điện'),
                $this->link($this->category('Bộ phận điều khiển điện tử', 'bo-phan-dieu-khien-dien-tu', $electrical)),
                $this->link($this->category('Cần cẩu nâng', 'can-cau-nang')),
                $this->link($maintenance) + ['children' => $maintenanceLinks],
                $this->link($this->category('Bộ phận thân xe nâng', 'bo-phan-than-xe-nang')),
                $this->link($this->category('Phụ tùng khác', 'phu-tung-khac'), 'Bộ phận xe nâng chưa phân loại'),
                $this->link($this->category('Xe nâng pallet điện', 'xe-nang-pallet-dien')),
                ['label' => 'Khuyến mãi sản phẩm hot', 'link_type' => 'external', 'url' => 'https://phutungxenangvn.net/products?filter=sale'],
                ['label' => 'Phụ tùng cho xe nâng MGA', 'link_type' => 'external', 'url' => 'https://phutungxenangvn.net/collections/bespoke'],
                ['label' => 'Tất cả các bộ phận xe nâng thương hiệu', 'link_type' => 'external', 'url' => 'https://phutungxenangvn.net/san-pham'],
            ];

            $menu = StorefrontMenu::firstOrCreate(['theme' => 'forklift'], ['items' => []]);
            $menu = StorefrontMenu::whereKey($menu->getKey())->lockForUpdate()->firstOrFail();
            $items = StorefrontMenus::withDirectory($menu->items ?? []);
            if (! array_key_exists('children', $items['header'][0])) {
                $items['header'][0]['children'] = $sidebar;
            }
            if ($items !== $menu->items) {
                $menu->update(['items' => $items]);
            }
        });
    }

    private function category(string $name, string $slug, ?Category $parent = null): Category
    {
        return Category::firstOrCreate(['slug' => $slug], [
            'name' => $name,
            'parent_id' => $parent?->id,
            'sort_order' => (int) Category::where('parent_id', $parent?->id)->max('sort_order') + 1,
            'show_on_home' => in_array($slug, ['dong-co', 'dien-xe-nang'], true),
        ]);
    }

    private function link(Category $category, ?string $label = null): array
    {
        return ['label' => $label ?? $category->name, 'link_type' => 'category', 'target_id' => $category->id];
    }
}
