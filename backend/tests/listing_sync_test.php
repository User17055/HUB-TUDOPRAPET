<?php
declare(strict_types=1);

// php backend/tests/listing_sync_test.php [caminho da Integrations.php a validar]
final class HubRepository
{
    public static array $listings = [];
    public static array $settings = [];
    public static function setting(string $key): ?string { return null; }
    public static function setSetting(string $key, string $value): void { self::$settings[$key] = $value; }
    public static function upsertMlListing(array $listing): void { self::$listings[] = $listing; }
}

final class Http
{
    public static array $batches = [];
    public static array $single = [];
    public static string $mode = 'normal';
    public static function request(string $method, string $url, array $options): array
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        if (str_ends_with((string)parse_url($url, PHP_URL_PATH), '/items/search')) {
            $ids = $query['status'] === 'active' ? array_map(static fn($n) => 'MLB'.$n, range(1, 21)) : ['MLB21', 'MLB22'];
            return ['results' => $ids, 'paging' => ['total' => count($ids)]];
        }
        $path=(string)parse_url($url, PHP_URL_PATH);
        if (str_starts_with($path,'/items/')) {
            $id=substr($path,strlen('/items/'));
            self::$single[]=$id;
            if (($query['include_attributes'] ?? null) !== 'all') throw new RuntimeException('A consulta individual precisa preservar os atributos.');
            return self::item($id);
        }
        $ids = explode(',', $query['ids']);
        if (count($ids) > 10) throw new RuntimeException('ResourceDeprecated: lote de atributos completos acima de 10.');
        if (($query['include_attributes'] ?? null) !== 'all') throw new RuntimeException('Os atributos das variações precisam ser preservados.');
        self::$batches[] = $ids;
        if (self::$mode === 'deprecated') throw new RuntimeException('API retornou HTTP 403: {"error":"ResourceDeprecated"}');
        if (self::$mode === 'unauthorized') throw new RuntimeException('API retornou HTTP 403: {"code":"PA_UNAUTHORIZED_RESULT_FROM_POLICIES"}');
        return array_map(static fn($id) => ['code' => 200, 'body' => self::item($id)], $ids);
    }
    private static function item(string $id): array
    {
        return [
            'id' => $id, 'title' => 'Produto '.$id, 'status' => 'active', 'price' => 100, 'available_quantity' => 5,
            'thumbnail' => 'https://http2.mlstatic.com/base.jpg',
            'pictures' => [['id' => 'photo', 'secure_url' => 'https://http2.mlstatic.com/variation.jpg']],
            'variations' => [['id' => 123, 'picture_ids' => ['photo'], 'attributes' => [['id' => 'SELLER_SKU', 'value_name' => 'SKU-'.$id]]]],
        ];
    }
}

require $argv[1] ?? __DIR__.'/../app/Integrations.php';

function ensure(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$count = MercadoLivre::syncListings(1, ['Authorization: Bearer test'], 'seller', true);
ensure($count === 22, 'Todos os anúncios únicos, inclusive o último lote parcial, devem ser sincronizados.');
ensure(array_map('count', Http::$batches) === [10, 10, 2], 'A consulta deve dividir os anúncios em lotes de até 10.');
ensure(count(HubRepository::$listings) === 22, 'Um anúncio repetido entre status não pode gerar duplicação.');
foreach (HubRepository::$listings as $listing) {
    ensure($listing['company_id'] === 1 && $listing['variation_id'] === '123', 'A empresa e a variação devem ser preservadas.');
    ensure($listing['sku'] === 'SKU-'.$listing['item_id'], 'O SKU deve continuar vindo dos atributos da variação.');
    ensure($listing['thumbnail'] === 'https://http2.mlstatic.com/variation.jpg', 'A variação deve manter sua própria foto.');
}
ensure(isset(HubRepository::$settings['ml_listings_synced_at:1']), 'A conclusão precisa registrar a atualização da empresa.');

// Um lote descontinuado deve usar a rota individual suportada, sem perder anúncios ou atributos.
Http::$mode='deprecated'; Http::$batches=[]; HubRepository::$listings=[];
$count=MercadoLivre::syncListings(1, ['Authorization: Bearer test'], 'seller', true);
ensure($count === 22 && count(Http::$single) === 22, 'A consulta individual precisa recuperar todos os anúncios do lote descontinuado.');
ensure(count(array_unique(Http::$single)) === 22, 'Cada anúncio deve ser recuperado uma única vez.');
ensure(HubRepository::$listings[0]['sku'] === 'SKU-MLB1' && HubRepository::$listings[0]['thumbnail'] === 'https://http2.mlstatic.com/variation.jpg', 'A recuperação deve preservar o SKU e a foto da variação.');

// Não repetir consultas individuais diante de uma negativa de autorização.
Http::$mode='unauthorized'; Http::$batches=[]; Http::$single=[];
$denied=false;
try { MercadoLivre::syncListings(1, ['Authorization: Bearer test'], 'seller', true); }
catch (RuntimeException $e) { $denied=str_contains($e->getMessage(),'PA_UNAUTHORIZED_RESULT_FROM_POLICIES'); }
ensure($denied && count(Http::$batches) === 1 && Http::$single === [], 'Uma negativa de autorização deve interromper a sincronização imediatamente.');
echo "listing_sync_test OK\n";
