<?php

return [
    'forklift' => [
        'phones' => [
            'label' => 'Tư vấn viên',
            'fields' => ['name' => ['Tên tư vấn viên', 'text'], 'number' => ['Số điện thoại', 'phone']],
            'defaults' => [
                ['name' => 'Mr An', 'number' => '0938 302 308'],
                ['name' => 'Thùy Dung', 'number' => '0918 865 060'],
                ['name' => 'Quỳnh Trâm', 'number' => '0931 531 326'],
                ['name' => 'Trà My', 'number' => '0937 808 302'],
            ],
        ],
        'videos' => [
            'label' => 'Video',
            'fields' => [
                'title' => ['Tiêu đề', 'text'], 'description' => ['Mô tả', 'text', false],
                'cover' => ['Ảnh bìa', 'image'], 'source' => ['URL tệp video', 'video'],
            ],
            'defaults' => array_map(
                fn ($item) => array_combine(['title', 'description', 'cover', 'source'], $item),
                [
                    ['Động cơ Isuzu & bơm thủy lực', 'Xem hai dòng động cơ Isuzu C240, 4JG2 và các mẫu bơm thủy lực cho xe nâng điện, xe nâng dầu.', '/themes/forklift/17.webp', '/themes/forklift/engine.mp4'],
                    ['Phụ tùng điện xe nâng', 'Nhận diện bộ điều khiển Curtis, ổ khóa, van điện từ và cụm đèn sau xe nâng.', '/themes/forklift/3.webp', '/themes/forklift/electric.mp4'],
                    ['Phụ tùng bảo dưỡng xe nâng', 'Xem hình dáng lọc gió, ron carte, cao su chân máy và các chi tiết phục vụ bảo dưỡng xe nâng.', '/themes/forklift/a32.webp', '/themes/forklift/maintenance.mp4'],
                ],
            ),
        ],
        'brands' => [
            'label' => 'Logo đối tác',
            'fields' => ['name' => ['Tên đối tác', 'text'], 'image' => ['Logo', 'image']],
            'defaults' => array_map(
                fn ($item) => array_combine(['name', 'image'], $item),
                [
                    ['Piaggio', '/themes/forklift/a36.webp'],
                    ['Coca-Cola', '/themes/forklift/a37.webp'],
                    ['Number 1', '/themes/forklift/a38.webp'],
                    ['Samsung', '/themes/forklift/a39.webp'],
                    ['Suzuki', '/themes/forklift/a40.webp'],
                    ['Vietnam Airlines', '/themes/forklift/a41.webp'],
                    ['Unilever', '/themes/forklift/a42.webp'],
                    ['Tavico', '/themes/forklift/a43.webp'],
                    ['MM Mega Market', '/themes/forklift/a44.webp'],
                    ['Honda', '/themes/forklift/a45.webp'],
                    ['La Vie', '/themes/forklift/a46.webp'],
                    ['Pepsi', '/themes/forklift/a47.webp'],
                    ['Mỹ Hảo', '/themes/forklift/a48.webp'],
                    ['Yamaha', '/themes/forklift/a49.webp'],
                    ['VPPA', '/themes/forklift/a50.webp'],
                    ['Vinamilk', '/themes/forklift/a51.webp'],
                    ['Heineken', '/themes/forklift/a52.webp'],
                    ['ACB', '/themes/forklift/a53.webp'],
                ],
            ),
        ],
        'reviews' => [
            'label' => 'Đánh giá',
            'fields' => [
                'name' => ['Tên', 'text'], 'job' => ['Nghề nghiệp', 'text', false],
                'quote' => ['Nhận xét', 'text'], 'image' => ['Ảnh', 'image'],
            ],
            'defaults' => array_map(
                fn ($item) => array_combine(['name', 'job', 'quote', 'image'], $item),
                [
                    ['Nguyễn Minh Tuấn', 'Kỹ sư xây dựng', 'Ở công trường, hai chiếc xe cùng tải trọng vẫn có thể dùng lọc gió khác nhau. Tôi gửi ảnh tem máy để bên MGA đối chiếu trước khi đặt.', '/themes/forklift/review-1.webp'],
                    ['Trần Quốc Hùng', 'Đốc công nhà máy', 'Tôi thường tranh thủ lúc giao ca để kiểm tra xe. Có sẵn số của từng bạn tư vấn, tôi gọi lại đúng người đã xem mã phụ tùng lần trước.', '/themes/forklift/review-2.webp'],
                    ['Lê Hoàng Nam', 'Giám đốc doanh nghiệp', 'Đội kho của tôi dùng nhiều dòng xe. Gom các phụ tùng cần mua vào một danh sách giúp tôi dễ kiểm tra số lượng trước khi xin báo giá.', '/themes/forklift/review-3.webp'],
                ],
            ),
        ],
    ],
];
