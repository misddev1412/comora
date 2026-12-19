<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Chỉnh sửa trang chủ</title>
    @include('filament.partials.theme', ['includePanel' => false])
    <link rel="stylesheet" href="{{ asset('storefront-editor/editor.css') }}?v={{ sha1_file(public_path('storefront-editor/editor.css')) }}">
    <script src="{{ asset('storefront-editor/media-picker.js') }}?v={{ sha1_file(public_path('storefront-editor/media-picker.js')) }}" defer></script>
    <script src="{{ asset('storefront-editor/editor.js') }}?v={{ sha1_file(public_path('storefront-editor/editor.js')) }}" defer></script>
</head>
<body data-publish-url="{{ route('admin.storefront-live.publish', absolute: false) }}">
    <header class="toolbar">
        <div class="toolbar-heading">
            <a href="{{ $backUrl }}">← Giao diện cửa hàng</a>
            <div><h1>Chỉnh sửa trang chủ</h1><span>{{ $themeLabel }}</span></div>
        </div>
        <div class="viewports" role="group" aria-label="Kích thước bản xem trước">
            <button type="button" data-viewport="desktop" aria-pressed="true">Máy tính</button>
            <button type="button" data-viewport="mobile" aria-pressed="false">Điện thoại</button>
        </div>
        <div class="toolbar-actions">
            <button type="button" id="undo" disabled title="Hoàn tác bước trước">↶ Hoàn tác</button>
            <button type="button" id="redo" disabled title="Làm lại bước vừa hoàn tác">↷ Làm lại</button>
            <button type="button" id="discard" disabled>Bỏ bản nháp</button>
            <button type="button" id="publish" class="primary" disabled>Xuất bản trang chủ</button>
        </div>
    </header>

    <div class="workspace" id="editor-workspace" data-panel="preview">
        <div class="editor-panel-tabs" role="group" aria-label="Bảng công cụ">
            <button type="button" data-editor-panel="preview" aria-controls="stage" aria-pressed="true">Xem trước</button>
            <button type="button" data-editor-panel="layers" aria-controls="editor-layers" aria-pressed="false">Danh sách khối</button>
            <button type="button" data-editor-panel="inspector" aria-controls="inspector" aria-pressed="false" disabled>Thuộc tính</button>
        </div>
        <aside id="controls" aria-label="Điều khiển giao diện">
            <div class="editor-layer-panel" id="editor-layers">
            @if ($theme === 'forklift')
                <section class="records" id="dock-controls">
                    <h2>Hotline và nút nổi</h2>
                    <div class="record-actions">
                        <button type="button" id="edit-hotlines" disabled>Sửa số điện thoại trong nội dung</button>
                        <a href="{{ \App\Filament\Pages\StorefrontContacts::getUrl(panel: 'admin') }}">Sửa đầu trang và thông tin chân trang</a>
                    </div>
                    <div class="dock-fields">
                        <label for="dock-side">Cạnh màn hình</label>
                        <select id="dock-side"><option value="right">Bên phải</option><option value="left">Bên trái</option></select>
                        <label for="dock-first">Nút ở trên</label>
                        <select id="dock-first"><option value="cart">Giỏ hàng</option><option value="phone">Điện thoại</option></select>
                        <label for="dock-offset">Nâng khỏi đáy</label>
                        <input id="dock-offset" type="number" min="0" max="160" step="1" aria-label="Nâng khỏi đáy, pixel">
                    </div>
                </section>
            @endif
            <section class="layers">
                <div class="section-heading">
                    <h2>Các khối trang chủ</h2>
                    <button type="button" id="add-section" disabled>+ Thêm khối</button>
                </div>
                <p>Dùng ↑ ↓ để chuyển từng vị trí hoặc kéo tay nắm ⠿.</p>
                <ol id="section-list" aria-label="Thứ tự các khối"></ol>
                <p id="empty-sections" hidden>Trang chủ chưa có khối nào.</p>
            </section>
            <section class="records">
                <h2>Dữ liệu cửa hàng</h2>
                <div class="record-actions">
                    <button type="button" data-record-type="products">Sản phẩm</button>
                    <button type="button" data-record-type="categories">Danh mục</button>
                    <button type="button" data-record-type="articles">Bài viết</button>
                </div>
                <p class="record-note">Lưu dữ liệu áp dụng ngay. Thay đổi bố cục cần xuất bản trang chủ.</p>
            </section>
            </div>
            <section class="inspector" id="inspector" hidden>
                <h2 id="section-title"></h2>
                <div class="section-actions">
                    <button type="button" id="toggle-section">Ẩn khối</button>
                    <button type="button" id="duplicate-section">Nhân bản</button>
                    <button type="button" id="remove-section">Xóa khối</button>
                </div>
                <section id="item-controls" hidden>
                    <div class="item-heading">
                        <h3 id="item-heading">Các mục trong khối</h3>
                        <button type="button" id="add-item">+ Thêm mục</button>
                    </div>
                    <ol id="item-list" aria-labelledby="item-heading"></ol>
                    <p id="empty-items" hidden>Khối này chưa có mục nào.</p>
                </section>
                <div class="color-row"><label for="background">Màu nền khối</label><input id="background" type="color"><button type="button" data-reset="background">Mặc định</button></div>
                <div class="color-row"><label for="color">Màu chữ của khối</label><input id="color" type="color"><button type="button" data-reset="color">Mặc định</button></div>
                <div id="text-controls" hidden>
                    <label class="field-label" for="field">Văn bản</label>
                    <select id="field"><option value="">Chọn trên bản xem trước</option></select>
                    <div class="color-row"><label for="field-color">Màu chữ riêng</label><input id="field-color" type="color"><button type="button" data-reset="field-color">Mặc định</button></div>
                    <button type="button" id="reset-text">Dùng nội dung mặc định</button>
                </div>
                <div id="data-controls" hidden>
                    <label class="field-label" for="data-field">Dữ liệu của khối</label>
                    <select id="data-field"></select>
                    <label class="field-label" id="data-label" for="data-value"></label>
                    <div class="media-field">
                        <input id="data-value" type="text">
                        <button type="button" id="pick-data-link" hidden>Chọn đích liên kết</button>
                        <button type="button" id="pick-data-media" hidden>Chọn ảnh</button>
                    </div>
                    <div id="data-image-preview"></div>
                    <button type="button" id="reset-data">Dùng dữ liệu mặc định</button>
                </div>
            </section>
        </aside>
        <main class="stage" id="stage" data-viewport="desktop">
            <iframe title="Bản xem trước trang chủ" src="{{ route('admin.storefront-live.preview', absolute: false) }}" id="preview"></iframe>
        </main>
    </div>

    <dialog id="section-dialog" aria-labelledby="section-dialog-title">
        <form id="section-form">
            <h2 id="section-dialog-title">Thêm khối trang chủ</h2>
            <label for="section-type">Loại khối</label>
            <select id="section-type" required></select>
            <div class="item-form-actions">
                <button type="button" id="cancel-section">Hủy</button>
                <button type="submit" class="primary">Thêm vào bản nháp</button>
            </div>
        </form>
    </dialog>

    <template id="image-preview-template">
        <figure class="editor-image-preview" hidden>
            <button type="button" data-media-preview hidden>
                <img alt="" decoding="async" referrerpolicy="no-referrer">
            </button>
            <div class="editor-image-placeholder">
                <x-filament::icon icon="heroicon-o-photo" aria-hidden="true" />
                <span></span>
            </div>
            <p role="status" hidden>Không tải được ảnh xem trước.</p>
        </figure>
    </template>

    <dialog id="item-dialog" aria-labelledby="item-dialog-title">
        <form id="item-form">
            <h2 id="item-dialog-title"></h2>
            <div id="item-fields"></div>
            <div class="item-form-actions">
                <button type="button" id="cancel-item">Hủy</button>
                <button type="submit" class="primary">Áp dụng vào bản nháp</button>
            </div>
        </form>
    </dialog>

    <dialog id="media-picker" aria-labelledby="media-title">
        <div class="media-heading">
            <h2 id="media-title"></h2>
            <button type="button" id="close-media" aria-label="Đóng thư viện media">Đóng ×</button>
        </div>
        <div class="media-toolbar">
            <input type="search" id="media-search" aria-label="Tìm theo tên tệp" placeholder="Tìm theo tên tệp">
            <button type="button" id="upload-media">Tải lên</button>
            <input type="file" id="media-upload-file" hidden>
        </div>
        <p id="media-status" role="status" aria-live="polite"></p>
        <p id="media-upload-note"></p>
        <div id="media-results">
            <video id="media-video-preview" hidden controls playsinline preload="metadata"></video>
            <ul id="media-grid" aria-label="Tệp trong thư viện"></ul>
        </div>
        <div class="media-pagination">
            <button type="button" id="media-previous">Trang trước</button>
            <span id="media-page"></span>
            <button type="button" id="media-next">Trang sau</button>
        </div>
    </dialog>

    <dialog id="category-picker" aria-labelledby="category-picker-title">
        <div class="media-heading">
            <h2 id="category-picker-title">Chọn danh mục</h2>
            <form method="dialog"><button type="submit">Đóng</button></form>
        </div>
        <div id="link-types" role="group" aria-label="Loại đích liên kết" hidden>
            <button type="button" data-link-type="category">Danh mục</button>
            <button type="button" data-link-type="product">Sản phẩm</button>
            <button type="button" data-link-type="article">Bài viết</button>
            <button type="button" data-link-type="page">Trang / mục trang chủ</button>
            <button type="button" data-link-type="external">Liên kết ngoài</button>
        </div>
        <form id="external-link-form" hidden>
            <label class="field-label" for="external-link-url">URL HTTPS</label>
            <input type="url" id="external-link-url" required maxlength="2048" placeholder="https://example.com">
            <button type="submit">Dùng liên kết</button>
        </form>
        <label class="field-label" id="link-search-label" for="category-search">Tìm danh mục</label>
        <input id="category-search" type="search" maxlength="100" placeholder="Tên hoặc slug">
        <p id="category-status" role="status"></p>
        <ul id="category-results" aria-label="Kết quả tìm kiếm"></ul>
        <div class="media-pagination" id="category-pagination">
            <button type="button" id="category-previous">Trang trước</button>
            <span id="category-page"></span>
            <button type="button" id="category-next">Trang sau</button>
        </div>
    </dialog>

    @if ($home->itemLists)
        <template id="item-template-phones">@include('store.themes.forklift.home-items.phone', ['item' => []])</template>
        <template id="item-template-videos">@include('store.themes.forklift.home-items.video', ['item' => []])</template>
        <template id="item-template-brands">@include('store.themes.forklift.home-items.brand', ['item' => []])</template>
        <template id="item-template-reviews">@include('store.themes.forklift.home-items.review', ['item' => []])</template>
        <template id="item-template-services">@include('store.themes.forklift.home-items.service', ['item' => []])</template>
    @endif

    <dialog id="record-dialog" aria-labelledby="record-title">
        <div class="record-heading">
            <strong id="record-title"></strong>
            <span class="record-note">Lưu trong cửa sổ này áp dụng ngay.</span>
            <form method="dialog"><button type="submit" aria-label="Đóng trình sửa dữ liệu">Đóng ×</button></form>
        </div>
        <iframe title="Trình quản trị dữ liệu" id="record-frame"></iframe>
    </dialog>

    <footer class="status">
        <span id="status" role="status" aria-live="polite">Đang tải bản xem trước…</span>
        <a href="{{ config('app.storefront_url') }}" target="_blank" rel="noopener">Mở cửa hàng ↗</a>
    </footer>

    <script>
        window.homeEditor = {{ Illuminate\Support\Js::from([
            'theme' => $theme,
            'sections' => $home->sections,
            'sectionLimit' => App\Storefront\HomeLayout::SECTION_LIMIT,
            'layout' => $home->layout,
            'revision' => $home->revision,
            'dataFields' => $home->dataFields,
            'itemLists' => $home->editorItemLists(),
            'itemLimit' => App\Storefront\HomeLayout::ITEM_LIMIT,
            'menuUrl' => \App\Filament\Pages\ManageStorefrontMenus::getUrl(isAbsolute: false, panel: 'admin'),
            'categoryUrl' => route('admin.storefront-live.categories', absolute: false),
            'linkTargetsUrl' => route('admin.storefront-live.link-targets', ['type' => 'product'], absolute: false),
            'draftOwner' => auth()->id(),
            'dockDefaults' => App\Storefront\HomeLayout::DOCK_DEFAULTS,
            'media' => [
                'uploadEnabled' => App\Media\MediaStorage::enabled(),
                'image' => [
                    'url' => route('admin.storefront-live.media.index', ['type' => 'image'], absolute: false),
                    'accept' => array_keys(App\Media\MediaStorage::EXTENSIONS),
                    'maxSize' => App\Media\MediaStorage::MAX_KILOBYTES * 1024,
                ],
                'video' => [
                    'url' => route('admin.storefront-live.media.index', ['type' => 'video'], absolute: false),
                    'accept' => array_keys(App\Media\MediaStorage::VIDEO_EXTENSIONS),
                    'maxSize' => App\Media\MediaStorage::MAX_VIDEO_KILOBYTES * 1024,
                ],
            ],
            'resources' => [
                'products' => ['Sản phẩm', route('filament.admin.resources.products.index', absolute: false)],
                'categories' => ['Danh mục', route('filament.admin.resources.categories.index', absolute: false)],
                'articles' => ['Bài viết', route('filament.admin.resources.articles.index', absolute: false)],
            ],
        ]) }};
    </script>
</body>
</html>
