<?php
// inc/config.php
return [
  'db' => [
    'host' => '127.0.0.1',   // ou 'localhost' dependendo do servidor
    'port' => 3306,
    'name' => 'geral',
    'user' => 'empenho_app',
    'pass' => 'SENHA_FORTE_AQUI',
    'charset' => 'utf8mb4',
  ],

  'ano_atual_especial' => 2026,

  'csv' => [
    'delimiter' => ';',
    'bom_utf8' => true,
    'filename_prefix' => 'empenhos',
  ],
];

