<?php

use App\Media\ImageSize;

$hero = [
    'image' => ['Ảnh bìa · Máy tính', 'image', ImageSize::HERO],
    'image-mobile' => ['Ảnh bìa · Điện thoại', 'image', ImageSize::MOBILE_HERO],
    'browse-url' => ['Liên kết xem phụ tùng', 'url'],
    'contact-url' => ['Liên kết tư vấn', 'url'],
];
for ($slide = 2; $slide <= 6; $slide++) {
    $hero["image-{$slide}"] = ["Ảnh bìa {$slide} · Máy tính", 'image', ImageSize::HERO];
    $hero["image-mobile-{$slide}"] = ["Ảnh bìa {$slide} · Điện thoại", 'image', ImageSize::MOBILE_HERO];
}
$image = ['image' => ['Ảnh minh họa', 'image', ImageSize::PHOTO], 'alt' => ['Mô tả ảnh', 'text']];

$phones = [];
for ($index = 1; $index <= 4; $index++) {
    $phones["name-{$index}"] = ["Tên tư vấn viên {$index}", 'text'];
    $phones["number-{$index}"] = ["Số điện thoại {$index}", 'phone'];
}

$videos = $reviews = $brands = [];
for ($index = 1; $index <= 3; $index++) {
    $videos["title-{$index}"] = ["Video {$index} · Tiêu đề", 'text'];
    $videos["description-{$index}"] = ["Video {$index} · Mô tả", 'text'];
    $videos["cover-{$index}"] = ["Video {$index} · Ảnh bìa", 'image', ImageSize::WIDE];
    $videos["source-{$index}"] = ["Video {$index} · URL tệp video", 'video'];
    $reviews["name-{$index}"] = ["Đánh giá {$index} · Tên", 'text'];
    $reviews["job-{$index}"] = ["Đánh giá {$index} · Nghề nghiệp", 'text'];
    $reviews["quote-{$index}"] = ["Đánh giá {$index} · Nhận xét", 'text'];
    $reviews["image-{$index}"] = ["Đánh giá {$index} · Ảnh", 'image', ImageSize::SQUARE];
}
for ($index = 1; $index <= 18; $index++) {
    $brands["name-{$index}"] = ["Đối tác {$index} · Tên", 'text'];
    $brands["image-{$index}"] = ["Đối tác {$index} · Logo", 'image', ImageSize::LOGO];
}

return [
    'classic' => [
        'image' => $image,
        'hero' => $hero,
        'catalog' => ['browse-url' => ['Liên kết xem tất cả', 'url']],
        'help' => ['action-url' => ['Liên kết gửi yêu cầu', 'url']],
    ],
    'forklift' => [
        'image' => $image,
        'hero' => $hero,
        'phones' => $phones,
        'videos' => $videos,
        'catalog' => ['promotion-url' => ['Liên kết khuyến mãi', 'url']],
        'news' => ['browse-url' => ['Liên kết tất cả bài viết', 'url']],
        'brands' => $brands,
        'reviews' => $reviews,
    ],
];
