<?php
/**
 * relatorio_entradas_pdf.php
 * Gera o Relatório de Entradas em PDF via Dompdf.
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

$filtroFornecedor = trim((string)($_GET['fornecedor'] ?? ''));
$filtroCategoria = trim((string)($_GET['categoria'] ?? ''));
$filtroSecretaria = trim((string)($_GET['secretaria'] ?? ''));
$dataInicioInput = trim((string)($_GET['data_inicio'] ?? ''));
$dataFimInput = trim((string)($_GET['data_fim'] ?? ''));
$limite = (int)($_GET['limite'] ?? 1000);
if ($limite < 1) {
    $limite = 1;
}
if ($limite > 20000) {
    $limite = 20000;
}

$dataInicio = $dataInicioInput !== '' ? parse_month_to_date($dataInicioInput) : null;
$dataFim = $dataFimInput !== '' ? parse_month_to_date($dataFimInput) : null;

$conditions = [];
$params = [];

if ($filtroFornecedor !== '') {
    $conditions[] = 'e.fornecedor LIKE :fornecedor';
    $params[':fornecedor'] = '%' . $filtroFornecedor . '%';
}
if ($filtroCategoria !== '') {
    $conditions[] = 'b.categoria LIKE :categoria';
    $params[':categoria'] = '%' . $filtroCategoria . '%';
}
if ($filtroSecretaria !== '') {
    $conditions[] = 'b.secretaria LIKE :secretaria';
    $params[':secretaria'] = '%' . $filtroSecretaria . '%';
}
if ($dataInicio) {
    $conditions[] = 'COALESCE(b.data_recebimento_nota, b.data_nf, b.data) >= :data_inicio';
    $params[':data_inicio'] = $dataInicio;
}
if ($dataFim) {
    $conditions[] = 'COALESCE(b.data_recebimento_nota, b.data_nf, b.data) <= :data_fim';
    $params[':data_fim'] = $dataFim;
}

$whereSql = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';

$sql = <<<SQL
    SELECT
        b.pasta,
        MAX(b.categoria) AS categoria,
        COUNT(*) AS quantidade,
        COUNT(DISTINCT b.equipamento_material) AS equipamentos_distintos,
        MIN(b.equipamento_material) AS equipamento_exemplo,
        MAX(b.secretaria) AS secretaria,
        MAX(b.n_nota) AS n_nota,
        AVG(b.valor_do_bem) AS valor_unitario,
        SUM(b.valor_do_bem) AS valor_total,
        COALESCE(MAX(b.data_recebimento_nota), MAX(b.data_nf), MAX(b.data)) AS data_entrada,
        MIN(b.sequencia) AS patrimonio_inicial,
        MAX(b.sequencia) AS patrimonio_final,
        e.empenho,
        e.ano_empenho,
        e.dt_emp AS data_empenho,
        e.fornecedor
    FROM Cadastro_Bens b
    LEFT JOIN empenhos e
        ON e.empenho = b.empenho
        AND e.ano_empenho = (
            SELECT MAX(e2.ano_empenho)
            FROM empenhos e2
            WHERE e2.empenho = b.empenho
        )
    $whereSql
    GROUP BY b.pasta
    ORDER BY b.pasta ASC
    LIMIT :limite
SQL;

$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value, PDO::PARAM_STR);
}
$stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt->execute();
$entradas = $stmt->fetchAll(PDO::FETCH_ASSOC);

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$agora = new DateTime('now');
$agoraFmt = $agora->format('d/m/Y H:i');

$css = <<<CSS
<style>
  @page { margin: 18px 18px 22px 18px; }
  body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 10px; color: #111827; }
  .header { margin-bottom: 10px; }
  .title { font-size: 16px; font-weight: 700; margin: 0; }
  .meta { margin-top: 4px; color: #374151; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #e5e7eb; padding: 6px 6px; vertical-align: top; }
  th { background: #f3f4f6; font-weight: 700; font-size: 9px; }
  td { font-size: 9px; }
  .right { text-align: right; }
  .nowrap { white-space: nowrap; }
</style>
CSS;

$rowsHtml = '';
foreach ($entradas as $row) {
    $equipamento = $row['equipamentos_distintos'] > 1
        ? 'Diversos (' . $row['equipamentos_distintos'] . ')'
        : ($row['equipamento_exemplo'] ?? '');
    $patrimonio = $row['patrimonio_inicial'] && $row['patrimonio_final']
        ? $row['patrimonio_inicial'] . '–' . $row['patrimonio_final']
        : '';
    $numeroEmpenho = $row['empenho'] ? $row['empenho'] . '/' . ($row['ano_empenho'] ?? '') : '';

    $rowsHtml .= '<tr>';
    $rowsHtml .= '<td class="nowrap">' . h((string)$row['pasta']) . '</td>';
    $rowsHtml .= '<td>' . h((string)$row['categoria']) . '</td>';
    $rowsHtml .= '<td>' . h((string)$equipamento) . '</td>';
    $rowsHtml .= '<td class="right">' . h((string)$row['quantidade']) . '</td>';
    $rowsHtml .= '<td>' . h((string)$row['fornecedor']) . '</td>';
    $rowsHtml .= '<td>' . h((string)$row['n_nota']) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($row['valor_unitario'])) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($row['valor_total'])) . '</td>';
    $rowsHtml .= '<td class="nowrap">' . h(format_date_br($row['data_entrada'])) . '</td>';
    $rowsHtml .= '<td>' . h((string)$row['secretaria']) . '</td>';
    $rowsHtml .= '<td class="nowrap">' . h($patrimonio) . '</td>';
    $rowsHtml .= '<td class="nowrap">' . h($numeroEmpenho) . '</td>';
    $rowsHtml .= '<td class="nowrap">' . h(format_date_br($row['data_empenho'])) . '</td>';
    $rowsHtml .= '</tr>';
}

if ($rowsHtml === '') {
    $rowsHtml = '<tr><td colspan="13">Nenhuma entrada encontrada.</td></tr>';
}

$html = <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
{$css}
</head>
<body>
  <div class="header">
    <h1 class="title">Relatório de Entradas</h1>
    <div class="meta">Gerado em {$agoraFmt}</div>
  </div>
  <table>
    <thead>
      <tr>
        <th>Pasta</th>
        <th>Conta Contábil</th>
        <th>Equipamento</th>
        <th>Quant.</th>
        <th>Fornecedor</th>
        <th>N.F.</th>
        <th>Valor Unit.</th>
        <th>Valor Total</th>
        <th>Data</th>
        <th>Secretaria</th>
        <th>Patrimônio</th>
        <th>Nº Empenho</th>
        <th>Data Empenho</th>
      </tr>
    </thead>
    <tbody>
      {$rowsHtml}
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
$dompdf->stream('relatorio_entradas.pdf', ['Attachment' => true]);
