<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h3>Diagnóstico Cadastro Empenho</h3>";

echo "PHP: " . phpversion() . "<br>";
echo "PDO: " . (class_exists('PDO') ? "OK" : "FALTA") . "<br>";
echo "Drivers PDO: " . implode(", ", PDO::getAvailableDrivers()) . "<br><br>";

$arquivos = [
  "inc/config.php",
  "inc/db.php",
  "inc/helpers.php",
  "inc/layout.php",
  "inc/categories.php",
  "inc/business.php",
  "assets/style.css",
];

foreach ($arquivos as $f) {
  echo $f . ": " . (file_exists(__DIR__ . "/" . $f) ? "OK" : "FALTA") . "<br>";
}

echo "<br><h4>Teste de conexão com o banco</h4>";
require_once __DIR__ . "/inc/db.php";

try {
  $pdo = db();
  echo "Conexão MySQL: OK<br>";

  $r = $pdo->query("SHOW TABLES LIKE 'empenhos'")->fetch();
  echo "Tabela empenhos: " . ($r ? "OK" : "NÃO ENCONTRADA") . "<br>";

} catch (Throwable $e) {
  echo "<pre>ERRO: " . $e->getMessage() . "</pre>";
}
