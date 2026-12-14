<div class="grid">
    @forelse ($products as $item)
        <x-store.product-card :product="$item" :home-preview="$homePreview ?? false" />
    @empty
        <p class="empty">Chưa tìm thấy phụ tùng. <a href="{{ route('quote.show') }}#yeu-cau">Gửi yêu cầu tư vấn</a></p>
    @endforelse
</div>
