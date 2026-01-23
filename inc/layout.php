<?php
// inc/layout.php
require_once __DIR__ . '/helpers.php';

function render_header(string $title): void {
  $flash = get_flash();
  ?>
  <!doctype html>
  <html lang="pt-BR">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?></title>
    <link rel="stylesheet" href="assets/style.css">
  </head>
  <body>
    <div class="container">
      <div class="header">
        <div>
          <h1><?= h($title) ?></h1>
          <div class="small">Cadastro de Empenho — PHP/MySQL</div>
        </div>
        <div class="nav">
          <a href="index.php">Buscar</a>
          <a href="empenho.php?novo=1">Cadastrar</a>
          <a href="lista.php">Lista</a>
          <a href="relatorio_entradas.php">Relatório de Entradas</a>
          <a href="valores_liquidados.php">Valores Liquidados</a>
          <a href="fechamento_anual.php">Fechamento Anual</a>
        </div>
      </div>

      <?php if ($flash): ?>
        <div class="flash <?= $flash['type'] === 'ok' ? 'ok' : ($flash['type'] === 'warn' ? 'warn' : 'err') ?>">
          <?= h($flash['message']) ?>
        </div>
      <?php endif; ?>
  <?php
}

function render_footer(): void {
  ?>
    </div>
  </body>
  </html>
  <?php
}
