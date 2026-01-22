<?php
// ---------------------------------------------------------
// Relatório de Entradas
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

$errors = [];
if ($dataInicioInput !== '' && !$dataInicio) {
    $errors[] = 'Data inicial inválida (use MM/AAAA ou AAAA-MM).';
}
if ($dataFimInput !== '' && !$dataFim) {
    $errors[] = 'Data final inválida (use MM/AAAA ou AAAA-MM).';
}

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

render_header('Relatório de Entradas');
?>

<div class="card">
    <form method="get" class="form">
        <div class="grid">
            <label>Fornecedor
                <input type="text" name="fornecedor" value="<?= h($filtroFornecedor) ?>" placeholder="Fornecedor">
            </label>
            <label>Conta Contábil
                <input type="text" name="categoria" value="<?= h($filtroCategoria) ?>" placeholder="Conta contábil">
            </label>
            <label>Secretaria
                <input type="text" name="secretaria" value="<?= h($filtroSecretaria) ?>" placeholder="Secretaria">
            </label>
            <label>Data Inicial (MM/AAAA)
                <input type="text" name="data_inicio" value="<?= h($dataInicioInput) ?>" placeholder="MM/AAAA">
            </label>
            <label>Data Final (MM/AAAA)
                <input type="text" name="data_fim" value="<?= h($dataFimInput) ?>" placeholder="MM/AAAA">
            </label>
            <label>Limite
                <input type="number" name="limite" value="<?= h((string)$limite) ?>" min="1" max="20000">
            </label>
        </div>
        <div class="actions">
            <button class="btn" type="submit">Filtrar</button>
            <a class="btn secondary" href="relatorio_entradas_pdf.php?<?= h(http_build_query($_GET)) ?>">Exportar PDF</a>
        </div>
    </form>
</div>

<?php if ($errors): ?>
    <div class="card error">
        <?php foreach ($errors as $error): ?>
            <div><?= h($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="table-wrap">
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
            <?php if (!$entradas): ?>
                <tr>
                    <td colspan="13">Nenhuma entrada encontrada.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($entradas as $row): ?>
                    <?php
                    $equipamento = $row['equipamentos_distintos'] > 1
                        ? 'Diversos (' . $row['equipamentos_distintos'] . ')'
                        : ($row['equipamento_exemplo'] ?? '');
                    $secretaria = $row['secretaria'] ?? '';
                    $patrimonio = $row['patrimonio_inicial'] && $row['patrimonio_final']
                        ? $row['patrimonio_inicial'] . '–' . $row['patrimonio_final']
                        : '';
                    $numeroEmpenho = $row['empenho'] ? $row['empenho'] . '/' . ($row['ano_empenho'] ?? '') : '';
                    ?>
                    <tr>
                        <td><?= h($row['pasta']) ?></td>
                        <td><?= h($row['categoria']) ?></td>
                        <td><?= h($equipamento) ?></td>
                        <td><?= h($row['quantidade']) ?></td>
                        <td><?= h($row['fornecedor']) ?></td>
                        <td><?= h($row['n_nota']) ?></td>
                        <td class="right">R$ <?= h(format_money($row['valor_unitario'])) ?></td>
                        <td class="right">R$ <?= h(format_money($row['valor_total'])) ?></td>
                        <td><?= h(format_date_br($row['data_entrada'])) ?></td>
                        <td><?= h($secretaria) ?></td>
                        <td><?= h($patrimonio) ?></td>
                        <td><?= h($numeroEmpenho) ?></td>
                        <td><?= h(format_date_br($row['data_empenho'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
render_footer();
