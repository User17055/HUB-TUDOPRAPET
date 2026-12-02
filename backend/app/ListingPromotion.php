<?php
declare(strict_types=1);

/** Promoção em andamento de um anúncio do ML. Cálculo puro (sem banco): backend/tests/promotions_test.php. */
final class ListingPromotion
{
    /**
     * @param array $salePrice resposta de /items/{id}/sale_price: regular_amount só vem quando há desconto
     * @param list<array> $offers resposta de /seller-promotions/items/{id}: traz também as convidadas (candidate) e as futuras (pending)
     * @return array{price:?float,regular_price:?float,discount:?float,campaigns:list<array{type:string,name:?string,ends_at:?string}>}|null null = sem promoção em andamento
     */
    public static function fromApi(array $salePrice, array $offers): ?array
    {
        $price = is_numeric($salePrice['amount'] ?? null) ? (float)$salePrice['amount'] : 0.0;
        $regular = is_numeric($salePrice['regular_amount'] ?? null) ? (float)$salePrice['regular_amount'] : 0.0;
        $discounted = $price > 0 && $regular > $price;
        $campaigns = [];
        foreach ($offers as $o) {
            if (!is_array($o) || ($o['status'] ?? '') !== 'started') continue;
            $ends = is_string($o['finish_date'] ?? null) ? strtotime($o['finish_date']) : false;
            $name = trim((string)($o['name'] ?? ''));
            $campaigns[] = ['type' => (string)($o['type'] ?? ''), 'name' => $name !== '' ? mb_substr($name, 0, 150) : null, 'ends_at' => $ends ? date('Y-m-d H:i:s', $ends) : null];
        }
        if (!$discounted && !$campaigns) return null;
        return ['price' => $discounted ? round($price, 2) : null, 'regular_price' => $discounted ? round($regular, 2) : null,
            'discount' => $discounted ? round((1 - $price / $regular) * 100, 1) : null, 'campaigns' => $campaigns];
    }

    /** Promoção gravada que ainda vale agora: campanha vencida sai, mesmo antes da próxima consulta ao ML. */
    public static function current(?string $json, int $now): ?array
    {
        $promo = $json === null ? null : json_decode($json, true);
        if (!is_array($promo)) return null;
        $running = array_values(array_filter($promo['campaigns'] ?? [], static fn($c) => empty($c['ends_at']) || strtotime($c['ends_at']) > $now));
        if (!$running && !empty($promo['campaigns'])) return null;
        return ['campaigns' => $running] + $promo;
    }
}
