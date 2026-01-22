<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';

$cfg = require __DIR__ . '/inc/config.php';
$delim = $cfg['csv']['delimiter'] ?? ';';
$bom = (bool)($cfg['csv']['bom_utf8'] ?? true);
$prefix = $cfg['csv']['filename_prefix'] ?? 'empenhos';

$pdo = db();

$f_empenho = trim($_GET['empenho'] ?? '');
$f_ano = trim($_GET['ano_empenho'] ?? '');
$f_fornecedor = trim($_GET['fornecedor'] ?? '');
$f_condicao = trim($_GET['condicao'] ?? '');

$params = [];
$where = [];

if ($f_empenho !== '' && is_positive_int($f_empenho)) {
  $where[] = 'empenho = :empenho';
  $params[':empenho'] = (int)$f_empenho;
}
if ($f_ano !== '' && preg_match('/^\d{4}$/', $f_ano)) {
  $where[] = 'ano_empenho = :ano';
  $params[':ano'] = (int)$f_ano;
}
if ($f_fornecedor !== '') {
  $where[] = 'fornecedor LIKE :fornecedor';
  $params[':fornecedor'] = '%' . $f_fornecedor . '%';
}
if ($f_condicao !== '') {
  $where[] = 'condicao = :condicao';
  $params[':condicao'] = $f_condicao;
}

$sql = 'SELECT * FROM empenhos';
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY ano_empenho DESC, empenho DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$filename = $prefix . '_' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');

if ($bom) {
  echo "\xEF\xBB\xBF"; // BOM UTF-8 para Excel
}

$header = [
  'Empenho','Ano','Fornecedor','Valor Empenhado','Valor Baixa','Saldo de Não Liquidados',
  'Condição','Conta Categoria','Processo Administrativo','Mês Lançamento','Mês Liquidado',
  'Número do Reempenho','Número do Contrato','Observação','Data do Lançamento na Planilha'
];
fputcsv($out, $header, $delim);

while ($r = $stmt->fetch()) {
  $row = [
    $r['empenho'],
    $r['ano_empenho'],
    $r['fornecedor'],
    number_format((float)$r['valores'], 2, ',', '.'),
    number_format((float)$r['valor_baixa'], 2, ',', '.'),
    number_format((float)$r['saldo_de_nao_liquidados'], 2, ',', '.'),
    $r['condicao'],
    $r['conta_categoria'],
    $r['proc_adm'],
    format_month_br($r['data_lancamento']),
    format_month_br($r['data_liquidado']),
    $r['numero_do_reempenho'] ?? '',
    $r['numero_do_contrato'] ?? '',
    $r['obs'] ?? '',
    format_date_br($r['data_do_lancamento_na_planilha']),
  ];
  fputcsv($out, $row, $delim);
}

fclose($out);
exit;
