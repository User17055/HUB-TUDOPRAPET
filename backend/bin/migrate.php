<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/bootstrap.php';
$sql=file_get_contents(dirname(__DIR__).'/database/schema.sql');
if($sql===false)throw new RuntimeException('Schema não encontrado.');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
    if (trim($statement) !== '') Database::connection()->exec($statement);
}
// Colunas novas em tabelas que já existem: o CREATE TABLE IF NOT EXISTS não mexe em tabela existente.
foreach ([['hub_products', 'monofasico', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER extra_cost'], ['hub_products', 'icms', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER monofasico'], ['ml_listings', 'promotion_json', 'JSON NULL AFTER thumbnail'], ['ml_listings', 'full_alert', 'INT UNSIGNED NULL AFTER product_id'], ['ml_listings', 'full_alerted_at', 'DATETIME NULL AFTER full_alert'], ['ml_listings', 'category_id', 'VARCHAR(40) NULL AFTER listing_type'], ['ml_shipments', 'status', 'VARCHAR(30) NULL AFTER buyer_cost'], ['ml_shipments', 'estimated_delivery', 'DATE NULL AFTER status']] as [$table, $column, $definition]) {
    $s = Database::connection()->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $s->execute([$table, $column]);
    if (!(int)$s->fetchColumn()) Database::connection()->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
}
// O mesmo SKU pode existir em empresas diferentes (04/12/2026): o índice único passa a ser por empresa.
$s = Database::connection()->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hub_products' AND INDEX_NAME='uq_hub_products_sku'");
if ((int)$s->fetchColumn()) Database::connection()->exec('ALTER TABLE hub_products DROP INDEX uq_hub_products_sku, ADD UNIQUE KEY uq_hub_products_company_sku (company_id, sku)');
echo "Banco atualizado com sucesso.\n";
