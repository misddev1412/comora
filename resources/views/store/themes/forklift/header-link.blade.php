<a href="{{ $item['url'] }}" @if (filled($item['icon'] ?? null)) data-i="{{ $item['icon'] }}" @endif>{{ $item['label'] }}</a>
