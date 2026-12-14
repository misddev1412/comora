<aside id="{{ isset($section) ? $homeLayout->elementId($section, 'sidebar') : 'sidebar' }}" data-home-element="sidebar">
<h2 data-i="menu">Danh mục</h2>
<div id="{{ isset($section) ? $homeLayout->elementId($section, 'tree') : 'tree' }}" data-home-element="tree">
@if (array_key_exists('sidebar', $storeMenus))
    @foreach ($storeMenus['sidebar'] as $item)
        @if (!empty($item['children']))
            <details>
                <summary>{{ $item['label'] }}</summary>
                <a href="{{ $item['url'] }}">Xem tất cả <span aria-hidden="true">↗</span></a>
                @foreach ($item['children'] as $child)
                    <a href="{{ $child['url'] }}">{{ $child['label'] }}<span aria-hidden="true">↗</span></a>
                @endforeach
            </details>
        @else
            <a href="{{ $item['url'] }}">{{ $item['label'] }}<span aria-hidden="true">↗</span></a>
        @endif
    @endforeach
@else
<details>
<summary>Động Cơ Xe Nâng</summary>
@if (request()->routeIs('home'))
    <button onclick="selectCat(1, this)">Xem tất cả động cơ</button>
@else
    <a href="{{ $categoryUrls['dong-co'] ?? route('products.index') }}">Xem tất cả động cơ<span>›</span></a>
@endif
<a href="{{ $categoryUrls['cum-dong-co'] ?? 'https://phutungxenangvn.net/categories/b8918706-c62c-4913-8d3e-295e44eb6f4c' }}">Cụm Động Cơ<span>↗</span>
</a>
@include('store.themes.forklift.sidebar-link', ['label' => 'Bộ Đầu Xy- Lanh', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Nắp Đầu Xy-Lanh', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Van', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Van Mở', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Trục Cam', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Bơm Phun', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Khoang Bánh Răng Đinh Giờ', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Khối Xy-Lanh', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Lớp lót  Xy-lanh', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Thanh Nối', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Trục Khuỷu', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Ống Thông Hơi', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Máng Dầu', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Bơm Dầu', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Cảm Biến Nhiệt Độ Nước', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Bánh Đà', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Động Cơ Khởi Động Xe Nâng', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Máy Phát Điện Forklift', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Các Bộ Phận Động Cơ Khác', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Động Cơ Xe Nâng', 'slug' => 'dong-co'])
</details>
@include('store.themes.forklift.sidebar-link', ['label' => 'Hệ Thống Làm Mát Động Cơ', 'slug' => 'lam-mat'])
@include('store.themes.forklift.sidebar-link', ['label' => 'Mâm Bánh Xe', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Phanh Xe Nâng', 'slug' => 'phanh-xe-nang'])
@include('store.themes.forklift.sidebar-link', ['label' => 'Truyền Động Thủy Lực', 'slug' => 'thuy-luc'])
@include('store.themes.forklift.sidebar-link', ['label' => 'Hộp Số Cơ Khí', 'slug' => 'truyen-dong'])
@include('store.themes.forklift.sidebar-link', ['label' => 'Trục Lái Xe Nâng', 'slug' => 'phu-kien-va-lai'])
<a href="{{ $categoryUrls['thuy-luc'] ?? 'https://phutungxenangvn.net/categories/350c2275-b6e8-4c28-861a-a072e711c421' }}">Các Thành Phần Thủy Lực<span>↗</span>
</a>
<a href="{{ $categoryUrls['dien-xe-nang'] ?? 'https://phutungxenangvn.net/categories/22ad99c9-e9e6-4b2e-9aaa-d624fbd5bdda' }}">Bộ Phận Điện<span>↗</span>
</a>
<a href="https://phutungxenangvn.net/categories/503f3d24-1fb4-46ee-9d5e-2e41d5b1e1ed">Bộ Phận Điều Khiển Điện Tử<span>↗</span>
</a>
@include('store.themes.forklift.sidebar-link', ['label' => 'Cần Cẩu Nâng', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Phụ Tùng Bảo Trì', 'slug' => 'bao-tri'])
@include('store.themes.forklift.sidebar-link', ['label' => 'Bộ Phận Thân Xe Nâng', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Bộ Phận Xe Nâng Chưa Phân Loại', 'slug' => null])
@include('store.themes.forklift.sidebar-link', ['label' => 'Xe Nâng Pallet Điện', 'slug' => null])
<a href="https://phutungxenangvn.net/products?filter=sale">Khuyến Mãi Sản Phẩm Hot<span>↗</span>
</a>
<a href="https://phutungxenangvn.net/collections/bespoke">Phụ Tùng Cho Xe Nâng MGA<span>↗</span>
</a>
<a href="https://phutungxenangvn.net/san-pham">Tất Cả Các Bộ Phận Xe Nâng Thương Hiệu<span>↗</span>
</a>
@endif
</div>
</aside>
