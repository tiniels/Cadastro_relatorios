<?php
// ---------------------------------------------------------
// 1. INICIALIZAÇÃO E SEGURANÇA
// ---------------------------------------------------------
session_start();

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/categories.php';
require_once __DIR__ . '/inc/business.php';

// Carrega configurações
$cfg = require __DIR__ . '/inc/config.php';
$anoEspecial = (int)$cfg['ano_atual_especial'];

// ---------------------------------------------------------
// 2. VERIFICAÇÃO DE LOGIN
// ---------------------------------------------------------
// 2. VERIFICAÇÃO DE LOGIN
// Se NÃO estiver setado OU se logado for diferente de true, manda para o login
if (!isset($_SESSION['logado']) || $_SESSION['logado'] !== true) {
    header("Location: ../login.php");
    exit;
}

$pdo = db();

// ---------------------------------------------------------
// 3. LÓGICA DE NEGÓCIO (GET & POST)
// ---------------------------------------------------------

$novo = isset($_GET['novo']) && $_GET['novo'] == '1';
$empenho = isset($_GET['empenho']) ? trim($_GET['empenho']) : '';
$ano = isset($_GET['ano']) ? trim($_GET['ano']) : '';

$errors = [];
$record = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // VERIFICAÇÃO DE PERMISSÃO PARA GRAVAR
    $perms = $_SESSION['permissoes'] ?? [];
    // Ajuste 'empenhos_editar' conforme o nome real da sua permissão no banco
    if (!in_array('contabilidade_empenho', $perms) && !in_array('admin_master', $perms)) {
        set_flash('err', 'Você não tem permissão para salvar ou editar empenhos.');
        // Redireciona de volta para a edição (ou lista) sem salvar
        $qs = '?empenho=' . urlencode($_POST['empenho'] ?? '') . '&ano=' . urlencode($_POST['ano_empenho'] ?? '');
        header('Location: empenho.php' . $qs);
        exit;
    }

    $novo = ($_POST['modo'] ?? '') === 'novo';

    $empenho = trim($_POST['empenho'] ?? '');
    $ano = trim($_POST['ano_empenho'] ?? '');
    $anoInt = (int)$ano;

    $fornecedor = trim($_POST['fornecedor'] ?? '');
    $proc_adm = trim($_POST['proc_adm'] ?? '');
    $conta_categoria = $_POST['conta_categoria'] ?? '';
    $obs = trim($_POST['obs'] ?? '');
    $numero_do_contrato = trim($_POST['numero_do_contrato'] ?? '');
    // numero_do_reempenho: mantem string tratada. Opcional para anos não especiais.
    $numero_do_reempenho = trim($_POST['numero_do_reempenho'] ?? '');
    $base_status = trim($_POST['base_status'] ?? '');

    $valores = parse_money($_POST['valores'] ?? '');
    $valor_baixa = parse_money($_POST['valor_baixa'] ?? '0');

    $dt_emp = parse_date($_POST['dt_emp'] ?? '');
    $data_lancamento = parse_month_to_date($_POST['data_lancamento'] ?? '');
    $data_liquidado = parse_month_to_date($_POST['data_liquidado'] ?? '');

    // Validações
    if (!is_positive_int($empenho)) $errors['empenho'] = 'Empenho deve ser um inteiro positivo.';
    if (!preg_match('/^\d{4}$/', $ano)) $errors['ano_empenho'] = 'Ano deve estar no formato AAAA.';

    if ($fornecedor === '') $errors['fornecedor'] = 'Fornecedor é obrigatório.';
    if ($proc_adm === '') $errors['proc_adm'] = 'Processo administrativo é obrigatório.';

    if ($valores === null || $valores <= 0) $errors['valores'] = 'Valor empenhado é obrigatório e deve ser maior que zero.';
    if ($valor_baixa === null || $valor_baixa < 0) $errors['valor_baixa'] = 'Valor da baixa deve ser válido (>= 0).';
    if ($valores !== null && $valor_baixa !== null && $valor_baixa > $valores) $errors['valor_baixa'] = 'Valor da baixa não pode ser maior que o Valor empenhado.';

    if (!$dt_emp) $errors['dt_emp'] = 'Data do empenho inválida.';
    if (!$data_lancamento) $errors['data_lancamento'] = 'Mês Lançamento inválido.';

    if (!in_array($conta_categoria, conta_categorias(), true)) $errors['conta_categoria'] = 'Conta categoria inválida.';

    // Regras por ano
    $isAnoEspecial = ($anoInt === $anoEspecial);
    if ($isAnoEspecial) {
        // Para ano especial, reempenho é ignorado.
        $numero_do_reempenho = ''; 
        if (!$novo) {
            $allowedBase = ['LIQUIDADO','PRIORIDADE','ESTORNO'];
            if ($base_status === '') $base_status = 'LIQUIDADO';
            if (!in_array($base_status, $allowedBase, true)) $errors['base_status'] = 'Condição base inválida.';
        } else {
            $base_status = '';
        }
    } else {
        // Torna numero_do_reempenho opcional para anos não especiais.
        if ($numero_do_reempenho !== '' && !is_positive_int($numero_do_reempenho)) {
            $errors['numero_do_reempenho'] = 'Número do Reempenho, se informado, deve ser inteiro positivo.';
        }
        if (!$novo) {
            $allowedBase = ['REEMPENHO LIQUIDADO','PRIORIDADE REEMPENHO','ESTORNO'];
            if ($base_status === '') $base_status = 'REEMPENHO LIQUIDADO';
            if (!in_array($base_status, $allowedBase, true)) $errors['base_status'] = 'Condição base inválida.';
        } else {
            $base_status = '';
        }
    }

    if (($valor_baixa ?? 0) > 0) {
        if (!$data_liquidado) $errors['data_liquidado'] = 'Informe o Mês liquidado quando houver Valor da baixa.';
    } else {
        $data_liquidado = null;
    }

    // Se OK, persistir
    if (!$errors) {
        $saldo = calcular_saldo((float)$valores, (float)$valor_baixa);
        $condicao = determinar_condicao($anoInt, $anoEspecial, (float)$valores, (float)$valor_baixa, $base_status ?: null);

        if ($novo) {
            $stmt = $pdo->prepare('SELECT 1 FROM empenhos WHERE empenho = ? AND ano_empenho = ?');
            $stmt->execute([(int)$empenho, $anoInt]);
            if ($stmt->fetchColumn()) {
                set_flash('err', 'Já existe registro para este Empenho e Ano. Abrindo edição.');
                header('Location: empenho.php?empenho=' . urlencode($empenho) . '&ano=' . urlencode($anoInt));
                exit;
            }

            $stmt = $pdo->prepare('
                INSERT INTO empenhos (
                  empenho, ano_empenho, fornecedor, valores, dt_emp, proc_adm,
                  valor_baixa, saldo_de_nao_liquidados, conta_categoria, obs,
                  data_lancamento, data_liquidado, condicao, data_do_lancamento_na_planilha,
                  numero_do_contrato, numero_do_reempenho
                ) VALUES (
                  :empenho, :ano, :fornecedor, :valores, :dt_emp, :proc_adm,
                  :valor_baixa, :saldo, :conta_categoria, :obs,
                  :data_lancamento, :data_liquidado, :condicao, CURDATE(),
                  :numero_do_contrato, :numero_do_reempenho
                )
            ');

            $stmt->execute([
                ':empenho' => (int)$empenho,
                ':ano' => $anoInt,
                ':fornecedor' => $fornecedor,
                ':valores' => (float)$valores,
                ':dt_emp' => $dt_emp,
                ':proc_adm' => $proc_adm,
                ':valor_baixa' => (float)$valor_baixa,
                ':saldo' => $saldo,
                ':conta_categoria' => $conta_categoria,
                ':obs' => $obs !== '' ? $obs : null,
                ':data_lancamento' => $data_lancamento,
                ':data_liquidado' => $data_liquidado,
                ':condicao' => $condicao,
                ':numero_do_contrato' => $numero_do_contrato !== '' ? $numero_do_contrato : null,
                // Persiste null se vazio, ou null se for ano especial
                ':numero_do_reempenho' => $isAnoEspecial ? null : ($numero_do_reempenho !== '' ? (int)$numero_do_reempenho : null),
            ]);

            set_flash('ok', 'Empenho cadastrado com sucesso.');
            header('Location: lista.php?ano_empenho=' . urlencode($anoInt));
            exit;
        } else {
            $stmt = $pdo->prepare('
                UPDATE empenhos
                SET fornecedor = :fornecedor,
                    valores = :valores,
                    dt_emp = :dt_emp,
                    proc_adm = :proc_adm,
                    valor_baixa = :valor_baixa,
                    saldo_de_nao_liquidados = :saldo,
                    conta_categoria = :conta_categoria,
                    obs = :obs,
                    data_lancamento = :data_lancamento,
                    data_liquidado = :data_liquidado,
                    condicao = :condicao,
                    numero_do_contrato = :numero_do_contrato,
                    numero_do_reempenho = :numero_do_reempenho
                WHERE empenho = :empenho AND ano_empenho = :ano
            ');

            $stmt->execute([
                ':fornecedor' => $fornecedor,
                ':valores' => (float)$valores,
                ':dt_emp' => $dt_emp,
                ':proc_adm' => $proc_adm,
                ':valor_baixa' => (float)$valor_baixa,
                ':saldo' => $saldo,
                ':conta_categoria' => $conta_categoria,
                ':obs' => $obs !== '' ? $obs : null,
                ':data_lancamento' => $data_lancamento,
                ':data_liquidado' => $data_liquidado,
                ':condicao' => $condicao,
                ':numero_do_contrato' => $numero_do_contrato !== '' ? $numero_do_contrato : null,
                ':numero_do_reempenho' => $isAnoEspecial ? null : ($numero_do_reempenho !== '' ? (int)$numero_do_reempenho : null),
                ':empenho' => (int)$empenho,
                ':ano' => $anoInt,
            ]);

            set_flash('ok', 'Empenho atualizado com sucesso.');
            header('Location: empenho.php?empenho=' . urlencode($empenho) . '&ano=' . urlencode($anoInt));
            exit;
        }
    }

    // Recria record para re-render com erros
    $record = [
        'empenho' => $empenho,
        'ano_empenho' => $ano,
        'fornecedor' => $fornecedor,
        'valores' => $valores,
        'dt_emp' => $dt_emp,
        'proc_adm' => $proc_adm,
        'valor_baixa' => $valor_baixa,
        'saldo_de_nao_liquidados' => ($valores !== null && $valor_baixa !== null) ? calcular_saldo((float)$valores, (float)$valor_baixa) : null,
        'conta_categoria' => $conta_categoria,
        'obs' => $obs,
        'data_lancamento' => $data_lancamento,
        'data_liquidado' => $data_liquidado,
        'condicao' => ($valores !== null && $valor_baixa !== null) ? determinar_condicao($anoInt, $anoEspecial, (float)$valores, (float)$valor_baixa, $base_status ?: null) : '',
        'numero_do_contrato' => $numero_do_contrato,
        'numero_do_reempenho' => $numero_do_reempenho,
        'base_status' => $base_status,
    ];
} else {
    // LÓGICA DO GET (Carregar Formulário)
    if ($empenho !== '' && $ano !== '' && is_positive_int($empenho) && preg_match('/^\d{4}$/', $ano)) {
        $stmt = $pdo->prepare('SELECT * FROM empenhos WHERE empenho = ? AND ano_empenho = ?');
        $stmt->execute([(int)$empenho, (int)$ano]);
        $record = $stmt->fetch();
        if ($record) {
            $novo = false;
        } else {
            $novo = true;
            // Preenche padrão para novo registro com Empenho/Ano já definidos
            $record = [
                'empenho' => $empenho,
                'ano_empenho' => $ano,
                'fornecedor' => '',
                'valores' => null,
                'dt_emp' => '',
                'proc_adm' => '',
                'valor_baixa' => 0.0,
                'saldo_de_nao_liquidados' => null,
                'conta_categoria' => '',
                'obs' => '',
                'data_lancamento' => '',
                'data_liquidado' => '',
                'condicao' => '',
                'numero_do_contrato' => '',
                'numero_do_reempenho' => '',
            ];
        }
    } else {
        // Novo registro totalmente em branco
        $novo = true;
        $record = [
            'empenho' => '',
            'ano_empenho' => '',
            'fornecedor' => '',
            'valores' => null,
            'dt_emp' => '',
            'proc_adm' => '',
            'valor_baixa' => 0.0,
            'saldo_de_nao_liquidados' => null,
            'conta_categoria' => '',
            'obs' => '',
            'data_lancamento' => '',
            'data_liquidado' => '',
            'condicao' => '',
            'numero_do_contrato' => '',
            'numero_do_reempenho' => '',
        ];
    }
}

// ---------------------------------------------------------
// 4. PREPARAÇÃO DA VISUALIZAÇÃO
// ---------------------------------------------------------
$anoInt = (is_numeric($record['ano_empenho']) ? (int)$record['ano_empenho'] : 0);
$isAnoEspecial = ($anoInt === $anoEspecial);

$title = $novo ? 'Cadastrar Empenho' : 'Editar Empenho';
render_header($title);

// Verifica permissão de visualização (opcional, se quiser bloquear quem só pode ver lista)
$perms = $_SESSION['permissoes'] ?? [];
if (!in_array('empenhos_ver', $perms) && !in_array('contabilidade_empenho', $perms) && !in_array('admin_master', $perms)) {
    echo "<div class='card error'>Você não tem permissão para visualizar esta página.</div>";
    render_footer();
    exit;
}

$currentCond = (string)($record['condicao'] ?? '');
$baseStatus = $currentCond ? base_status_from_condicao($anoInt, $anoEspecial, $currentCond) : ($isAnoEspecial ? 'LIQUIDADO' : 'REEMPENHO LIQUIDADO');
if (isset($record['base_status']) && $record['base_status'] !== '') $baseStatus = $record['base_status'];

$saldoPreview = null;
if (is_numeric($record['valores'] ?? null) && is_numeric($record['valor_baixa'] ?? null)) {
    $saldoPreview = calcular_saldo((float)$record['valores'], (float)$record['valor_baixa']);
}
?>

<div class="card">
  <form method="post" class="grid" novalidate>
    <input type="hidden" name="modo" value="<?= $novo ? 'novo' : 'editar' ?>">

    <div class="col-3">
      <label for="empenho">Empenho</label>
      <input id="empenho" name="empenho" type="number" min="1" value="<?= h((string)$record['empenho']) ?>" <?= $novo ? '' : 'readonly' ?> required>
      <?php if (isset($errors['empenho'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['empenho']) ?></div><?php endif; ?>
    </div>

    <div class="col-3">
      <label for="ano_empenho">Ano do Empenho (AAAA)</label>
      <input id="ano_empenho" name="ano_empenho" type="number" min="1900" max="2100" value="<?= h((string)$record['ano_empenho']) ?>" <?= $novo ? '' : 'readonly' ?> required>
      <?php if (isset($errors['ano_empenho'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['ano_empenho']) ?></div><?php endif; ?>
    </div>

    <div class="col-6">
      <label for="fornecedor">Fornecedor</label>
      <input id="fornecedor" name="fornecedor" type="text" maxlength="255" value="<?= h((string)$record['fornecedor']) ?>" required>
      <?php if (isset($errors['fornecedor'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['fornecedor']) ?></div><?php endif; ?>
    </div>

    <div class="col-3">
      <label for="valores">Valor empenhado (R$)</label>
      <input id="valores" name="valores" type="text" inputmode="decimal" placeholder="Ex: 1500,00" value="<?= h($record['valores'] !== null ? format_money((float)$record['valores']) : '') ?>" required>
      <?php if (isset($errors['valores'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['valores']) ?></div><?php endif; ?>
    </div>

    <div class="col-3">
      <label for="valor_baixa">Valor da baixa (R$)</label>
      <input id="valor_baixa" name="valor_baixa" type="text" inputmode="decimal" placeholder="Ex: 0,00" value="<?= h(format_money((float)($record['valor_baixa'] ?? 0))) ?>">
      <?php if (isset($errors['valor_baixa'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['valor_baixa']) ?></div><?php endif; ?>
    </div>

    <div class="col-3">
      <label>Saldo (calculado)</label>
      <input type="text" value="<?= h($saldoPreview !== null ? format_money((float)$saldoPreview) : '') ?>" readonly>
      <div class="small">SALDO = Valor empenhado - Valor da baixa</div>
    </div>

    <div class="col-3">
      <label for="dt_emp">Data do empenho (DD/MM/AAAA)</label>
      <input id="dt_emp" name="dt_emp" type="date" value="<?= h((string)($record['dt_emp'] ?? '')) ?>" required>
      <?php if (isset($errors['dt_emp'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['dt_emp']) ?></div><?php endif; ?>
    </div>

    <div class="col-6">
      <label for="proc_adm">Processo administrativo</label>
      <input id="proc_adm" name="proc_adm" type="text" maxlength="255" value="<?= h((string)($record['proc_adm'] ?? '')) ?>" required>
      <?php if (isset($errors['proc_adm'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['proc_adm']) ?></div><?php endif; ?>
    </div>

    <div class="col-6">
      <label for="conta_categoria">Conta categoria</label>
      <select id="conta_categoria" name="conta_categoria" required>
        <option value="">Selecione...</option>
        <?php foreach (conta_categorias() as $cat): ?>
          <option value="<?= h($cat) ?>" <?= (($record['conta_categoria'] ?? '') === $cat) ? 'selected' : '' ?>>
            <?= h($cat) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <?php if (isset($errors['conta_categoria'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['conta_categoria']) ?></div><?php endif; ?>
    </div>

    <div class="col-3">
      <label for="data_lancamento">Mês Lançamento (MM/AAAA)</label>
      <input id="data_lancamento" name="data_lancamento" type="month" value="<?= h(month_input_value($record['data_lancamento'] ?? null)) ?>" required>
      <?php if (isset($errors['data_lancamento'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['data_lancamento']) ?></div><?php endif; ?>
    </div>

    <div class="col-3">
      <label for="data_liquidado">Mês liquidado (MM/AAAA)</label>
      <input id="data_liquidado" name="data_liquidado" type="month" value="<?= h(month_input_value($record['data_liquidado'] ?? null)) ?>">
      <?php if (isset($errors['data_liquidado'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['data_liquidado']) ?></div><?php endif; ?>
    </div>

    <div class="col-3">
      <label for="numero_do_contrato">Número do Contrato</label>
      <input id="numero_do_contrato" name="numero_do_contrato" type="text" maxlength="50" value="<?= h((string)($record['numero_do_contrato'] ?? '')) ?>">
    </div>

    <div class="col-3">
      <label for="numero_do_reempenho">Número do Reempenho</label>
      <input id="numero_do_reempenho" name="numero_do_reempenho" type="number" min="1"
             value="<?= h((string)($record['numero_do_reempenho'] ?? '')) ?>"
             <?= $isAnoEspecial ? 'disabled' : '' ?>>
      <?php if ($isAnoEspecial): ?>
        <div class="small">Não aplicável para <?= h((string)$anoEspecial) ?>.</div>
      <?php endif; ?>
      <?php if (isset($errors['numero_do_reempenho'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['numero_do_reempenho']) ?></div><?php endif; ?>
    </div>

    <div class="col-12">
      <label for="obs">Observação (opcional)</label>
      <textarea id="obs" name="obs" maxlength="2000"><?= h((string)($record['obs'] ?? '')) ?></textarea>
    </div>

    <div class="col-6">
      <label>Condição (final armazenada)</label>
      <input type="text" value="<?= h((string)($record['condicao'] ?? '')) ?>" readonly>
      <div class="small">A condição final é recalculada no salvamento.</div>
    </div>

    <div class="col-6">
      <label for="base_status">Condição base (somente em edição)</label>
      <?php if ($novo): ?>
        <input type="text" value="Automática" readonly>
        <input type="hidden" name="base_status" value="">
      <?php else: ?>
        <select id="base_status" name="base_status">
          <?php if ($isAnoEspecial): ?>
            <?php foreach (['LIQUIDADO','PRIORIDADE','ESTORNO'] as $opt): ?>
              <option value="<?= h($opt) ?>" <?= $baseStatus === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
            <?php endforeach; ?>
          <?php else: ?>
            <?php foreach (['REEMPENHO LIQUIDADO','PRIORIDADE REEMPENHO','ESTORNO'] as $opt): ?>
              <option value="<?= h($opt) ?>" <?= $baseStatus === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
        <?php if (isset($errors['base_status'])): ?><div class="small" style="color:#fca5a5"><?= h($errors['base_status']) ?></div><?php endif; ?>
        <div class="small">“PARCIAL” é aplicado automaticamente quando houver pagamento parcial.</div>
      <?php endif; ?>
    </div>

    <div class="col-12">
      <div class="actions">
        <button class="btn" type="submit"><?= $novo ? 'Salvar cadastro' : 'Salvar alterações' ?></button>
        <a class="btn secondary" href="lista.php">Voltar à lista</a>
      </div>
    </div>
  </form>
</div>

<?php render_footer(); ?>