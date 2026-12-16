<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Support\EditorialHtml;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FillProductDescriptionsSeeder extends Seeder
{
    public function run(EditorialHtml $editorial): void
    {
        $entries = $this->descriptions();

        [$summaries, $details] = DB::transaction(function () use ($editorial, $entries): array {
            $summaries = $details = 0;
            $products = Product::published()->whereIn('slug', array_keys($entries))
                ->orderBy('id')->lockForUpdate()->get();

            foreach ($products as $product) {
                [$summary, $guidance] = $entries[$product->slug];
                if (! $this->hasDescription($product->summary, $product->name)) {
                    $product->summary = $summary;
                    $summaries++;
                }

                $html = $product->description_html;
                $hasEditorialMedia = preg_match('~<(?:img|video)\b~i', $html ?? '') === 1;
                if (! $hasEditorialMedia && ! $this->hasDescription($editorial->text($html), $product->name)) {
                    $product->description_html = $this->hasDescription($product->description, $product->name)
                        ? $editorial->fromPlainTextOrHtml($product->description)
                        : '<h3>Cần đối chiếu trước khi đặt</h3><p>'.e($guidance).'</p>';
                    $details++;
                }

                if ($product->isDirty()) {
                    $product->save();
                }
            }

            return [$summaries, $details];
        });

        $this->command?->info("Đã bổ sung {$summaries} tóm tắt và {$details} nội dung chi tiết.");
    }

    private function hasDescription(?string $description, string $name): bool
    {
        $normalized = Str::of($description ?? '')->squish()->lower()->trim(" .,—–-");
        $normalizedName = Str::of($name)->squish()->lower()->trim(" .,—–-");

        return $normalized->isNotEmpty() && ! $normalized->exactly($normalizedName);
    }

    private function descriptions(): array
    {
        return [
            'dong-co-isuzu-4jg2' => [
                'Cụm động cơ Isuzu mã 4JG2. Dùng mã trên tem máy để tra đúng cụm động cơ hoặc phụ tùng đi kèm.',
                'Gửi ảnh tem động cơ, model xe và ảnh các vị trí lắp. Nếu chỉ cần một chi tiết trong cụm, ghi rõ tên hoặc mã chi tiết đó khi gửi yêu cầu.',
            ],
            'bom-thuy-luc-xe-nang-dien-2-0-tan-den-3-0-tan' => [
                'Bơm thủy lực bánh răng mã CBHZC-F20-A1F1 O11L cho xe nâng điện. Nên đối chiếu mã bơm trước khi chọn.',
                'Gửi ảnh tem bơm, đầu trục, mặt bích và các cổng dầu. Tải trọng xe là một thông tin để tra cứu, còn mã và kiểu lắp giúp xác nhận đúng phụ tùng.',
            ],
            'den-led-phia-sau-xe-nang' => [
                'Đèn LED lắp phía sau xe nâng. Chọn đúng chức năng đèn và kiểu giắc trên xe.',
                'Gửi ảnh mặt đèn, giắc và vị trí bắt ốc. Ghi rõ bạn cần thay đèn hậu hay cụm đèn có chức năng tín hiệu khác, theo loại đèn hiện lắp.',
            ],
            'bo-noi-bo-ly-hop' => [
                'Bộ ly hợp truyền hoặc ngắt lực từ động cơ đến hộp số. Cần đối chiếu theo cụm đang lắp trên xe.',
                'Gửi model xe, mã động cơ hoặc hộp số và ảnh bộ ly hợp cũ. Nêu rõ bạn cần cả bộ hay chỉ một chi tiết để cửa hàng tra đúng phạm vi báo giá.',
            ],
            'bo-dieu-khien-curtis-1230-2402' => [
                'Bộ điều khiển Curtis mã 1230-2402. Dùng mã đầy đủ trên tem để đối chiếu khi thay thế.',
                'Gửi ảnh tem bộ điều khiển và các đầu nối, kèm model xe. Nếu bộ điều khiển đang báo lỗi, ghi lại mã lỗi để kỹ thuật viên có thêm thông tin kiểm tra.',
            ],
            'dong-co-isuzu-c240' => [
                'Cụm động cơ Isuzu mã C240. Cần kiểm tra tem động cơ trên xe trước khi hỏi mua phụ tùng.',
                'Gửi ảnh tem máy và ảnh toàn cụm, kèm model xe. Nếu đang tìm phụ tùng rời, ghi rõ bộ phận cần thay để nhận báo giá đúng chi tiết.',
            ],
            'bom-thuy-luc-xe-nang' => [
                'Bơm cấp dầu cho hệ thống thủy lực xe nâng. Nên chọn theo mã, đầu trục và kiểu lắp của bơm cũ.',
                'Chụp tem bơm, mặt bích, đầu trục và vị trí cổng dầu. Gửi kèm model xe để cửa hàng đối chiếu kích thước lắp và chiều quay theo tài liệu của cụm.',
            ],
            'o-khoa-xe-nang' => [
                'Ổ khóa dùng để đóng hoặc ngắt nguồn điều khiển trên xe nâng. Cần đối chiếu mặt lắp và sơ đồ chân.',
                'Gửi ảnh mặt ổ khóa, giắc phía sau và tem model xe. Cho biết cần cả cụm ổ khóa hay chỉ cần chìa để tránh đặt nhầm.',
            ],
            'timer-hen-gio-bugi-danh-lua' => [
                'Bộ hẹn giờ cho mạch điều khiển bugi. Cần chọn theo mã linh kiện và kiểu đầu nối trên xe.',
                'Gửi ảnh tem timer, giắc dây và model xe. Nếu không đọc được mã, gửi thêm ảnh mặt gắn và thông tin điện ghi trên linh kiện để kỹ thuật viên đối chiếu.',
            ],
            'bom-thuy-luc-xe-nang-dau' => [
                'Bơm thủy lực xe nâng dầu mã SGP1A31.9D2H9-L438T.H. Vui lòng đối chiếu tem bơm cũ trước khi đặt.',
                'Gửi ảnh mã bơm đầy đủ, đầu trục, mặt bích và vị trí các cổng dầu. Nếu bơm đã từng được thay, ưu tiên ảnh bơm đang lắp thay vì chỉ cung cấp model xe.',
            ],
            'bom-nhot-hop-so-bom-dau-hop-so' => [
                'Bơm dầu luân chuyển dầu trong hộp số xe nâng. Cần tra theo mã hộp số và bơm đang lắp.',
                'Gửi ảnh bơm cũ, mã hộp số và model xe. Nếu nhận dạng theo ảnh, cần xem rõ cả mặt lắp và phần dẫn động của bơm.',
            ],
            'cong-tac-toi-lui-can-gat-tien-lui' => [
                'Cần gạt chọn hướng tiến hoặc lùi cho xe nâng. Kiểm tra kiểu gá và giắc kết nối trước khi đặt.',
                'Chụp cần gạt tại vị trí lắp và đầu giắc của cụm cũ. Gửi model xe hoặc mã trên thân công tắc để đối chiếu.',
            ],
            'he-thong-lai-bosch' => [
                'Cụm thuộc hệ thống lái Bosch. Dùng mã trên tem cụm để hỏi đúng phiên bản thay thế.',
                'Gửi ảnh tem Bosch, các vị trí lắp và đầu nối, kèm model xe. Cho biết cần cả cụm hay chỉ chi tiết bên trong.',
            ],
            'quat-lam-mat' => [
                'Quạt hỗ trợ luồng gió qua két làm mát. Cần đối chiếu cánh quạt và kiểu bắt trước khi thay.',
                'Gửi ảnh hai mặt của quạt cũ, phần tâm lắp và tem động cơ. Nếu đo được, gửi đường kính ngoài và khoảng cách giữa các lỗ bắt.',
            ],
            'solenoid-van-dien-tu' => [
                'Van điện từ dùng tín hiệu điện để điều khiển đóng mở. Cần xác nhận mã, điện áp ghi trên tem và kiểu giắc.',
                'Chụp tem cuộn điện, giắc và thân van. Nêu rõ cần thay cả van hay chỉ cuộn điện để cửa hàng báo giá đúng phần.',
            ],
            'hop-dien-xnd' => [
                'Hộp điện XND dùng để tra cứu cụm điều khiển theo mã và đầu nối thực tế trên xe.',
                'Gửi ảnh nhãn hộp, toàn bộ đầu nối và tem xe. Nếu có mã lỗi đang hiển thị, gửi kèm để cửa hàng phân biệt nhu cầu kiểm tra và thay thế.',
            ],
            'dot-di-lai' => [
                'Chi tiết thuộc cụm lái xe nâng. Nên đối chiếu điểm lắp và hình dạng của chi tiết cũ.',
                'Gửi ảnh cả hai đầu liên kết, ảnh vị trí của chi tiết trên cụm lái và model xe. Ghi rõ bên lắp nếu chi tiết có phân biệt trái và phải.',
            ],
            'phu-kien-xe-nang-day-hang-co-ban-basic-pushes-model-tl20j-b11' => [
                'Phụ kiện đẩy hàng cơ bản mã TL20J-B11. Dùng mã này khi hỏi về cấu hình và khả năng lắp trên xe.',
                'Gửi model xe, ảnh bàn nâng và mô tả kiện hàng cần xử lý. Cửa hàng sẽ có cơ sở đối chiếu kiểu gá, kết nối thủy lực và điều kiện sử dụng trước khi báo giá.',
            ],
            'ken-coi-xe-nang' => [
                'Còi phát tín hiệu cảnh báo bằng âm thanh. Cần chọn đúng kiểu giắc, gá lắp và điện áp theo tem.',
                'Gửi ảnh mặt sau còi cũ và phần giắc, kèm ảnh tem có thông tin điện. Cho biết bạn cần thay còi hay phần vỏ bảo vệ.',
            ],
            'nap-chup-ken' => [
                'Nắp chụp bảo vệ cụm kèn. Cần chọn theo hình dạng và điểm giữ của kèn đang dùng.',
                'Gửi ảnh nắp cũ và cụm kèn khi nhìn từ trước và cạnh bên. Nếu còn đo được, bổ sung kích thước mặt nắp và vị trí lẫy hoặc ốc.',
            ],
            'ron-carte' => [
                'Ron các-te làm kín mặt ghép với đáy động cơ. Nên tra theo mã động cơ và hình dáng mặt ghép.',
                'Gửi mã động cơ cùng ảnh ron hoặc mặt ghép của các-te. Ảnh toàn bộ đường viền và vị trí lỗ bắt giúp phân biệt các kiểu ron gần giống nhau.',
            ],
            'cao-su-chan-may' => [
                'Đệm chân máy đỡ cụm động cơ tại vị trí lắp và giảm rung truyền sang khung xe.',
                'Gửi ảnh đệm cũ, ảnh vị trí lắp trên xe và mã động cơ. Nêu rõ vị trí trước, sau, trái hoặc phải nếu xe dùng nhiều kiểu đệm.',
            ],
            'bom-thuy-luc' => [
                'Bơm tuần hoàn dầu trong mạch thủy lực. Cần nhận dạng theo tem và kiểu kết nối trước khi chọn.',
                'Gửi ảnh tem bơm, mặt bích, đầu trục và các cổng dầu. Nếu đang chọn để thay thế, kèm ảnh phần dẫn động và model xe.',
            ],
            'loc-gio-sa-1026' => [
                'Lọc gió mã SA-1026 dùng để tra đúng lõi lọc thay thế theo cụm lọc đang lắp.',
                'Gửi mã trên lõi lọc cũ và ảnh hai đầu lõi. Nếu mã đã mờ, bổ sung ảnh vỏ lọc và thông tin kích thước để cửa hàng đối chiếu.',
            ],
            'loc-nhot-isuzu-o-6737' => [
                'Lọc nhớt mã O-6737 dùng để tra phụ tùng thay thế cho hệ thống dầu động cơ.',
                'Gửi ảnh mã trên lọc cũ và tem động cơ. Nếu không đọc được mã, chụp thêm mặt ren và vị trí gioăng của lọc.',
            ],
            'loc-dau-f-6243' => [
                'Lọc nhiên liệu mã F-6243. Kiểm tra mã đầy đủ và kiểu kết nối trước khi đặt.',
                'Đối chiếu tem lọc cũ, đầu kết nối và model động cơ. Gửi ảnh cụm lọc đang lắp nếu mã in trên lõi đã mờ.',
            ],
            'loc-nhot-hop-so-o-1637' => [
                'Lọc dầu hộp số mã O-1637. Nên kiểm tra mã lọc cùng thông tin hộp số để chọn đúng.',
                'Gửi ảnh mã lọc cũ, tem hộp số và kiểu kết nối. Nếu đã từng đổi hộp số, cung cấp thông tin của cụm đang sử dụng.',
            ],
            'thang-tu-xe-nang' => [
                'Cụm phanh điện từ dùng cho hệ thống hãm của xe nâng. Cần đối chiếu theo mã trên cụm phanh.',
                'Gửi ảnh tem cụm phanh, giắc và mặt lắp, kèm model xe. Việc xác nhận khả năng lắp cần dựa trên thông tin của cụm đang sử dụng.',
            ],
            'nuoc-mat-xe-nang' => [
                'Dung dịch dùng trong hệ thống làm mát động cơ. Chọn theo yêu cầu trong tài liệu của xe.',
                'Gửi tên dung dịch đang dùng, ảnh nhãn bình và yêu cầu của nhà sản xuất. Màu dung dịch riêng lẻ không đủ để xác nhận có thể thay thế hoặc pha chung.',
            ],
            'dau-thang' => [
                'Dầu phanh dùng để truyền lực trong mạch phanh thủy lực. Cần chọn theo loại ghi trong tài liệu xe.',
                'Gửi ảnh nhãn trên nắp bình dầu hoặc trang tài liệu nêu loại dầu được yêu cầu. Cho biết model xe và loại dầu đang sử dụng nếu có.',
            ],
        ];
    }
}
