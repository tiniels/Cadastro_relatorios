<?php
// ---------------------------------------------------------
// Valores Liquidados - Conferência Mensal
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
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS despesas_liquidadas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ano SMALLINT NOT NULL,
        mes TINYINT NOT NULL,
        empenho INT NOT NULL,
        valor_liquidado DECIMAL(15,2) NOT NULL,
        UNIQUE KEY uniq_mes_empenho (ano, mes, empenho)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

function extract_pdf_text(string $path): ?string {
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (file_exists($autoload)) {
        require_once $autoload;
        if (class_exists('Smalot\\PdfParser\\Parser')) {
            $parser = new Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($path);
            return $pdf->getText();
        }
    }

    $pdftotext = trim((string)shell_exec('command -v pdftotext'));
    if ($pdftotext !== '') {
        $tmp = tempnam(sys_get_temp_dir(), 'pdftext_');
        $cmd = sprintf('%s %s %s', escapeshellcmd($pdftotext), escapeshellarg($path), escapeshellarg($tmp));
        $code = 1;
        @exec($cmd, $out, $code);
        if ($code === 0 && $tmp && file_exists($tmp)) {
            $text = file_get_contents($tmp);
            unlink($tmp);
            return $text ?: null;
        }
    }

    return null;
}

function parse_period_from_text(string $text): ?array {
    if (preg_match('/Per[ií]odo\s+de\s+(\d{2}\/\d{2}\/\d{4})\s+a\s+(\d{2}\/\d{2}\/\d{4})/iu', $text, $m)) {
        $end = parse_date($m[2]);
        if ($end) {
            $dt = DateTime::createFromFormat('Y-m-d', $end);
            if ($dt) {
                return ['ano' => (int)$dt->format('Y'), 'mes' => (int)$dt->format('m')];
            }
        }
    }
    return null;
}

$importErrors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf_relatorio'])) {
    $file = $_FILES['pdf_relatorio'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $importErrors[] = 'Erro ao enviar o arquivo.';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            $importErrors[] = 'Envie um arquivo PDF válido.';
        }
    }

    $mesManual = (int)($_POST['mes'] ?? 0);
    $anoManual = (int)($_POST['ano'] ?? 0);

    if (!$importErrors) {
        $text = extract_pdf_text($file['tmp_name']);
        if ($text === null) {
            $importErrors[] = 'Não foi possível ler o PDF. Verifique se o parser está instalado.';
        } else {
            $periodo = parse_period_from_text($text);
            $mes = $mesManual > 0 ? $mesManual : ($periodo['mes'] ?? 0);
            $ano = $anoManual > 0 ? $anoManual : ($periodo['ano'] ?? 0);

            if ($mes < 1 || $mes > 12 || $ano < 2000) {
                $importErrors[] = 'Não foi possível identificar mês/ano do relatório. Informe manualmente.';
            } else {
                $linhas = preg_split('/\R/', $text);
                $totais = [];
                $regex = '/^\s*\d{2}\/\d{2}\s+(\d+)\s+.*?(\d{1,3}(?:\.\d{3})*,\d{2})\s*$/u';
                foreach ($linhas as $linha) {
                    if (preg_match($regex, $linha, $m)) {
                        $empenho = (int)$m[1];
                        $valor = parse_money($m[2]);
                        if ($empenho > 0 && $valor !== null) {
                            if (!isset($totais[$empenho])) {
                                $totais[$empenho] = 0.0;
                            }
                            $totais[$empenho] += $valor;
                        }
                    }
                }

                if (!$totais) {
                    $importErrors[] = 'Nenhum empenho encontrado no PDF.';
                } else {
                    $pdo->beginTransaction();
                    $stmtDelete = $pdo->prepare('DELETE FROM despesas_liquidadas WHERE ano = ? AND mes = ?');
                    $stmtDelete->execute([$ano, $mes]);

                    $stmtInsert = $pdo->prepare('INSERT INTO despesas_liquidadas (ano, mes, empenho, valor_liquidado) VALUES (?, ?, ?, ?)');
                    foreach ($totais as $empenho => $valor) {
                        $stmtInsert->execute([$ano, $mes, $empenho, $valor]);
                    }
                    $pdo->commit();

                    set_flash('ok', 'Relatório importado com sucesso para ' . sprintf('%02d/%04d', $mes, $ano) . '.');
                    header('Location: valores_liquidados.php?ano=' . $ano . '&mes=' . $mes);
                    exit;
                }
            }
        }
    }
}

$mesAnoRows = $pdo->query('SELECT DISTINCT ano, mes FROM despesas_liquidadas ORDER BY ano DESC, mes DESC')->fetchAll(PDO::FETCH_ASSOC);
$anoSelecionado = (int)($_GET['ano'] ?? ($mesAnoRows[0]['ano'] ?? date('Y')));
$mesSelecionado = (int)($_GET['mes'] ?? ($mesAnoRows[0]['mes'] ?? date('n')));

$dados = [];
if ($anoSelecionado > 0 && $mesSelecionado > 0) {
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
    $stmt->execute([':ano' => $anoSelecionado, ':mes' => $mesSelecionado]);
    $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

render_header('Valores Liquidados');
?>

<div class="card">
    <form method="post" enctype="multipart/form-data" class="form">
        <div class="grid">
            <label>PDF do relatório
                <input type="file" name="pdf_relatorio" accept="application/pdf" required>
            </label>
            <label>Mês (opcional)
                <input type="number" name="mes" min="1" max="12" placeholder="Ex: 12">
            </label>
            <label>Ano (opcional)
                <input type="number" name="ano" min="2000" max="2100" placeholder="Ex: 2025">
            </label>
        </div>
        <div class="actions">
            <button class="btn" type="submit">Importar PDF</button>
        </div>
    </form>
</div>

<?php if ($importErrors): ?>
    <div class="card error">
        <?php foreach ($importErrors as $error): ?>
            <div><?= h($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <form method="get" class="form">
        <div class="grid">
            <label>Mês/Ano
                <select name="mes">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>" <?= $m === $mesSelecionado ? 'selected' : '' ?>><?= sprintf('%02d', $m) ?></option>
                    <?php endfor; ?>
                </select>
            </label>
            <label>Ano
                <select name="ano">
                    <?php
                    $anos = array_unique(array_map(fn($r) => (int)$r['ano'], $mesAnoRows));
                    if (!$anos) {
                        $anos = [(int)date('Y')];
                    }
                    foreach ($anos as $ano):
                    ?>
                        <option value="<?= $ano ?>" <?= $ano === $anoSelecionado ? 'selected' : '' ?>><?= $ano ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="actions">
            <button class="btn" type="submit">Ver mês</button>
            <a class="btn secondary" href="valores_liquidados_pdf.php?ano=<?= h((string)$anoSelecionado) ?>&mes=<?= h((string)$mesSelecionado) ?>">Exportar PDF</a>
        </div>
    </form>
</div>

<div class="card">
    <div class="table-wrap">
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
            <?php if (!$dados): ?>
                <tr>
                    <td colspan="6">Nenhum dado encontrado para o período.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($dados as $row): ?>
                    <?php
                    $numeroEmpenho = $row['empenho'] . '/' . ($row['ano_empenho'] ?? $anoSelecionado);
                    $valorLiquidado = (float)$row['valor_liquidado'];
                    $valorIncorporado = (float)$row['valor_incorporado'];
                    $diff = $valorLiquidado - $valorIncorporado;
                    $status = 'OK';
                    if (!$row['ano_empenho']) {
                        $status = 'Empenho não cadastrado';
                    } elseif (abs($diff) > 0.01) {
                        $status = 'Diferença';
                    }
                    ?>
                    <tr>
                        <td><?= h($numeroEmpenho) ?></td>
                        <td><?= h($row['fornecedor'] ?? '') ?></td>
                        <td class="right">R$ <?= h(format_money($valorLiquidado)) ?></td>
                        <td class="right">R$ <?= h(format_money($valorIncorporado)) ?></td>
                        <td class="right">R$ <?= h(format_money($diff)) ?></td>
                        <td><?= h($status) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
render_footer();
