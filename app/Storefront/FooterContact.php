<?php

namespace App\Storefront;

class FooterContact
{
    public const MAP_LINK_PATTERN = '~^https://(?:(?:www\.)?google\.com/maps(?:[/?][^\s]*)?|maps\.app\.goo\.gl/[A-Za-z0-9_-]+(?:\?[^\s]*)?)$~iD';

    public const MAP_EMBED_PATTERN = '~^https://(?:www\.)?google\.com/maps/embed(?:/v1/[a-z]+)?\?[^\s]+$~iD';

    public const DEFAULTS = [
        'company_name' => 'CÔNG TY TNHH MÁY CÔNG NGHIỆP MGA',
        'tax_code' => '0319335970',
        'address' => 'Số 55 đường Phạm Văn Ngôn, Khu tái định cư 1,89ha, Khu phố 7, Phường An Khánh, Thành phố Hồ Chí Minh, Việt Nam',
        'office_address' => '37/6 Khu Phố Tây, Phường Vĩnh Phú, Thị Xã Thuận An, Tỉnh Bình Dương',
        'email' => null,
        'show_map' => true,
        'map_url' => 'https://www.google.com/maps?cid=14620157058838828649',
        'map_embed_url' => 'https://www.google.com/maps/embed?pb=!1m14!1m8!1m3!1d15672.548681720584!2d106.699738!3d10.87717!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31752643a6346cdb%3A0xcae53b6254821669!2sXE%20N%C3%82NG%20MGA!5e0!3m2!1sen!2sus!4v1742381573206!5m2!1sen!2sus',
    ];

    public static function settings(HomeLayout $layout): array
    {
        return array_replace(self::DEFAULTS, $layout->layout['footer_details'] ?? []);
    }

    public static function forView(HomeLayout $layout): array
    {
        return self::withMapUrls(self::settings($layout));
    }

    public static function withMapUrls(array $details): array
    {
        $address = $details['office_address'] ?: $details['address'];

        $link = self::mapUrl($details['map_url'], self::MAP_LINK_PATTERN);
        $embed = self::mapUrl($details['map_embed_url'], self::MAP_EMBED_PATTERN);

        $details['map_url'] = $details['show_map']
            ? ($link ?? (filled($address) ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address) : null))
            : null;
        $details['map_embed_url'] = $details['show_map']
            ? ($embed ?? (filled($address) ? 'https://www.google.com/maps?q='.rawurlencode($address).'&output=embed' : null))
            : null;

        return $details;
    }

    private static function mapUrl(mixed $url, string $pattern): ?string
    {
        return is_string($url) && preg_match($pattern, $url) ? $url : null;
    }
}
