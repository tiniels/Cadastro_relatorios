<?php
// ---------------------------------------------------------
// 1. INICIALIZAÇÃO E SEGURANÇA
// ---------------------------------------------------------
session_start();

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/layout.php';

// Verificação de Login
// 2. VERIFICAÇÃO DE LOGIN
// Se NÃO estiver setado OU se logado for diferente de true, manda para o login
if (!isset($_SESSION['logado']) || $_SESSION['logado'] !== true) {
    header("Location: ../login.php");
    exit;
}


// Verificação de Permissão (Visualização)
$perms = $_SESSION['permissoes'] ?? [];
// Permite acesso se tiver permissão de VER, EDITAR ou for ADMIN MASTER
if (!in_array('empenhos_ver', $perms) && !in_array('contabilidade_empenho', $perms) && !in_array('admin_master', $perms)) {
    render_header('Acesso Negado');
    ?>
    <div style='font-family:Arial; text-align:center; margin-top:50px; color:#721c24; background:#f8d7da; padding:20px; border:1px solid #f5c6cb; max-width:600px; margin:50px auto; border-radius:5px;'>
        <h2>⛔ Acesso Negado</h2>
        <p>Você não tem permissão para visualizar a lista de empenhos.</p>
        <a href='https://admgestaodepatrimonio.santanadeparnaiba.sp.gov.br/adm/login.php' style='color:#721c24; font-weight:bold;'>Voltar ao Painel</a>
    </div>
    <?php
    render_footer();
    exit;
}

// ---------------------------------------------------------
// 2. LÓGICA DE FILTRAGEM E BUSCA
// ---------------------------------------------------------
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
$sql .= ' ORDER BY ano_empenho DESC, empenho DESC LIMIT 500';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// ---------------------------------------------------------
// 3. VISUALIZAÇÃO (HTML)
// ---------------------------------------------------------
render_header('Lista de Empenhos');
?>

<div class="card">
  <form method="get" class="grid">
    <div class="col-3">
      <label>Empenho</label>
      <input name="empenho" type="number" min="1" value="<?= h($f_empenho) ?>">
    </div>
    <div class="col-2">
      <label>Ano</label>
      <input name="ano_empenho" type="number" min="1900" max="2100" value="<?= h($f_ano) ?>">
    </div>
    <div class="col-4">
      <label>Fornecedor (contém)</label>
      <input name="fornecedor" type="text" value="<?= h($f_fornecedor) ?>">
    </div>
    <div class="col-3">
      <label>Condição</label>
      <input name="condicao" type="text" placeholder="Ex: LIQUIDADO" value="<?= h($f_condicao) ?>">
      <div class="small">Cole exatamente a condição armazenada.</div>
    </div>
    <div class="col-12">
      <div class="actions">
        <button class="btn" type="submit">Filtrar</button>
        <a class="btn secondary" href="lista.php">Limpar</a>
        <a class="btn secondary" href="exportar_csv.php?<?= h(http_build_query($_GET)) ?>">Exportar CSV</a>
      </div>
      <div class="small">Mostrando até 500 registros.</div>
    </div>
  </form>
</div>

<hr>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Ações</th>
          <th>Empenho</th>
          <th>Ano</th>
          <th>Fornecedor</th>
          <th>Valor</th>
          <th>Baixa</th>
          <th>Saldo</th>
          <th>Condição</th>
          <th>Conta categoria</th>
          <th>Proc. Adm</th>
          <th>Mês Lançamento</th>
          <th>Mês Liquidado</th>
          <th>Nº Reempenho</th>
          <th>Nº Contrato</th>
          <th>Observação</th>
          <th>Data Registro</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="16" class="small">Nenhum registro encontrado.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td>
                <a class="btn secondary" style="padding:6px 10px" href="empenho.php?empenho=<?= h((string)$r['empenho']) ?>&ano=<?= h((string)$r['ano_empenho']) ?>">Editar</a>
              </td>
              <td><?= h((string)$r['empenho']) ?></td>
              <td><?= h((string)$r['ano_empenho']) ?></td>
              <td><?= h($r['fornecedor']) ?></td>
              <td><?= h(format_money((float)$r['valores'])) ?></td>
              <td><?= h(format_money((float)$r['valor_baixa'])) ?></td>
              <td><?= h(format_money((float)$r['saldo_de_nao_liquidados'])) ?></td>
              <td><span class="badge"><?= h($r['condicao']) ?></span></td>
              <td><?= h($r['conta_categoria']) ?></td>
              <td><?= h($r['proc_adm']) ?></td>
              <td><?= h(format_month_br($r['data_lancamento'])) ?></td>
              <td><?= h(format_month_br($r['data_liquidado'])) ?></td>
              <td><?= h((string)($r['numero_do_reempenho'] ?? '')) ?></td>
              <td><?= h((string)($r['numero_do_contrato'] ?? '')) ?></td>
              <td><?= h((string)($r['obs'] ?? '')) ?></td>
              <td><?= h(format_date_br($r['data_do_lancamento_na_planilha'])) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php render_footer(); ?>