<?php
/**
 * fechamento_anual_pdf.php
 * Gera o fechamento anual em PDF via Dompdf.
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';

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
$ano = (int)($_GET['ano'] ?? date('Y'));
if ($ano < 2000) {
    $ano = (int)date('Y');
}

$cacheEmpenhoAno = [];
function fetch_empenho_ano(PDO $pdo, int $empenho, int $ano, array &$cache): ?int {
    if (isset($cache[$empenho])) {
        return $cache[$empenho];
    }
    $stmt = $pdo->prepare('SELECT ano_empenho FROM empenhos WHERE empenho = ? AND ano_empenho <= ? ORDER BY ano_empenho DESC LIMIT 1');
    $stmt->execute([$empenho, $ano]);
    $value = $stmt->fetchColumn();
    $cache[$empenho] = $value !== false ? (int)$value : null;
    return $cache[$empenho];
}

$mensal = [
    'A' => array_fill(1, 12, 0.0),
    'B' => array_fill(1, 12, 0.0),
    'C' => array_fill(1, 12, 0.0),
    'D' => array_fill(1, 12, 0.0),
    'E' => array_fill(1, 12, 0.0),
    'F' => array_fill(1, 12, 0.0),
    'G' => array_fill(1, 12, 0.0),
    'H' => array_fill(1, 12, 0.0),
    'I' => array_fill(1, 12, 0.0),
];

$stmt = $pdo->prepare('SELECT empenho, valor_do_bem, data, doador, status FROM Cadastro_Bens WHERE YEAR(data) = ?');
$stmt->execute([$ano]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as $row) {
    $data = $row['data'] ?? null;
    if (!$data) {
        continue;
    }
    $mes = (int)date('n', strtotime($data));
    $valor = (float)$row['valor_do_bem'];

    if (strtoupper((string)$row['status']) === 'ESTORNADO') {
        $mensal['D'][$mes] += $valor;
        continue;
    }

    if (!empty($row['doador'])) {
        $mensal['C'][$mes] += $valor;
        continue;
    }

    $empenho = (int)$row['empenho'];
    if ($empenho > 0) {
        $anoEmpenho = fetch_empenho_ano($pdo, $empenho, $ano, $cacheEmpenhoAno);
        if ($anoEmpenho !== null && $anoEmpenho < $ano) {
            $mensal['B'][$mes] += $valor;
        } else {
            $mensal['A'][$mes] += $valor;
        }
    } else {
        $mensal['A'][$mes] += $valor;
    }
}

$stmt = $pdo->prepare("SELECT SUM(saldo_de_nao_liquidados) FROM empenhos WHERE ano_empenho = ? AND condicao LIKE '%PRIORIDADE%'");
$stmt->execute([$ano]);
$prioridadesNaoPagas = (float)($stmt->fetchColumn() ?: 0.0);

$totais = [];
foreach ($mensal as $chave => $valores) {
    $totais[$chave] = array_sum($valores);
}
$totais['H'] = $prioridadesNaoPagas;

$totalAquiscao = $totais['A'] + $totais['B'];
$totalAudesp = $totais['A'] + $totais['B'] + $totais['C'] + $totais['D'] + $totais['E'] + $totais['F'] + $totais['G'] + $totais['H'] - $totais['I'];

$stmtContas = $pdo->prepare('SELECT categoria, SUM(valor_do_bem) AS total_valor FROM Cadastro_Bens WHERE YEAR(data) = ? AND (status IS NULL OR status <> "ESTORNADO") GROUP BY categoria ORDER BY categoria ASC');
$stmtContas->execute([$ano]);
$contas = $stmtContas->fetchAll(PDO::FETCH_ASSOC);

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$agora = new DateTime('now');
$agoraFmt = $agora->format('d/m/Y H:i');

$rowsHtml = '';
for ($mes = 1; $mes <= 12; $mes++) {
    $aqMes = $mensal['A'][$mes] + $mensal['B'][$mes];
    $audespMes = $mensal['A'][$mes] + $mensal['B'][$mes] + $mensal['C'][$mes] + $mensal['D'][$mes] + $mensal['E'][$mes] + $mensal['F'][$mes] + $mensal['G'][$mes] + $mensal['H'][$mes] - $mensal['I'][$mes];

    $rowsHtml .= '<tr>';
    $rowsHtml .= '<td>' . h(sprintf('%02d/%04d', $mes, $ano)) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($mensal['A'][$mes])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($mensal['B'][$mes])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($mensal['C'][$mes])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($mensal['D'][$mes])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($mensal['E'][$mes])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($mensal['F'][$mes])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($mensal['G'][$mes])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($mensal['H'][$mes])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($mensal['I'][$mes])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($aqMes)) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($audespMes)) . '</td>';
    $rowsHtml .= '</tr>';
}

$rowsHtml .= '<tr>';
$rowsHtml .= '<th>Total</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totais['A'])) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totais['B'])) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totais['C'])) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totais['D'])) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totais['E'])) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totais['F'])) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totais['G'])) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totais['H'])) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totais['I'])) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totalAquiscao)) . '</th>';
$rowsHtml .= '<th class="right">R$ ' . h(format_money($totalAudesp)) . '</th>';
$rowsHtml .= '</tr>';

$contasHtml = '';
foreach ($contas as $conta) {
    $contasHtml .= '<tr>';
    $contasHtml .= '<td>' . h((string)($conta['categoria'] ?? '')) . '</td>';
    $contasHtml .= '<td class="right">R$ ' . h(format_money($conta['total_valor'])) . '</td>';
    $contasHtml .= '</tr>';
}
if ($contasHtml === '') {
    $contasHtml = '<tr><td colspan="2">Nenhuma conta encontrada.</td></tr>';
}

$css = <<<CSS
<style>
  @page { margin: 18px; }
  body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 9px; color: #111827; }
  h1 { font-size: 15px; margin: 0 0 6px 0; }
  h2 { font-size: 12px; margin: 16px 0 6px 0; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #e5e7eb; padding: 5px 5px; vertical-align: top; }
  th { background: #f3f4f6; font-weight: 700; }
  .right { text-align: right; }
</style>
CSS;

$html = <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
{$css}
</head>
<body>
  <h1>Fechamento de Exercício {$ano}</h1>
  <div>Gerado em {$agoraFmt}</div>
  <table>
    <thead>
      <tr>
        <th>Mês</th>
        <th>A - Liquidados Finanças</th>
        <th>B - Restos a Pagar</th>
        <th>C - Doações</th>
        <th>D - Estorno Entrada</th>
        <th>E - Estorno Saída</th>
        <th>F - Reclassificação</th>
        <th>G - Outras</th>
        <th>H - Prioridades Não Pagas</th>
        <th>I - Estorno Doação</th>
        <th>Aquisição CECAM</th>
        <th>Total Entrada AUDESP</th>
      </tr>
    </thead>
    <tbody>
      {$rowsHtml}
    </tbody>
  </table>

  <h2>Valores de Incorporação por Conta Contábil</h2>
  <table>
    <thead>
      <tr>
        <th>Conta</th>
        <th>Total</th>
      </tr>
    </thead>
    <tbody>
      {$contasHtml}
    </tbody>
  </table>
</body>
</html>
HTML;

$options = new Options();
$options->set('isRemoteEnabled', true);
$dompdf = new Dompdf($options);
$dompdf->setPaper('A4', 'landscape');
$dompdf->loadHtml($html);
$dompdf->render();
$dompdf->stream('fechamento_anual.pdf', ['Attachment' => true]);
