<?php
// ---------------------------------------------------------
// 1. INICIALIZAÇÃO E SEGURANÇA
// ---------------------------------------------------------
session_start();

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
$pdo = db();

// ---------------------------------------------------------
// 3. HELPERS LOCAIS E FUNÇÕES
// ---------------------------------------------------------
if (!function_exists('parse_mm_yyyy_to_date')) {
    /**
     * Converte "MM/YYYY" para "YYYY-MM-01".
     * Retorna string ou null.
     */
    function parse_mm_yyyy_to_date(?string $mmYYYY): ?string {
        $mmYYYY = trim((string)$mmYYYY);
        if ($mmYYYY === '') return null;
        if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{4})$/', $mmYYYY, $m)) return null;
        $mm = $m[1];
        $yyyy = $m[2];
        return $yyyy . '-' . $mm . '-01';
    }
}

/** Busca o registro de empenho mais recente (maior ano) para um número de empenho. */
function fetch_empenho(PDO $pdo, int $empenho): ?array {
    $stmt = $pdo->prepare('SELECT * FROM empenhos WHERE empenho = ? ORDER BY ano_empenho DESC LIMIT 1');
    $stmt->execute([$empenho]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Retorna MAX(coluna) como inteiro (ou 0 se não houver). */
function fetch_max_int(PDO $pdo, string $sql): int {
    $v = $pdo->query($sql)->fetchColumn();
    return $v !== null ? (int)$v : 0;
}

/** Busca setores e secretarias únicos na tabela de usuários para o autocomplete */
function fetch_setores_usuarios(PDO $pdo): array {
    // Busca apenas onde tem setor preenchido para evitar vazios na lista
    $stmt = $pdo->query("SELECT DISTINCT setor, secretaria FROM usuarios WHERE setor IS NOT NULL AND setor != '' ORDER BY setor ASC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Carrega a lista de setores agora para usar no HTML depois
$listaSetores = fetch_setores_usuarios($pdo);


// ---------------------------------------------------------
// 4. LÓGICA DE NEGÓCIO (GET & POST)
// ---------------------------------------------------------
$errors = [];
$buscaErro = '';
$empenhoQuery = trim($_GET['empenho'] ?? '');
$empenhoRecord = null;

// Lógica de Busca (GET)
if ($empenhoQuery !== '') {
    if (!is_positive_int($empenhoQuery)) {
        $buscaErro = 'Empenho deve ser um inteiro positivo.';
    } else {
        $empenhoRecord = fetch_empenho($pdo, (int)$empenhoQuery);
        if (!$empenhoRecord) {
            $buscaErro = 'Empenho não encontrado na base de empenhos.';
        }
    }
}

// Dados Iniciais Automáticos
$ultimoSeq = fetch_max_int($pdo, 'SELECT MAX(sequencia) FROM Cadastro_Bens');
$patrimonioInicialAuto = $ultimoSeq + 1;
$ultimaPasta = fetch_max_int($pdo, 'SELECT MAX(pasta) FROM Cadastro_Bens');
$pastaAuto = $ultimaPasta + 1;
$inicioPatAuto = date('Y-m-d');

// Valores padrão do formulário
$quantidade = '';
$patrimonio_inicial = (string)$patrimonioInicialAuto;
$patrimonio_final = (string)$patrimonioInicialAuto;
$equipamento_material = '';
$n_nota = '';
$data_nf = '';
$data_recebimento_nota = '';
$cecam = '';
$data_cadastro_mm_yyyy = date('m/Y');
$valor_do_bem = '';

// Lógica de Salvamento (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Captura os novos campos
    $valor_do_bem = trim($_POST['valor_do_bem'] ?? '');
    $localPost = trim($_POST['local'] ?? '');       // Setor
    $secretariaPost = trim($_POST['secretaria'] ?? ''); // Secretaria
    
    // VERIFICAÇÃO DE PERMISSÃO PARA GRAVAR (IMPORTANTE)
    // Apenas quem tem permissão de editar bens ou admin master pode postar
    $perms = $_SESSION['permissoes'] ?? [];
    if (!in_array('contabilidade_empenho', $perms) && !in_array('admin_master', $perms)) {
        // Se tentar postar sem permissão, bloqueia silenciosamente ou exibe erro
        $errors['geral'] = 'Você não tem permissão para cadastrar bens.';
    } else {
        // Início do processamento do POST
        $empenhoPost = trim($_POST['empenho'] ?? '');

        // Recalcula números automáticos (protege contra concorrência)
        $ultimoSeqNow = fetch_max_int($pdo, 'SELECT MAX(sequencia) FROM Cadastro_Bens');
        $patrimonioInicialNow = $ultimoSeqNow + 1;

        $ultimaPastaNow = fetch_max_int($pdo, 'SELECT MAX(pasta) FROM Cadastro_Bens');
        $pastaAutoNow = $ultimaPastaNow + 1;

        $patrimonio_inicial = (string)$patrimonioInicialNow;

        $patrimonioInicialPosted = trim($_POST['patrimonio_inicial'] ?? '');
        if ($patrimonioInicialPosted !== '' && is_positive_int($patrimonioInicialPosted) && (int)$patrimonioInicialPosted !== $patrimonioInicialNow) {
            $errors['patrimonio_inicial'] = 'A numeração de patrimônio mudou desde que a página foi carregada. Recarregue e tente novamente.';
        }

        $pastaPosted = trim($_POST['pasta'] ?? '');
        if ($pastaPosted !== '' && is_positive_int($pastaPosted) && (int)$pastaPosted !== $pastaAutoNow) {
            $errors['pasta'] = 'A numeração de pasta mudou desde que a página foi carregada. Recarregue e tente novamente.';
        }

        // Validações
        if (!is_positive_int($empenhoPost)) {
            $errors['empenho'] = 'Informe um Empenho válido.';
        } else {
            $empenhoRecord = fetch_empenho($pdo, (int)$empenhoPost);
            if (!$empenhoRecord) {
                $errors['empenho'] = 'Empenho não encontrado na base de empenhos.';
            }
        }

        $quantidade = trim($_POST['quantidade'] ?? '');
        if (!is_positive_int($quantidade) || (int)$quantidade <= 0) {
            $errors['quantidade'] = 'Quantidade deve ser um inteiro positivo.';
        } elseif ((int)$quantidade > 500) {
            $errors['quantidade'] = 'Quantidade muito alta (máximo: 500 por cadastro).';
        }

        $equipamento_material = trim($_POST['equipamento_material'] ?? '');

        $n_nota = trim($_POST['n_nota'] ?? '');
        if ($n_nota !== '' && !is_positive_int($n_nota)) {
            $errors['n_nota'] = 'N Nota deve ser um inteiro positivo.';
        }

        $data_nf = trim($_POST['data_nf'] ?? '');
        if ($data_nf !== '' && !parse_date($data_nf)) {
            $errors['data_nf'] = 'Data N.F inválida.';
        }

        $data_recebimento_nota = trim($_POST['data_recebimento_nota'] ?? '');
        if ($data_recebimento_nota !== '' && !parse_date($data_recebimento_nota)) {
            $errors['data_recebimento_nota'] = 'Data de recebimento/liquidação inválida.';
        }

        $cecam = trim($_POST['cecam'] ?? '');
        if ($cecam !== '' && !is_positive_int($cecam)) {
            $errors['cecam'] = 'CECAM deve ser um inteiro positivo.';
        }

        $data_cadastro_mm_yyyy = trim($_POST['data_cadastro_mm_yyyy'] ?? '');
        $data_cadastro_date = parse_mm_yyyy_to_date($data_cadastro_mm_yyyy);
        if (!$data_cadastro_date) {
            $errors['data_cadastro_mm_yyyy'] = 'Data do Cadastro deve estar no formato MM/YYYY.';
        }

        $valorParsed = parse_money($valor_do_bem);
        if ($valorParsed === null || $valorParsed <= 0) {
            $errors['valor_do_bem'] = 'Valor do Bem deve ser válido e maior que zero.';
        }

        // Computa patrimônio final
        if (!$errors && is_positive_int($quantidade)) {
            $patrimonio_final_int = $patrimonioInicialNow + ((int)$quantidade) - 1;
            $patrimonio_final = (string)$patrimonio_final_int;

            // Verifica conflito
            $stmtCheck = $pdo->prepare('SELECT COUNT(*) FROM Cadastro_Bens WHERE sequencia BETWEEN ? AND ?');
            $stmtCheck->execute([$patrimonioInicialNow, $patrimonio_final_int]);
            $count = (int)$stmtCheck->fetchColumn();
            if ($count > 0) {
                $errors['patrimonio_inicial'] = 'Já existem bens cadastrados no intervalo de patrimônios calculado. Recarregue e tente novamente.';
            }
        }

        // Persiste (Transaction)
        if (!$errors && $empenhoRecord) {
            $reempenhoFromEmpenho = $empenhoRecord['numero_do_reempenho'] ?? null;
            $categoriaFromEmpenho = $empenhoRecord['conta_categoria'] ?? null;
            $condicaoFromEmpenho = $empenhoRecord['condicao'] ?? null;
            $numeroProcessoFromEmpenho = $empenhoRecord['proc_adm'] ?? null;
            $obsFromEmpenho = $empenhoRecord['obs'] ?? null;

            $inicioPat = date('Y-m-d');

            $sqlInsert = '
                INSERT INTO Cadastro_Bens (
                    sequencia, equipamento_material, empenho, data_nf, cecam, n_nota,
                    valor_do_bem, pasta, data, categoria, secretaria, doador,
                    local, condicao, obs, data_lancamento, data_liquidado,
                    data_recebimento_nota, data_planilha, item, reempenho, status,
                    fotos, inicio_patrimoniamento, fim_patrimoniamento, data_arquivamento,
                    obs_pastas, caixa_arquivo, numero_processo
                ) VALUES (
                    :sequencia, :equipamento_material, :empenho, :data_nf, :cecam, :n_nota,
                    :valor_do_bem, :pasta, :data, :categoria, :secretaria, :doador,
                    :local, :condicao, :obs, :data_lancamento, :data_liquidado,
                    :data_recebimento_nota, :data_planilha, :item, :reempenho, :status,
                    :fotos, :inicio_patrimoniamento, :fim_patrimoniamento, :data_arquivamento,
                    :obs_pastas, :caixa_arquivo, :numero_processo
                )
            ';

            $stmtIns = $pdo->prepare($sqlInsert);

            try {
                $pdo->beginTransaction();

                $qtd = (int)$quantidade;
                $seqIni = (int)$patrimonioInicialNow;

                for ($i = 0; $i < $qtd; $i++) {
                    $seq = $seqIni + $i;

                    $stmtIns->execute([
                        ':sequencia' => $seq,
                        ':equipamento_material' => $equipamento_material !== '' ? $equipamento_material : null,
                        ':empenho' => (int)$empenhoPost,
                        ':data_nf' => $data_nf !== '' ? $data_nf : null,
                        ':cecam' => $cecam !== '' ? (int)$cecam : null,
                        ':n_nota' => $n_nota !== '' ? (int)$n_nota : null,
                        ':valor_do_bem' => (float)$valorParsed,
                        ':pasta' => (int)$pastaAutoNow,
                        ':data' => $data_cadastro_date,
                        ':categoria' => $categoriaFromEmpenho !== '' ? $categoriaFromEmpenho : null,
                        // --- AQUI ESTÃO OS DADOS NOVOS SENDO GRAVADOS ---
                        ':secretaria' => $secretariaPost !== '' ? $secretariaPost : null,
                        ':doador' => null,
                        ':local' => $localPost !== '' ? $localPost : null,
                        // ------------------------------------------------
                        ':condicao' => $condicaoFromEmpenho !== '' ? $condicaoFromEmpenho : null,
                        ':obs' => $obsFromEmpenho !== '' ? $obsFromEmpenho : null,
                        ':data_lancamento' => null,
                        ':data_liquidado' => null,
                        ':data_recebimento_nota' => $data_recebimento_nota !== '' ? $data_recebimento_nota : null,
                        ':data_planilha' => null,
                        ':item' => null,
                        ':reempenho' => ($reempenhoFromEmpenho !== null && $reempenhoFromEmpenho !== '') ? (int)$reempenhoFromEmpenho : null,
                        ':status' => null,
                        ':fotos' => null,
                        ':inicio_patrimoniamento' => $inicioPat,
                        ':fim_patrimoniamento' => null,
                        ':data_arquivamento' => null,
                        ':obs_pastas' => null,
                        ':caixa_arquivo' => null,
                        ':numero_processo' => $numeroProcessoFromEmpenho !== '' ? $numeroProcessoFromEmpenho : null,
                    ]);
                }

                $pdo->commit();
                
                // Redirecionamento após sucesso
                set_flash('ok', 'Foram cadastrados ' . (int)$quantidade . ' bens. Patrimônios ' . (int)$patrimonioInicialNow . ' a ' . (int)$patrimonio_final . '.');
                header('Location: lista_bens.php');
                exit;

            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors['geral'] = 'Erro ao salvar os bens: ' . $e->getMessage();
            }
        }
    } // fim check permissao

    // Se deu erro, recalcula para exibir o form novamente
    $ultimoSeq = fetch_max_int($pdo, 'SELECT MAX(sequencia) FROM Cadastro_Bens');
    $patrimonioInicialAuto = $ultimoSeq + 1;
    $patrimonio_inicial = (string)$patrimonioInicialAuto;
    $patrimonio_final = $patrimonio_inicial;

    $ultimaPasta = fetch_max_int($pdo, 'SELECT MAX(pasta) FROM Cadastro_Bens');
    $pastaAuto = $ultimaPasta + 1;
}

// ---------------------------------------------------------
// 5. INÍCIO DA SAÍDA HTML
// ---------------------------------------------------------
$title = 'Cadastro de Bens (por Empenho)';
render_header($title);

?>

<style>
/* Estilos utilitários */
.stack { display: flex; flex-direction: column; gap: 14px; }
.grid { display: grid; grid-template-columns: repeat(12, 1fr); gap: 14px; }
.col-3 { grid-column: span 3; }
.col-4 { grid-column: span 4; }
.col-6 { grid-column: span 6; }
.col-8 { grid-column: span 8; }
.col-9 { grid-column: span 9; }
.col-12 { grid-column: span 12; }
.row-inline { display: flex; gap: 10px; flex-wrap: wrap; }
.row-inline > * { flex: 0 1 auto; }
.error { font-size: 0.85em; margin-top: 4px; color: #ef4444; }
.muted { opacity: .85; font-size: .95em; }
.badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; border: 1px solid rgba(255,255,255,.15); }
.readonly input[readonly], .readonly textarea[readonly] { opacity: .92; }
@media (max-width: 768px) {
  .grid { grid-template-columns: 1fr; }
  .col-3, .col-4, .col-6, .col-8, .col-9, .col-12 { grid-column: span 1; }
}
</style>

<div class="stack">

  <div class="card section">
    <h2 style="margin: 0 0 10px 0;">Empenho</h2>

    <form method="get" class="row-inline" style="align-items: flex-end;">
      <div style="flex: 0 1 260px;">
        <label for="empenho_busca">Empenho</label>
        <input id="empenho_busca" name="empenho" type="number" min="1" value="<?= h($empenhoQuery !== '' ? $empenhoQuery : '') ?>" required>
        <?php if ($buscaErro): ?><div class="error"><?= h($buscaErro) ?></div><?php endif; ?>
      </div>
      <button class="btn" type="submit">Pesquisar</button>
      <a class="btn secondary" href="lista_bens.php">Voltar à lista</a>
    </form>

    <?php if (isset($errors['geral'])): ?>
      <div style="margin-top: 10px;" class="error"><?= h($errors['geral']) ?></div>
    <?php endif; ?>
  </div>

  <?php if ($empenhoRecord): ?>
    <div class="card section">
      <div class="row-inline" style="justify-content: space-between; align-items: center;">
        <h2 style="margin: 0;">Dados do Empenho</h2>
        <span class="badge">Empenho <?= h((string)$empenhoRecord['empenho']) ?> / Ano <?= h((string)$empenhoRecord['ano_empenho']) ?></span>
      </div>

      <div class="grid readonly" style="margin-top: 12px;">
        <div class="col-6">
          <label>Categoria</label>
          <input type="text" value="<?= h((string)($empenhoRecord['conta_categoria'] ?? '')) ?>" readonly>
        </div>
        <div class="col-3">
          <label>Reempenho</label>
          <input type="text" value="<?= h((string)($empenhoRecord['numero_do_reempenho'] ?? '')) ?>" readonly>
        </div>
        <div class="col-3">
          <label>Condição</label>
          <input type="text" value="<?= h((string)($empenhoRecord['condicao'] ?? '')) ?>" readonly>
        </div>
        <div class="col-6">
          <label>Número do Processo</label>
          <input type="text" value="<?= h((string)($empenhoRecord['proc_adm'] ?? '')) ?>" readonly>
        </div>
        <div class="col-6">
          <label>Observações Gerais</label>
          <textarea rows="2" readonly><?= h((string)($empenhoRecord['obs'] ?? '')) ?></textarea>
        </div>
      </div>
      <div class="muted" style="margin-top: 8px;">
        Esses dados são trazidos automaticamente do cadastro de empenho e serão gravados nos registros de bens.
      </div>
    </div>
  <?php endif; ?>

  <div class="card section">
    <h2 style="margin: 0 0 12px 0;">Dados do Bem</h2>

    <form method="post" class="grid" novalidate>
      <input type="hidden" name="empenho" value="<?= h($empenhoRecord ? (string)$empenhoRecord['empenho'] : $empenhoQuery) ?>">
      <input type="hidden" name="patrimonio_inicial" value="<?= h((string)$patrimonioInicialAuto) ?>">
      <input type="hidden" name="pasta" value="<?= h((string)$pastaAuto) ?>">

      <div class="col-4">
        <label for="quantidade">Quantidade</label>
        <input id="quantidade" name="quantidade" type="number" min="1" step="1" value="<?= h($quantidade) ?>" <?= $empenhoRecord ? '' : 'disabled' ?> required>
        <?php if (isset($errors['quantidade'])): ?><div class="error"><?= h($errors['quantidade']) ?></div><?php endif; ?>
      </div>

      <div class="col-4">
        <label for="patrimonio_inicial_vis">Patrimônio inicial</label>
        <input id="patrimonio_inicial_vis" type="number" value="<?= h((string)$patrimonioInicialAuto) ?>" readonly>
        <?php if (isset($errors['patrimonio_inicial'])): ?><div class="error"><?= h($errors['patrimonio_inicial']) ?></div><?php endif; ?>
      </div>

      <div class="col-4">
        <label for="patrimonio_final_vis">Patrimônio final</label>
        <input id="patrimonio_final_vis" type="number" value="<?= h((string)$patrimonioInicialAuto) ?>" readonly>
      </div>

      <div class="col-12">
        <label for="equipamento_material">Equipamento / Material</label>
        <textarea id="equipamento_material" name="equipamento_material" rows="2" maxlength="255" <?= $empenhoRecord ? '' : 'disabled' ?>><?= h($equipamento_material) ?></textarea>
      </div>

      <div class="col-3">
        <label for="n_nota">N Nota</label>
        <input id="n_nota" name="n_nota" type="number" min="1" value="<?= h($n_nota) ?>" <?= $empenhoRecord ? '' : 'disabled' ?>>
        <?php if (isset($errors['n_nota'])): ?><div class="error"><?= h($errors['n_nota']) ?></div><?php endif; ?>
      </div>

      <div class="col-3">
        <label for="data_nf">Data N.F</label>
        <input id="data_nf" name="data_nf" type="date" value="<?= h($data_nf) ?>" <?= $empenhoRecord ? '' : 'disabled' ?>>
        <?php if (isset($errors['data_nf'])): ?><div class="error"><?= h($errors['data_nf']) ?></div><?php endif; ?>
      </div>

      <div class="col-6">
        <label for="data_recebimento_nota">Data Recebimento Nota F. ou Liquidação</label>
        <input id="data_recebimento_nota" name="data_recebimento_nota" type="date" value="<?= h($data_recebimento_nota) ?>" <?= $empenhoRecord ? '' : 'disabled' ?>>
        <?php if (isset($errors['data_recebimento_nota'])): ?><div class="error"><?= h($errors['data_recebimento_nota']) ?></div><?php endif; ?>
      </div>

      <div class="col-4">
        <label for="inicio_patrimoniamento">Início Patrimoniamento</label>
        <input id="inicio_patrimoniamento" type="date" value="<?= h($inicioPatAuto) ?>" readonly>
      </div>

      <div class="col-4">
        <label for="pasta_vis">Pasta</label>
        <input id="pasta_vis" type="number" value="<?= h((string)$pastaAuto) ?>" readonly>
        <?php if (isset($errors['pasta'])): ?><div class="error"><?= h($errors['pasta']) ?></div><?php endif; ?>
      </div>

      <div class="col-4">
        <label for="cecam">CECAM</label>
        <input id="cecam" name="cecam" type="number" min="1" value="<?= h($cecam) ?>" <?= $empenhoRecord ? '' : 'disabled' ?>>
        <?php if (isset($errors['cecam'])): ?><div class="error"><?= h($errors['cecam']) ?></div><?php endif; ?>
      </div>

      <div class="col-6">
        <label for="local">Setor (Local)</label>
        <input id="local" name="local" type="text" list="lista_locais" autocomplete="off" placeholder="Digite para buscar..." <?= $empenhoRecord ? '' : 'disabled' ?>>
        
        <datalist id="lista_locais">
            <?php foreach ($listaSetores as $row): ?>
                <option value="<?= h($row['setor']) ?>" data-secretaria="<?= h($row['secretaria']) ?>"></option>
            <?php endforeach; ?>
        </datalist>
      </div>

      <div class="col-6">
        <label for="secretaria">Secretaria</label>
        <input id="secretaria" name="secretaria" type="text" readonly placeholder="Preenchimento automático" <?= $empenhoRecord ? '' : 'disabled' ?>>
      </div>
      <div class="col-4">
        <label for="data_cadastro_mm_yyyy">Data do Cadastro (MM/YYYY)</label>
        <input id="data_cadastro_mm_yyyy" name="data_cadastro_mm_yyyy" type="text" inputmode="numeric" placeholder="MM/YYYY" value="<?= h($data_cadastro_mm_yyyy) ?>" <?= $empenhoRecord ? '' : 'disabled' ?> required>
        <?php if (isset($errors['data_cadastro_mm_yyyy'])): ?><div class="error"><?= h($errors['data_cadastro_mm_yyyy']) ?></div><?php endif; ?>
      </div>

      <div class="col-4">
        <label for="valor_do_bem">Valor do Bem (R$)</label>
        <input id="valor_do_bem" name="valor_do_bem" type="text" inputmode="decimal" placeholder="Ex.: 1.234,56" value="<?= h($valor_do_bem) ?>" <?= $empenhoRecord ? '' : 'disabled' ?> required>
        <?php if (isset($errors['valor_do_bem'])): ?><div class="error"><?= h($errors['valor_do_bem']) ?></div><?php endif; ?>
      </div>

      <div class="col-4">
        <label for="calculo">Cálculo (Quantidade x Valor)</label>
        <input id="calculo" type="text" value="" readonly>
      </div>

      <div class="col-12" style="display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end;">
        <?php if (!$empenhoRecord): ?>
          <div class="muted" style="align-self:center; flex: 1 1 auto;">Pesquise um empenho para habilitar o cadastro do bem.</div>
        <?php endif; ?>
        <button class="btn" type="submit" <?= $empenhoRecord ? '' : 'disabled' ?>>Salvar</button>
        <a class="btn secondary" href="lista_bens.php">Cancelar</a>
      </div>
    </form>
  </div>

</div>

<script>
(function () {
  const qtdEl = document.getElementById('quantidade');
  const iniEl = document.getElementById('patrimonio_inicial_vis');
  const fimEl = document.getElementById('patrimonio_final_vis');
  const valorEl = document.getElementById('valor_do_bem');
  const calcEl = document.getElementById('calculo');
  const mmYyEl = document.getElementById('data_cadastro_mm_yyyy');

  // Referências aos elementos novos do Autocomplete
  const localEl = document.getElementById('local');
  const secretariaEl = document.getElementById('secretaria');
  const datalistEl = document.getElementById('lista_locais');

  function parseBRMoney(v) {
    if (!v) return NaN;
    v = String(v).trim();
    v = v.replace(/[^0-9.,-]/g, '');
    const hasComma = v.indexOf(',') >= 0;
    if (hasComma) {
      v = v.replace(/\./g, '');
      v = v.replace(',', '.');
    }
    const n = Number(v);
    return isFinite(n) ? n : NaN;
  }

  function formatBR(n) {
    if (!isFinite(n)) return '';
    return n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function updateFinal() {
    const ini = parseInt(iniEl.value || '0', 10);
    const qtd = parseInt(qtdEl && qtdEl.value ? qtdEl.value : '0', 10);
    if (!ini || !qtd || qtd <= 0) {
      fimEl.value = ini || '';
      return;
    }
    fimEl.value = String(ini + qtd - 1);
  }

  function updateCalc() {
    const qtd = parseInt(qtdEl && qtdEl.value ? qtdEl.value : '0', 10);
    const v = parseBRMoney(valorEl ? valorEl.value : '');
    if (!qtd || qtd <= 0 || !isFinite(v) || v <= 0) {
      calcEl.value = '';
      return;
    }
    calcEl.value = 'R$ ' + formatBR(qtd * v);
  }

  function maskMMYYYY(e) {
    let v = String(e.target.value || '').replace(/\D/g, '');
    if (v.length > 6) v = v.slice(0, 6);
    if (v.length >= 3) v = v.slice(0, 2) + '/' + v.slice(2);
    e.target.value = v;
  }

  // --- LOGICA DE AUTOCOMPLETE ---
  if (localEl && secretariaEl && datalistEl) {
    localEl.addEventListener('input', function() {
      const val = this.value;
      secretariaEl.value = ''; // Limpa caso não encontre match
      
      // Varre as opções do datalist para achar o match exato
      const options = datalistEl.options;
      for (let i = 0; i < options.length; i++) {
        if (options[i].value === val) {
          // Pega o valor do atributo data-secretaria que colocamos no PHP
          secretariaEl.value = options[i].getAttribute('data-secretaria') || '';
          break;
        }
      }
    });
  }
  // ------------------------------

  if (qtdEl) {
    qtdEl.addEventListener('input', function () {
      updateFinal();
      updateCalc();
    });
  }

  if (valorEl) {
    valorEl.addEventListener('input', function () {
      updateCalc();
    });
    valorEl.addEventListener('blur', function () {
      const n = parseBRMoney(valorEl.value);
      if (isFinite(n) && n > 0) {
        valorEl.value = formatBR(n);
      }
      updateCalc();
    });
  }

  if (mmYyEl) {
    mmYyEl.addEventListener('input', maskMMYYYY);
  }

  // Inicial
  updateFinal();
  updateCalc();
})();
</script>

<?php render_footer(); ?>