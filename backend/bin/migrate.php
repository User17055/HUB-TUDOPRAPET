<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/bootstrap.php';
$sql=file_get_contents(dirname(__DIR__).'/database/schema.sql');
if($sql===false)throw new RuntimeException('Schema não encontrado.');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
    if (trim($statement) !== '') Database::connection()->exec($statement);
}
// Colunas novas em tabelas que já existem: o CREATE TABLE IF NOT EXISTS não mexe em tabela existente.
foreach ([['hub_products', 'monofasico', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER extra_cost'], ['hub_products', 'icms', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER monofasico'], ['ml_listings', 'promotion_json', 'JSON NULL AFTER thumbnail']] as [$table, $column, $definition]) {
    $s = Database::connection()->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $s->execute([$table, $column]);
    if (!(int)$s->fetchColumn()) Database::connection()->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
}
echo "Banco atualizado com sucesso.\n";
