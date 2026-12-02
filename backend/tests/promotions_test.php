<?php
declare(strict_types=1);

// php backend/tests/promotions_test.php [caminho da Integrations.php a validar]
final class HubRepository
{
    public static array $saved = [];
    public static array $settings = [];
    public static function setting(string $key): ?string { return self::$settings[$key] ?? null; }
    public static function setSetting(string $key, string $value): void { self::$settings[$key] = $value; }
    public static function activeListingIds(int $company): array { return ['MLB1', 'MLB2', 'MLB3', 'MLB4']; }
    public static function saveListingPromotion(int $company, string $id, ?array $promotion): void { self::$saved[$id] = $promotion; }
}

final class Http
{
    public static string $mode = 'normal';
    public static int $offerCalls = 0;
    public static function request(string $method, string $url, array $options): array
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        if (self::$mode === 'down') throw new RuntimeException('API retornou HTTP 403: PA_UNAUTHORIZED_RESULT_FROM_POLICIES');
        if (str_ends_with($path, '/sale_price')) {
            $id = explode('/', $path)[2];
            if ($id === 'MLB4') throw new RuntimeException('API retornou HTTP 500: falha');
            return $id === 'MLB2' ? ['amount' => 69.9, 'regular_amount' => null] : ['amount' => 34.99, 'regular_amount' => 76.99];
        }
        self::$offerCalls++;
        if (self::$mode === 'forbidden') throw new RuntimeException('API retornou HTTP 403: sem permissão');
        // Sobrecarga passageira do ML: a primeira consulta falha e a repetição responde.
        if (self::$mode === 'busy' && self::$offerCalls === 1) throw new RuntimeException('API retornou HTTP 409: "internal capacity constraints"');
        return [
            ['type' => 'LIGHTNING', 'status' => 'candidate', 'price' => 35.88, 'original_price' => 76.99],
            ['type' => 'LIGHTNING', 'status' => 'pending', 'price' => 30.79, 'original_price' => 59.9],
            ['type' => 'PRICE_DISCOUNT', 'status' => str_ends_with($path, 'MLB2') ? 'candidate' : 'started', 'price' => 34.99, 'original_price' => 76.99, 'finish_date' => '2026-12-04T23:59:59', 'name' => ''],
        ];
    }
}

date_default_timezone_set('America/Sao_Paulo');
require $argv[1] ?? __DIR__ . '/../app/Integrations.php';

function ensure(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$run = static function (string $mode): int { Http::$mode = $mode; Http::$offerCalls = 0; HubRepository::$saved = []; HubRepository::$settings = []; return MercadoLivre::syncPromotions(1, ['Authorization: Bearer test']); };

ensure($run('normal') === 3, 'A falha de um anúncio não pode interromper os outros.');
$promo = HubRepository::$saved['MLB1'];
ensure($promo['price'] === 34.99 && $promo['regular_price'] === 76.99 && $promo['discount'] === 54.6, 'O desconto vem do preço de venda e do preço original.');
ensure($promo['campaigns'] === [['type' => 'PRICE_DISCOUNT', 'name' => null, 'ends_at' => '2026-12-04 23:59:59']], 'Só a promoção iniciada conta: convidada e agendada ficam de fora.');
ensure(array_key_exists('MLB2', HubRepository::$saved) && HubRepository::$saved['MLB2'] === null, 'Anúncio sem desconto e sem promoção iniciada limpa a promoção gravada.');
ensure(!array_key_exists('MLB4', HubRepository::$saved), 'Anúncio que falhou mantém a promoção que já estava gravada.');
ensure(isset(HubRepository::$settings['ml_promos_synced_at:1']), 'A conclusão precisa registrar a atualização da empresa.');
ensure(MercadoLivre::syncPromotions(1, ['Authorization: Bearer test']) === 0, 'Dentro de uma hora não consulta de novo.');

$run('busy');
ensure(count(HubRepository::$saved['MLB1']['campaigns']) === 1, 'A sobrecarga passageira deve ser repetida.');
$run('forbidden');
ensure(Http::$offerCalls === 1 && HubRepository::$saved['MLB3']['discount'] === 54.6, 'Sem permissão de campanhas, o desconto vem só do preço e a consulta não se repete.');
$failed = false;
try { $run('down'); } catch (RuntimeException) { $failed = true; }
ensure($failed && !isset(HubRepository::$settings['ml_promos_synced_at:1']), 'Sem acesso, a sincronização falha e não finge que consultou.');

$json = json_encode($promo); $end = strtotime('2026-12-04 23:59:59');
ensure(ListingPromotion::current($json, $end - 1)['discount'] === 54.6, 'Promoção dentro do prazo aparece.');
ensure(ListingPromotion::current($json, $end + 1) === null, 'Promoção vencida some antes da próxima consulta.');
ensure(ListingPromotion::current(null, $end) === null, 'Sem promoção gravada.');
ensure(ListingPromotion::fromApi(['amount' => 50, 'regular_amount' => null], [['type' => 'VOLUME', 'status' => 'started', 'name' => 'Leve 3 pague 2']])['price'] === null, 'Desconto por quantidade não muda o preço, mas conta como promoção.');
echo "promotions_test OK\n";
