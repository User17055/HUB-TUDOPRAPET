<?php
declare(strict_types=1);
require_once __DIR__ . '/ListingPhoto.php';
function ensure(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
ensure(ListingPhoto::fromItem(['secure_thumbnail' => '', 'thumbnail' => 'http://http2.mlstatic.com/item.jpg']) === 'https://http2.mlstatic.com/item.jpg', 'Empty secure thumbnail must fall back to HTTPS thumbnail.');
$item = ['thumbnail' => 'https://http2.mlstatic.com/base.jpg', 'pictures' => [
    ['id' => 'A', 'secure_url' => 'https://http2.mlstatic.com/a.jpg'],
    ['id' => 'B', 'secure_url' => 'https://http2.mlstatic.com/b.jpg'],
]];
ensure(ListingPhoto::fromItem($item, ['picture_ids' => ['B']]) === 'https://http2.mlstatic.com/b.jpg', 'A variation must use its own picture.');
ensure(ListingPhoto::fromItem(['pictures' => [['secure_url' => '', 'url' => '//http2.mlstatic.com/first.jpg']]]) === 'https://http2.mlstatic.com/first.jpg', 'Pictures must be used when thumbnails are absent.');
ensure(ListingPhoto::fromItem(['thumbnail' => 'javascript:alert(1)']) === null, 'Non-HTTPS image sources must be rejected.');
ensure(ListingPhoto::fromItem(['thumbnail' => 'https://user:password@example.com/a.jpg']) === null, 'URLs containing credentials must be rejected.');
ensure(ListingPhoto::fromItem([]) === null, 'Do not invent a photo when the API did not return one.');
echo "Listing photo checks passed.\n";
