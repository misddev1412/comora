<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $categories = [];
            foreach ([
                'dong-co' => 'Động cơ xe nâng',
                'thuy-luc' => 'Thủy lực',
                'dien-xe-nang' => 'Điện xe nâng',
                'truyen-dong' => 'Truyền động',
                'bao-tri' => 'Phụ tùng bảo trì',
                'phu-kien-va-lai' => 'Phụ kiện & hệ thống lái',
            ] as $slug => $name) {
                $categories[$slug] = Category::firstOrCreate(['slug' => $slug], [
                    'name' => $name,
                    'show_on_home' => in_array($slug, ['dong-co', 'dien-xe-nang'], true),
                ]);
            }

            $categories['cum-dong-co'] = Category::firstOrCreate(
                ['slug' => 'cum-dong-co'],
                ['name' => 'Cụm động cơ', 'parent_id' => $categories['dong-co']->id],
            );

            foreach ($this->products() as $index => [$image, $name, $slug, $category, $sku, $brand, $price, $description]) {
                Product::firstOrCreate(['slug' => $slug], [
                    'name' => $name,
                    'category_id' => $categories[$category]->id,
                    'brand_id' => $brand === null ? null : Brand::firstOrCreate(['name' => $brand])->id,
                    'sku' => $sku,
                    'price_vnd' => $price,
                    'description' => $description,
                    'image_path' => "/catalog/{$image}.webp",
                    'is_published' => true,
                    'is_featured' => $index < 8,
                ]);
            }
        });

        $this->call(FillProductDescriptionsSeeder::class);
    }

    private function products(): array
    {
        return [
            ['16', 'Động cơ Isuzu 4JG2', 'dong-co-isuzu-4jg2', 'cum-dong-co', '4JG2', 'Isuzu', null, 'Cụm động cơ Isuzu mã 4JG2 dùng để tra cứu phụ tùng động cơ xe nâng. Đối chiếu mã động cơ trên tem trước khi xác nhận báo giá.'],
            ['21', 'Bơm thủy lực xe nâng điện 2.0 tấn đến 3.0 tấn', 'bom-thuy-luc-xe-nang-dien-2-0-tan-den-3-0-tan', 'thuy-luc', null, null, null, 'Bơm thủy lực cho dòng xe nâng điện có tải trọng từ 2 đến 3 tấn. Cần đối chiếu mã bơm và model xe trước khi chọn.'],
            ['3', 'Đèn LED phía sau xe nâng', 'den-led-phia-sau-xe-nang', 'dien-xe-nang', null, null, null, null],
            ['14', 'Bộ nồi (bộ ly hợp)', 'bo-noi-bo-ly-hop', 'truyen-dong', null, null, null, null],
            ['0', 'Bộ điều khiển Curtis 1230-2402', 'bo-dieu-khien-curtis-1230-2402', 'dien-xe-nang', '1230-2402', 'Curtis', null, 'Bộ điều khiển Curtis mang mã 1230-2402. Kiểm tra đúng mã trên bộ điều khiển đang sử dụng trước khi yêu cầu thay thế.'],
            ['17', 'Động cơ Isuzu C240', 'dong-co-isuzu-c240', 'cum-dong-co', 'C240', 'Isuzu', null, 'Cụm động cơ Isuzu mã C240. Gửi ảnh tem động cơ để kỹ thuật viên đối chiếu trước khi thay thế.'],
            ['20', 'Bơm thủy lực xe nâng', 'bom-thuy-luc-xe-nang', 'thuy-luc', null, null, null, null],
            ['1', 'Ổ khóa xe nâng', 'o-khoa-xe-nang', 'dien-xe-nang', null, null, null, null],
            ['19', 'Timer - Hẹn giờ bugi đánh lửa', 'timer-hen-gio-bugi-danh-lua', 'dien-xe-nang', null, null, 300000, null],
            ['22', 'Bơm thủy lực xe nâng dầu', 'bom-thuy-luc-xe-nang-dau', 'thuy-luc', null, null, null, null],
            ['15', 'Bơm nhớt hộp số (bơm dầu hộp số)', 'bom-nhot-hop-so-bom-dau-hop-so', 'truyen-dong', null, null, null, null],
            ['11', 'Công tắc tới lùi (cần gạt tiến lùi)', 'cong-tac-toi-lui-can-gat-tien-lui', 'dien-xe-nang', null, null, null, null],
            ['2', 'Hệ thống lái Bosch', 'he-thong-lai-bosch', 'phu-kien-va-lai', null, 'Bosch', null, null],
            ['13', 'Quạt làm mát', 'quat-lam-mat', 'dong-co', null, null, null, null],
            ['4', 'Solenoid (van điện từ)', 'solenoid-van-dien-tu', 'dien-xe-nang', null, null, null, null],
            ['5', 'Hộp điện XND', 'hop-dien-xnd', 'dien-xe-nang', null, null, null, null],
            ['8', 'Đót dí lái', 'dot-di-lai', 'phu-kien-va-lai', null, null, null, null],
            ['18', 'Phụ kiện xe nâng: Đẩy hàng cơ bản - Basic pushes, Model: TL20J-B11,', 'phu-kien-xe-nang-day-hang-co-ban-basic-pushes-model-tl20j-b11', 'phu-kien-va-lai', 'TL20J-B11', null, 65000000, null],
            ['a18', 'Kèn (còi) xe nâng', 'ken-coi-xe-nang', 'dien-xe-nang', null, null, null, null],
            ['a20', 'Nắp chụp kèn', 'nap-chup-ken', 'dien-xe-nang', null, null, null, null],
            ['a21', 'Ron carte', 'ron-carte', 'dong-co', null, null, null, null],
            ['a22', 'Cao su chân máy', 'cao-su-chan-may', 'dong-co', null, null, null, null],
            ['a26', 'Bơm thủy lực', 'bom-thuy-luc', 'thuy-luc', null, null, null, null],
            ['a32', 'Lọc gió SA-1026', 'loc-gio-sa-1026', 'bao-tri', 'SA-1026', null, 400000, 'Lọc gió mang mã SA-1026. Gửi mã lọc hiện tại hoặc ảnh tem xe để đối chiếu kích thước và độ tương thích.'],
        ];
    }
}
