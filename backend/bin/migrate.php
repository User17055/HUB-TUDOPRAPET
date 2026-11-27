<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/bootstrap.php';
$sql=file_get_contents(dirname(__DIR__).'/database/schema.sql');
if($sql===false)throw new RuntimeException('Schema não encontrado.');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
    if (trim($statement) !== '') Database::connection()->exec($statement);
}
echo "Banco atualizado com sucesso.\n";
