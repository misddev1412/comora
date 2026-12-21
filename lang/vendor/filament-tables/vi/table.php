<?php

// Keys missing from Filament's bundled Vietnamese translation; the rest of the file comes from the package.

return [
    'column_manager' => [
        'position' => 'Vị trí :position trên :count.',
        'position_in_group' => 'Vị trí :position trên :count trong :group.',
        'reordered' => 'Đã chuyển :column tới vị trí :position trên :count.',
        'reordered_deferred' => 'Đã chuyển :column tới vị trí :position trên :count. Áp dụng cột để lưu thay đổi.',
        'reordered_in_group' => 'Đã chuyển :column tới vị trí :position trên :count trong :group.',
        'reordered_in_group_deferred' => 'Đã chuyển :column tới vị trí :position trên :count trong :group. Áp dụng cột để lưu thay đổi.',
        'actions' => [
            'move_up' => [
                'label' => 'Chuyển :column lên',
            ],
            'move_down' => [
                'label' => 'Chuyển :column xuống',
            ],
            'reorder' => [
                'label' => 'Sắp xếp cột',
            ],
        ],
    ],
    'columns' => [
        'editable' => [
            'saving' => 'Đang lưu thay đổi...',
            'saved' => 'Đã lưu thay đổi.',
            'failure' => 'Chưa xác nhận được việc lưu. Hãy tải lại trang trước khi thử lại.',
            'unavailable' => 'Mục này không còn sửa được.',
        ],
        'icon' => [
            'boolean' => [
                'true' => 'Có',
                'false' => 'Không',
            ],
        ],
        'select' => [
            'loading_message' => 'Đang tải...',
            'no_options_message' => 'Không có lựa chọn nào.',
            'no_search_results_message' => 'Không có lựa chọn nào khớp với tìm kiếm.',
            'placeholder' => 'Chọn một lựa chọn',
            'searching_message' => 'Đang tìm...',
            'search_prompt' => 'Nhập để tìm kiếm',
        ],
    ],
    'actions' => [
        'reorder_record' => [
            'label' => 'Sắp xếp mục :key',
        ],
        'move_record_up' => [
            'label' => 'Chuyển :label lên',
        ],
        'move_record_down' => [
            'label' => 'Chuyển :label xuống',
        ],
        'toggle_record_content' => [
            'label' => 'Mở rộng/thu gọn mục :key',
        ],
    ],
    'loading' => 'Đang tải...',
    'reordering' => [
        'position' => ':label, vị trí :position trên :count.',
        'moved' => 'Đã chuyển :label tới vị trí :position trên :count.',
    ],
    'result_count' => '{0} Không có kết quả|{1} :count kết quả|[2,*] :count kết quả',
];
