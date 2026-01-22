<?php
// ---------------------------------------------------------
// 1. INICIALIZAÇÃO E CONFIGURAÇÃO (Sempre no topo)
// ---------------------------------------------------------
session_start(); // OBRIGATÓRIO ser a primeira coisa se for usar sessões

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/layout.php';

if (!isset($_SESSION['logado']) || $_SESSION['logado'] !== true) {
    header("Location: ../login.php");
    exit;
}

$perms = $_SESSION['permissoes'] ?? [];
if (!in_array('empenhos_ver', $perms) && !in_array('contabilidade_empenho', $perms) && !in_array('admin_master', $perms)) {
    echo "<div class='card error'>Você não tem permissão para visualizar esta página.</div>";
    render_footer();
    exit;
}

// ---------------------------------------------------------
// 3. PROCESSAMENTO DO FORMULÁRIO (POST)
// ---------------------------------------------------------
$errors = [];
$empenho = '';
$ano = '';

// Se houver POST, processa antes de desenhar qualquer HTML
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $empenho = trim($_POST['empenho'] ?? '');
    $ano = trim($_POST['ano_empenho'] ?? '');

    if (!is_positive_int($empenho)) $errors['empenho'] = 'O campo Empenho deve ser um número inteiro positivo.';
    if (!preg_match('/^\d{4}$/', $ano)) $errors['ano_empenho'] = 'O campo Ano do Empenho deve estar no formato AAAA.';

    if (!$errors) {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT 1 FROM empenhos WHERE empenho = ? AND ano_empenho = ?');
        $stmt->execute([(int)$empenho, (int)$ano]);
        $exists = (bool)$stmt->fetchColumn();

        if ($exists) {
            header('Location: empenho.php?empenho=' . urlencode($empenho) . '&ano=' . urlencode($ano));
            exit;
        } else {
            header('Location: empenho.php?novo=1&empenho=' . urlencode($empenho) . '&ano=' . urlencode($ano));
            exit;
        }
    }
}

// ---------------------------------------------------------
// 4. INÍCIO DA SAÍDA HTML
// ---------------------------------------------------------
render_header('Início');

// ---------------------------------------------------------
// 5. VERIFICAÇÃO DE PERMISSÃO (Conteúdo protegido)
// ---------------------------------------------------------
$perms = $_SESSION['permissoes'] ?? [];
// Se NÃO tiver permissão, mostramos o erro e paramos o script aqui.
if (!in_array('contabilidade_empenho', $perms) && !in_array('admin_master', $perms) && !in_array('galpao_receber_retirar', $perms)) {
    ?>
    <div style='font-family:Arial; text-align:center; margin-top:50px; color:#721c24; background:#f8d7da; padding:20px; border:1px solid #f5c6cb; max-width:600px; margin:50px auto; border-radius:5px;'>
        <h2>⛔ Acesso Negado</h2>
        <p>Você não tem permissão para essa página.</p>
        <p>Necessário nível: <b>Maior (Full)</b></p>
        <a href='adm.php' style='color:#721c24; font-weight:bold;'>Voltar ao Painel</a>
    </div>
    <?php
    render_footer();
    exit; // Para a execução aqui para não mostrar o resto da página
}

// Se chegou aqui, o usuário está logado e tem permissão.
// Mostra o conteúdo normal da página.
?>

<div class="card" style="margin-bottom:16px">
  <div class="grid">
    <div class="col-12">
      <h2 style="margin:0 0 8px 0">Acesso rápido</h2>
      <div class="small" style="opacity:.9">Escolha uma das opções abaixo para acessar os módulos do sistema.</div>
    </div>

    <div class="col-12">
      <div class="actions" style="flex-wrap:wrap; gap:10px">
        <a class="btn" href="bens.php">Cadastrar Registro de Bens</a>
        <a class="btn" href="empenho.php?novo=1">Cadastrar Empenho</a>
        <a class="btn secondary" href="lista.php">Lista de Empenhos</a>
        <a class="btn secondary" href="lista_bens.php">Lista de Bens</a>
        <a class="btn secondary" href="index1.php">Inserir Empenhos Via CSV</a>
        <a class="btn secondary" href="controle_pastas.php">Contorle De Pasta</a>
        <a class="btn secondary" href="https://admgestaodepatrimonio.santanadeparnaiba.sp.gov.br/adm/adm.php">Voltar Painel</a>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <form method="post" class="grid" novalidate>
    <div class="col-12">
      <h3 style="margin:0 0 8px 0">Buscar Empenho (abrir edição ou novo)</h3>
      <div class="small" style="opacity:.9">Informe Empenho e Ano para abrir em modo edição (se existir) ou novo cadastro (se não existir).</div>
    </div>

    <div class="col-4">
      <label for="empenho">Empenho</label>
      <input id="empenho" name="empenho" type="number" min="1" value="<?= h($empenho) ?>" required>
      <?php if (isset($errors['empenho'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['empenho']) ?></div><?php endif; ?>
    </div>

    <div class="col-4">
      <label for="ano_empenho">Ano do Empenho (AAAA)</label>
      <input id="ano_empenho" name="ano_empenho" type="number" min="1900" max="2100" value="<?= h($ano) ?>" required>
      <?php if (isset($errors['ano_empenho'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['ano_empenho']) ?></div><?php endif; ?>
    </div>

    <div class="col-12">
      <div class="actions">
        <button class="btn" type="submit">Buscar</button>
        <a class="btn secondary" href="empenho.php?novo=1">Cadastrar novo</a>
      </div>
    </div>
  </form>
</div>

<?php render_footer(); ?>