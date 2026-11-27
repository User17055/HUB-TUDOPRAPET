<?php
declare(strict_types=1);

final class ListingPhoto
{
    public static function fromItem(array $item, array $variation = []): ?string
    {
        $pictures = $item['pictures'] ?? [];
        foreach ($variation['picture_ids'] ?? [] as $id) {
            foreach ($pictures as $picture) {
                if (($picture['id'] ?? '') !== $id) continue;
                foreach (['secure_url', 'url'] as $key) {
                    if ($url = self::url($picture[$key] ?? null)) return $url;
                }
            }
        }
        foreach (['secure_thumbnail', 'thumbnail'] as $key) {
            if ($url = self::url($item[$key] ?? null)) return $url;
        }
        foreach ($pictures as $picture) {
            foreach (['secure_url', 'url'] as $key) {
                if ($url = self::url($picture[$key] ?? null)) return $url;
            }
        }
        return null;
    }

    private static function url(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') return null;
        $value = trim($value);
        if (str_starts_with($value, '//')) $value = 'https:' . $value;
        if (str_starts_with($value, 'http://')) $value = 'https://' . substr($value, 7);
        if (!filter_var($value, FILTER_VALIDATE_URL) || parse_url($value, PHP_URL_SCHEME) !== 'https') return null;
        if (parse_url($value, PHP_URL_USER) !== null || parse_url($value, PHP_URL_PASS) !== null) return null;
        return $value;
    }
}
