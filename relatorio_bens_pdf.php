<?php
/**
 * relatorio_bens_pdf.php
 * Gera um relatorio em PDF (Cadastro_Bens) via Dompdf.
 *
 * Requisitos:
 *   composer require dompdf/dompdf
 *
 * Uso (exemplos):
 *   relatorio_bens_pdf.php
 *   relatorio_bens_pdf.php?filtro=2838&filtro_tipo=sequencia
 *   relatorio_bens_pdf.php?filtro=Saude&filtro_tipo=secretaria&tipo=completo
 */

declare(strict_types=1);

// Base do seu sistema (reaproveita o mesmo padrao dos demais arquivos)
require_once __DIR__ . '/inc/db.php';

// Dompdf (via Composer)
$autoload = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload)) {
  header('Content-Type: text/plain; charset=UTF-8');
  echo "Dependencia ausente: vendor/autoload.php\n";
  echo "Instale o Dompdf no diretorio do projeto:\n\n";
  echo "  composer require dompdf/dompdf\n\n";
  echo "Depois recarregue esta pagina.\n";
  exit;
}
require_once $autoload;

use Dompdf\Dompdf;
use Dompdf\Options;

$pdo = db();

// =============================
// Entrada (filtros)
// =============================
$filtro = trim((string)($_GET['filtro'] ?? ''));
$filtroTipo = (string)($_GET['filtro_tipo'] ?? 'sequencia'); // sequencia|equipamento|categoria|secretaria|empenho|processo
$tipo = (string)($_GET['tipo'] ?? 'resumo'); // resumo|completo

$limite = (int)($_GET['limite'] ?? 5000);
if ($limite < 1) $limite = 1;
if ($limite > 20000) $limite = 20000;

// Campos existentes (na ordem que voce informou)
$ALL_COLS = [
  'sequencia','equipamento_material','empenho','data_nf','cecam','n_nota','valor_do_bem','pasta','data','categoria','secretaria','doador',
  'local','condicao','obs','data_lancamento','data_liquidado','data_recebimento_nota','data_planilha','item','reempenho','status',
  'fotos','inicio_patrimoniamento','fim_patrimoniamento','data_arquivamento','obs_pastas','caixa_arquivo','numero_processo'
];

// Conjunto de colunas default (mais legivel no PDF)
$DEFAULT_COLS = [
  'sequencia','equipamento_material','empenho','categoria','secretaria','n_nota','data_nf','valor_do_bem','pasta','cecam','condicao','numero_processo'
];

$cols = ($tipo === 'completo') ? $ALL_COLS : $DEFAULT_COLS;

$where = '1=1';
$params = [];

if ($filtro !== '') {
  $like = '%' . $filtro . '%';
  switch ($filtroTipo) {
    case 'equipamento':
      $where = 'equipamento_material LIKE :f';
      $params[':f'] = $like;
      break;
    case 'categoria':
      $where = 'categoria LIKE :f';
      $params[':f'] = $like;
      break;
    case 'secretaria':
      $where = 'secretaria LIKE :f';
      $params[':f'] = $like;
      break;
    case 'empenho':
      $where = 'CAST(empenho AS CHAR) LIKE :f';
      $params[':f'] = $like;
      break;
    case 'processo':
      $where = 'numero_processo LIKE :f';
      $params[':f'] = $like;
      break;
    default:
      $where = 'CAST(sequencia AS CHAR) LIKE :f';
      $params[':f'] = $like;
      $filtroTipo = 'sequencia';
  }
}

// Monta SELECT com colunas explicitas (evita problemas de ordem e facilita manutencao)
$selectColsSql = implode(', ', array_map(fn($c) => "`$c`", $cols));
$sql = "SELECT $selectColsSql FROM Cadastro_Bens WHERE $where ORDER BY sequencia DESC LIMIT $limite";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v, PDO::PARAM_STR);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Totalizadores basicos
$totalRegistros = count($rows);
$totalValor = 0.0;
foreach ($rows as $r) {
  if (isset($r['valor_do_bem']) && $r['valor_do_bem'] !== '' && $r['valor_do_bem'] !== null && is_numeric($r['valor_do_bem'])) {
    $totalValor += (float)$r['valor_do_bem'];
  }
}

// =============================
// Helpers de formatacao
// =============================
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function fmt_money($v): string {
  if ($v === null || $v === '') return '';
  if (!is_numeric($v)) return h($v);
  return 'R$ ' . number_format((float)$v, 2, ',', '.');
}

function fmt_date($v): string {
  if ($v === null || $v === '') return '';
  $s = (string)$v;
  // Aceita YYYY-MM-DD ou YYYY-MM-DD HH:MM:SS
  if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
    return $m[3] . '/' . $m[2] . '/' . $m[1];
  }
  // Aceita MM/YYYY (caso algum campo guarde assim)
  if (preg_match('/^(\d{2})\/(\d{4})$/', $s, $m)) {
    return $m[1] . '/' . $m[2];
  }
  return h($s);
}

function fmt_cell(string $col, $val): string {
  $dateCols = [
    'data_nf','data','data_lancamento','data_liquidado','data_recebimento_nota','data_planilha','inicio_patrimoniamento','fim_patrimoniamento','data_arquivamento'
  ];
  if ($col === 'valor_do_bem') return fmt_money($val);
  if (in_array($col, $dateCols, true)) return fmt_date($val);
  return h($val);
}

// =============================
// HTML do relatorio
// =============================
$agora = new DateTime('now');
$agoraFmt = $agora->format('d/m/Y H:i');

$filtroDescr = ($filtro !== '') ? ("Filtro: " . strtoupper($filtroTipo) . " = " . $filtro) : 'Sem filtro';

$orientation = ($tipo === 'completo') ? 'landscape' : 'portrait';

$css = <<<CSS
<style>
  @page { margin: 18px 18px 22px 18px; }
  body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 10px; color: #111827; }
  .header { margin-bottom: 10px; }
  .title { font-size: 16px; font-weight: 700; margin: 0; }
  .meta { margin-top: 4px; color: #374151; }
  .summary { margin: 10px 0 12px 0; padding: 10px; border: 1px solid #e5e7eb; border-radius: 6px; }
  .summary .row { margin: 2px 0; }

  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #e5e7eb; padding: 6px 6px; vertical-align: top; }
  th { background: #f3f4f6; font-weight: 700; font-size: 9px; }
  td { font-size: 9px; }

  .nowrap { white-space: nowrap; }
  .right { text-align: right; }
  .small { font-size: 9px; color: #6b7280; }
</style>
CSS;

$thead = '<tr>';
foreach ($cols as $c) {
  $thead .= '<th class="nowrap">' . h($c) . '</th>';
}
$thead .= '</tr>';

$tbody = '';
foreach ($rows as $r) {
  $tbody .= '<tr>';
  foreach ($cols as $c) {
    $val = $r[$c] ?? '';
    $classes = [];
    if ($c === 'valor_do_bem') $classes[] = 'right';
    if (in_array($c, ['sequencia','empenho','pasta','n_nota','cecam','item','reempenho'], true)) $classes[] = 'nowrap';
    $classAttr = $classes ? ' class="' . implode(' ', $classes) . '"' : '';
    $tbody .= '<td' . $classAttr . '>' . fmt_cell($c, $val) . '</td>';
  }
  $tbody .= '</tr>';
}

$totalValorFmt = 'R$ ' . number_format($totalValor, 2, ',', '.');

$html = <<<HTML
<!doctype html>
<html lang="pt-br">
<head>
  <meta charset="utf-8" />
  $css
</head>
<body>
  <div class="header">
    <p class="title">Relatorio de Bens Patrimoniais</p>
    <div class="meta">
      <div class="row">Gerado em: <strong>{$agoraFmt}</strong></div>
      <div class="row">{$filtroDescr}</div>
      <div class="row small">Tipo: {$tipo} | Limite: {$limite} | Orientacao: {$orientation}</div>
    </div>
  </div>

  <div class="summary">
    <div class="row"><strong>Total de registros:</strong> {$totalRegistros}</div>
    <div class="row"><strong>Soma (valor_do_bem):</strong> {$totalValorFmt}</div>
  </div>

  <table>
    <thead>
      {$thead}
    </thead>
    <tbody>
      {$tbody}
    </tbody>
  </table>
</body>
</html>
HTML;

// =============================
// Render PDF
// =============================
$options = new Options();
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->setPaper('A4', $orientation);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->render();

$filename = 'relatorio_bens_' . date('Ymd_His') . '.pdf';
$dompdf->stream($filename, ['Attachment' => true]);
exit;
