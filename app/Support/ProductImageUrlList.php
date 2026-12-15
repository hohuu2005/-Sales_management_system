<?php

namespace App\Support;

class ProductImageUrlList
{
    public const MAX_URLS = 5;

    /**
     * @return array<int, string>
     */
    public static function parse(?string $input): array
    {
        if ($input === null || trim($input) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $input)),
            static fn (string $url): bool => $url !== '',
        ));
    }

    public static function validationError(?string $input): ?string
    {
        $urls = self::parse($input);

        if (count($urls) > self::MAX_URLS) {
            return 'Mỗi sản phẩm được nhập tối đa 5 URL ảnh.';
        }

        foreach ($urls as $url) {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

            if (! filter_var($url, FILTER_VALIDATE_URL) || ! in_array($scheme, ['http', 'https'], true)) {
                return 'Mỗi URL ảnh phải là địa chỉ HTTP hoặc HTTPS hợp lệ.';
            }
        }

        return null;
    }
}
