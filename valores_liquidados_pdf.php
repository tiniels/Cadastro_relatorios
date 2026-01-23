<?php
/**
 * valores_liquidados_pdf.php
 * Exporta conferência mensal em PDF via Dompdf.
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
$mes = (int)($_GET['mes'] ?? date('n'));

$sql = <<<SQL
    SELECT
        d.empenho,
        d.ano,
        d.mes,
        d.valor_liquidado,
        e.fornecedor,
        e.ano_empenho,
        COALESCE(SUM(b.valor_do_bem), 0) AS valor_incorporado
    FROM despesas_liquidadas d
    LEFT JOIN empenhos e
        ON e.empenho = d.empenho
        AND e.ano_empenho = (
            SELECT MAX(e2.ano_empenho)
            FROM empenhos e2
            WHERE e2.empenho = d.empenho
        )
    LEFT JOIN Cadastro_Bens b
        ON b.empenho = d.empenho
        AND YEAR(b.data) = d.ano
        AND MONTH(b.data) = d.mes
    WHERE d.ano = :ano AND d.mes = :mes
    GROUP BY d.empenho, d.ano, d.mes, d.valor_liquidado, e.fornecedor, e.ano_empenho
    ORDER BY d.empenho ASC
SQL;

$stmt = $pdo->prepare($sql);
$stmt->execute([':ano' => $ano, ':mes' => $mes]);
$dados = $stmt->fetchAll(PDO::FETCH_ASSOC);

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$agora = new DateTime('now');
$agoraFmt = $agora->format('d/m/Y H:i');

$rowsHtml = '';
foreach ($dados as $row) {
    $numeroEmpenho = $row['empenho'] . '/' . ($row['ano_empenho'] ?? $ano);
    $valorLiquidado = (float)$row['valor_liquidado'];
    $valorIncorporado = (float)$row['valor_incorporado'];
    $diff = $valorLiquidado - $valorIncorporado;
    $status = 'OK';
    if (!$row['ano_empenho']) {
        $status = 'Empenho não cadastrado';
    } elseif (abs($diff) > 0.01) {
        $status = 'Diferença';
    }

    $rowsHtml .= '<tr>';
    $rowsHtml .= '<td>' . h($numeroEmpenho) . '</td>';
    $rowsHtml .= '<td>' . h((string)$row['fornecedor']) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($valorLiquidado)) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($valorIncorporado)) . '</td>';
    $rowsHtml .= '<td class="right">R$ ' . h(format_money($diff)) . '</td>';
    $rowsHtml .= '<td>' . h($status) . '</td>';
    $rowsHtml .= '</tr>';
}

if ($rowsHtml === '') {
    $rowsHtml = '<tr><td colspan="6">Nenhum dado encontrado.</td></tr>';
}

$css = <<<CSS
<style>
  @page { margin: 18px; }
  body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 10px; color: #111827; }
  h1 { font-size: 16px; margin: 0 0 6px 0; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #e5e7eb; padding: 6px 6px; vertical-align: top; }
  th { background: #f3f4f6; font-weight: 700; font-size: 9px; }
  td { font-size: 9px; }
  .right { text-align: right; }
</style>
CSS;

$mesFmt = sprintf('%02d/%04d', $mes, $ano);

$html = <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
{$css}
</head>
<body>
  <h1>Conferência de Valores Liquidados - {$mesFmt}</h1>
  <div>Gerado em {$agoraFmt}</div>
  <table>
    <thead>
      <tr>
        <th>Empenho</th>
        <th>Fornecedor</th>
        <th>Valor Liquidado (Mês)</th>
        <th>Valor Incorporado</th>
        <th>Diferença</th>
        <th>Status</th>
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
$dompdf->setPaper('A4', 'portrait');
$dompdf->loadHtml($html);
$dompdf->render();
$dompdf->stream('valores_liquidados.pdf', ['Attachment' => true]);
