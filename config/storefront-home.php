<?php

$hero = [
    'title' => 'Tiêu đề',
    'accent' => 'Dòng nhấn',
    'description' => 'Mô tả',
    'browse' => 'Nút xem phụ tùng',
    'contact' => 'Nút liên hệ',
];

$help = ['title' => 'Tiêu đề', 'description' => 'Mô tả', 'action' => 'Nút tư vấn'];
$optional = [
    'text' => ['Văn bản', ['title' => 'Tiêu đề', 'description' => 'Nội dung'], false],
    'image' => ['Ảnh minh họa', ['title' => 'Tiêu đề', 'description' => 'Chú thích'], false],
];
$benefits = ['title' => 'Tiêu đề'];
foreach (['Kinh nghiệm', 'Bàn giao', 'Bảo hành', 'Giá cả', 'Động cơ'] as $index => $label) {
    $benefits['title-'.($index + 1)] = $label.' · Tiêu đề';
    $benefits['description-'.($index + 1)] = $label.' · Mô tả';
}

return [
    'classic' => [
        'hero' => ['Ảnh bìa', $hero],
        'catalog' => ['Phụ tùng nổi bật', ['title' => 'Tiêu đề', 'browse' => 'Liên kết xem tất cả']],
        'help' => ['Tư vấn', $help],
    ] + $optional,
    'forklift' => [
        'hero' => ['Ảnh bìa', $hero + ['label' => 'Nhãn thương hiệu']],
        'phones' => ['Hotline', []],
        'services' => ['Dịch vụ', [
            'parts' => 'Phụ tùng · Tiêu đề', 'parts-detail' => 'Phụ tùng · Mô tả',
            'repair' => 'Bảo trì · Tiêu đề', 'repair-detail' => 'Bảo trì · Mô tả',
            'rental' => 'Cho thuê · Tiêu đề', 'rental-detail' => 'Cho thuê · Mô tả',
        ]],
        'videos' => ['Video', ['title' => 'Tiêu đề']],
        'catalog' => ['Danh mục phụ tùng', [
            'title' => 'Tiêu đề', 'browse' => 'Nút xem tất cả',
            'promotion-label' => 'Khuyến mãi · Nhãn', 'promotion-title' => 'Khuyến mãi · Tiêu đề',
            'promotion-action' => 'Nút khuyến mãi',
        ]],
        'help' => ['Tư vấn chọn phụ tùng', $help + ['label' => 'Nhãn']],
        'news' => ['Tin tức', ['title' => 'Tiêu đề', 'browse' => 'Liên kết tất cả bài viết']],
        'brands' => ['Đối tác thương hiệu', ['title' => 'Tiêu đề']],
        'benefits' => ['Lợi thế', $benefits],
        'reviews' => ['Nhận xét', ['title' => 'Tiêu đề', 'note' => 'Ghi chú']],
        'contact' => ['Liên hệ', [
            'title' => 'Tiêu đề', 'advisors' => 'Tiêu đề tư vấn', 'description' => 'Mô tả',
            'office' => 'Tên văn phòng', 'address' => 'Địa chỉ văn phòng', 'form' => 'Tiêu đề biểu mẫu',
        ]],
        'traffic' => ['Thống kê truy cập', ['title' => 'Tiêu đề']],
    ] + $optional,
];
