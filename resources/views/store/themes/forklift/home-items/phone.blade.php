<a @if (filled($item['number'] ?? null)) href="tel:{{ preg_replace('/[^+0-9]/', '', $item['number']) }}" @endif data-item-phone>
    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 2h3l2 6-3 2q2 5 7 7l2-3 6 2v3q0 4-6 2Q5 18 2 7q-1-5 3-5Z"/></svg>
    @if ($footerPhones ?? false)
        <strong data-item-text="name">{{ $item['name'] ?? '' }}</strong>
        <span data-item-text="number">{{ $item['number'] ?? '' }}</span>
    @else
        <div><small data-item-text="name">{{ $item['name'] ?? '' }}</small><span data-item-text="number">{{ $item['number'] ?? '' }}</span></div>
    @endif
</a>
