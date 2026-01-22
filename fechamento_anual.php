<?php
// ---------------------------------------------------------
// Fechamento Anual
// ---------------------------------------------------------
session_start();

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/layout.php';

if (!isset($_SESSION['logado']) || $_SESSION['logado'] !== true) {
    header('Location: ../login.php');
    exit;
}

$perms = $_SESSION['permissoes'] ?? [];
if (!in_array('empenhos_ver', $perms, true) && !in_array('contabilidade_empenho', $perms, true) && !in_array('admin_master', $perms, true)) {
    echo "<div class='card error'>Você não tem permissão para visualizar esta página.</div>";
    render_footer();
    exit;
}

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

render_header('Fechamento Anual');
?>

<div class="card">
    <form method="get" class="form">
        <div class="grid">
            <label>Ano
                <input type="number" name="ano" min="2000" max="2100" value="<?= h((string)$ano) ?>">
            </label>
        </div>
        <div class="actions">
            <button class="btn" type="submit">Gerar</button>
            <a class="btn secondary" href="fechamento_anual_pdf.php?ano=<?= h((string)$ano) ?>">Exportar PDF</a>
        </div>
    </form>
</div>

<div class="card">
    <div class="table-wrap">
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
            <?php for ($mes = 1; $mes <= 12; $mes++): ?>
                <?php
                $aqMes = $mensal['A'][$mes] + $mensal['B'][$mes];
                $audespMes = $mensal['A'][$mes] + $mensal['B'][$mes] + $mensal['C'][$mes] + $mensal['D'][$mes] + $mensal['E'][$mes] + $mensal['F'][$mes] + $mensal['G'][$mes] + $mensal['H'][$mes] - $mensal['I'][$mes];
                ?>
                <tr>
                    <td><?= h(sprintf('%02d/%04d', $mes, $ano)) ?></td>
                    <td class="right">R$ <?= h(format_money($mensal['A'][$mes])) ?></td>
                    <td class="right">R$ <?= h(format_money($mensal['B'][$mes])) ?></td>
                    <td class="right">R$ <?= h(format_money($mensal['C'][$mes])) ?></td>
                    <td class="right">R$ <?= h(format_money($mensal['D'][$mes])) ?></td>
                    <td class="right">R$ <?= h(format_money($mensal['E'][$mes])) ?></td>
                    <td class="right">R$ <?= h(format_money($mensal['F'][$mes])) ?></td>
                    <td class="right">R$ <?= h(format_money($mensal['G'][$mes])) ?></td>
                    <td class="right">R$ <?= h(format_money($mensal['H'][$mes])) ?></td>
                    <td class="right">R$ <?= h(format_money($mensal['I'][$mes])) ?></td>
                    <td class="right">R$ <?= h(format_money($aqMes)) ?></td>
                    <td class="right">R$ <?= h(format_money($audespMes)) ?></td>
                </tr>
            <?php endfor; ?>
            <tr>
                <th>Total</th>
                <th class="right">R$ <?= h(format_money($totais['A'])) ?></th>
                <th class="right">R$ <?= h(format_money($totais['B'])) ?></th>
                <th class="right">R$ <?= h(format_money($totais['C'])) ?></th>
                <th class="right">R$ <?= h(format_money($totais['D'])) ?></th>
                <th class="right">R$ <?= h(format_money($totais['E'])) ?></th>
                <th class="right">R$ <?= h(format_money($totais['F'])) ?></th>
                <th class="right">R$ <?= h(format_money($totais['G'])) ?></th>
                <th class="right">R$ <?= h(format_money($totais['H'])) ?></th>
                <th class="right">R$ <?= h(format_money($totais['I'])) ?></th>
                <th class="right">R$ <?= h(format_money($totalAquiscao)) ?></th>
                <th class="right">R$ <?= h(format_money($totalAudesp)) ?></th>
            </tr>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Valores de Incorporação por Conta Contábil</h2>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Conta</th>
                <th>Total</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$contas): ?>
                <tr>
                    <td colspan="2">Nenhuma conta encontrada.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($contas as $conta): ?>
                    <tr>
                        <td><?= h($conta['categoria'] ?? '') ?></td>
                        <td class="right">R$ <?= h(format_money($conta['total_valor'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
render_footer();
