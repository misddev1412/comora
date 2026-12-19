<ul class="contact-preview-phones">
    @forelse ($phones as $phone)
        <li><strong>{{ $phone['number'] }}</strong><span>{{ $phone['name'] }}</span></li>
    @empty
        <li class="contact-preview-muted">Chưa có số điện thoại</li>
    @endforelse
</ul>
