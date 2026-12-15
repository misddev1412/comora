<?php

namespace App\Storefront;

use Filament\Support\Icons\Heroicon;

final class MenuIcons
{
    public const OPTIONS = [
        'none' => ['Không có biểu tượng', null],
        'menu' => ['Menu', Heroicon::OutlinedBars3],
        'folder' => ['Danh mục', Heroicon::OutlinedFolderOpen],
        'grid' => ['Lưới', Heroicon::OutlinedSquares2x2],
        'gear' => ['Bánh răng', Heroicon::OutlinedCog6Tooth],
        'lift' => ['Xe nâng', null],
        'tool' => ['Dụng cụ', Heroicon::OutlinedWrench],
        'box' => ['Kiện hàng', Heroicon::OutlinedCube],
        'cart' => ['Giỏ hàng', Heroicon::OutlinedShoppingCart],
        'tag' => ['Khuyến mãi', Heroicon::OutlinedTag],
        'card' => ['Thanh toán', Heroicon::OutlinedCreditCard],
        'document' => ['Bài viết', Heroicon::OutlinedDocumentText],
        'phone' => ['Điện thoại', Heroicon::OutlinedPhone],
        'mail' => ['Email', Heroicon::OutlinedEnvelope],
        'pin' => ['Địa chỉ', Heroicon::OutlinedMapPin],
        'home' => ['Trang chủ', Heroicon::OutlinedHome],
        'link' => ['Liên kết', Heroicon::OutlinedLink],
        'arrow' => ['Mũi tên', Heroicon::OutlinedArrowRight],
    ];
}
