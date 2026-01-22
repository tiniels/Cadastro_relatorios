<?php
// ---------------------------------------------------------
// 1. INICIALIZAÇÃO E SEGURANÇA
// ---------------------------------------------------------
session_start();

// Verifica caminhos de config e includes
if (file_exists('/var/www/html/adm/config.php')) {
    require_once '/var/www/html/adm/config.php';
} elseif (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';
require_once __DIR__ . '/inc/layout.php';

// Verificação de Login
if (!isset($_SESSION['logado']) || $_SESSION['logado'] !== true) {
    header("Location: ../login.php");
    exit;
}

$perms = $_SESSION['permissoes'] ?? [];
if (!in_array('galpao_receber_retirar', $perms) && !in_array('contabilidade_empenho', $perms) && !in_array('admin_master', $perms)) {
    echo "<div class='card error'>Você não tem permissão para visualizar esta página.</div>";
    render_footer();
    exit;
}

$pdo = db();

// ---------------------------------------------------------
// 2. API AJAX (BUSCA DE DADOS)
// ---------------------------------------------------------
if (isset($_GET['acao']) && $_GET['acao'] === 'buscar_patrimonio') {
    $pat = filter_input(INPUT_GET, 'patrimonio', FILTER_VALIDATE_INT);
    
    if ($pat) {
        $sql = "SELECT 
                    secretaria, empenho, pasta, data_lancamento, 
                    status, fotos, caixa_arquivo, 
                    inicio_patrimoniamento, fim_patrimoniamento, data_arquivamento,
                    equipamento_material
                FROM Cadastro_Bens 
                WHERE sequencia = ? LIMIT 1";
                
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$pat]);
        $dados = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($dados) {
            echo json_encode(['sucesso' => true, 'dados' => $dados]);
        } else {
            echo json_encode(['sucesso' => false, 'msg' => 'Patrimônio não encontrado.']);
        }
    } else {
        echo json_encode(['sucesso' => false, 'msg' => 'Número inválido.']);
    }
    exit; 
}

// ---------------------------------------------------------
// 3. LISTAS E CONTAGENS
// ---------------------------------------------------------
$listaStatus = [
    '1 - AGUARDANDO ETIQUETA',
    '2 - EM PATRIMONIAMENTO',
    '3 - EM CONFERÊNCIA',
    '4 - EM DIGITALIZAÇÃO',
    '5 - COM IDENTIFICAÇÃO NA CAIXA',
    '6 - COVID - 19',
    '7 - SINDICÂNCIA',
    '8 - ARQUIVADO'
];

$listaFotos = ['COM FOTOS', 'SEM FOTOS'];

$listaCaixas = [
    'SEM CAIXA',
    'CAIXA 32/2026',
    'CAIXA 33/2026',
    'CAIXA 34/2026',
    'CAIXA 35/2026',
    'CAIXA 36/2026'
];

// --- NOVO: Lógica de Contagem dos Status ---
$statsCounts = [];
try {
    // Busca a contagem agrupada por status
    $sqlStats = "SELECT status, COUNT(*) as total FROM Cadastro_Bens WHERE status IS NOT NULL GROUP BY status";
    $stmtStats = $pdo->query($sqlStats);
    while ($row = $stmtStats->fetch(PDO::FETCH_ASSOC)) {
        $statsCounts[$row['status']] = $row['total'];
    }
} catch (Exception $e) {
    // Silencia erro se tabela não existir ou falhar, para não quebrar a tela
    $statsCounts = [];
}
// -------------------------------------------


// ---------------------------------------------------------
// 4. LÓGICA DE SALVAMENTO (POST)
// ---------------------------------------------------------
$msg = '';
$msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $pat_ini = filter_input(INPUT_POST, 'patrimonio_inicial', FILTER_VALIDATE_INT);
    $pat_fim = filter_input(INPUT_POST, 'patrimonio_final', FILTER_VALIDATE_INT);
    
    $status  = trim($_POST['status'] ?? '');
    $fotos   = trim($_POST['fotos'] ?? '');
    $caixa   = trim($_POST['caixa_arquivo'] ?? '');
    
    $dt_inicio     = trim($_POST['inicio_patrimoniamento'] ?? '');
    $dt_fim        = trim($_POST['fim_patrimoniamento'] ?? '');
    $dt_arq        = trim($_POST['data_arquivamento'] ?? '');

    if (!$pat_ini || !$pat_fim) {
        $msg = 'Informe o Patrimônio Inicial e Final corretamente.';
        $msgType = 'error';
    } elseif ($pat_fim < $pat_ini) {
        $msg = 'O Patrimônio Final não pode ser menor que o Inicial.';
        $msgType = 'error';
    } else {
        $camposUpdate = [];
        $params = [':ini' => $pat_ini, ':fim' => $pat_fim];

        if (!empty($status)) { $camposUpdate[] = "status = :status"; $params[':status'] = $status; }
        if (!empty($fotos)) { $camposUpdate[] = "fotos = :fotos"; $params[':fotos'] = $fotos; }
        if (!empty($caixa)) { $camposUpdate[] = "caixa_arquivo = :caixa"; $params[':caixa'] = $caixa; }

        if (!empty($dt_inicio)) { $camposUpdate[] = "inicio_patrimoniamento = :dt_ini"; $params[':dt_ini'] = $dt_inicio; }
        if (!empty($dt_fim)) { $camposUpdate[] = "fim_patrimoniamento = :dt_fim"; $params[':dt_fim'] = $dt_fim; }
        if (!empty($dt_arq)) { $camposUpdate[] = "data_arquivamento = :dt_arq"; $params[':dt_arq'] = $dt_arq; }

        if (empty($camposUpdate)) {
            $msg = 'Nenhuma alteração selecionada. Preencha ao menos um campo para atualizar.';
            $msgType = 'warning';
        } else {
            try {
                $sqlCols = implode(', ', $camposUpdate);
                $sql = "UPDATE Cadastro_Bens SET $sqlCols WHERE sequencia BETWEEN :ini AND :fim";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $afetados = $stmt->rowCount();
                
                if ($afetados > 0) {
                    $msg = "Sucesso! $afetados bens atualizados ($pat_ini a $pat_fim).";
                    $msgType = 'success';
                    // Refresh para atualizar os contadores na tela
                    header("Refresh:0"); 
                } else {
                    $msg = "Nenhum registro foi alterado ($pat_ini a $pat_fim). Verifique se os dados já eram iguais.";
                    $msgType = 'warning';
                }
            } catch (PDOException $e) {
                $msg = 'Erro: ' . $e->getMessage();
                $msgType = 'error';
            }
        }
    }
}

// ---------------------------------------------------------
// 5. SAÍDA HTML
// ---------------------------------------------------------
$title = 'Controle de Pastas';
render_header($title);
?>

<style>
    /* Estilos Principais */
    .grid { display: grid; grid-template-columns: repeat(12, 1fr); gap: 15px; }
    .col-2 { grid-column: span 2; }
    .col-3 { grid-column: span 3; }
    .col-4 { grid-column: span 4; }
    .col-6 { grid-column: span 6; }
    .col-12 { grid-column: span 12; }
    
    .form-control { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; }
    .form-control:disabled { background-color: #f9f9f9; color: #666; cursor: not-allowed; }
    
    .btn-search { background-color: #4CAF50; color: white; border: none; padding: 10px 15px; cursor: pointer; border-radius: 4px; font-weight: bold; width: 100%; }
    .btn-search:hover { background-color: #45a049; }
    .btn-search:disabled { background-color: #ccc; cursor: wait; }

    .label-icon { display: flex; align-items: center; gap: 5px; font-weight: bold; font-size: 0.9em; color: #555; margin-bottom: 5px; }
    .icon-plus { color: #333; font-size: 1.1em; }
    
    .footer-actions { display: flex; justify-content: space-between; margin-top: 20px; padding-top: 20px; border-top: 1px solid #eee; }
    .btn-blue { background-color: #2196F3; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
    .btn-green { background-color: #4CAF50; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
    
    .alert { padding: 15px; margin-bottom: 20px; border-radius: 4px; }
    .alert.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
    .alert.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    .alert.warning { background-color: #fff3cd; color: #856404; border: 1px solid #ffeeba; }

    /* Estilo do Painel Lateral de Contadores */
    .status-panel {
        position: fixed;
        right: 20px;
        top: 120px; /* Ajuste conforme a altura do seu menu */
        width: 280px;
        background: white;
        border: 1px solid #ddd;
        border-radius: 8px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        padding: 15px;
        z-index: 1000;
        font-family: Arial, sans-serif;
    }
    .status-panel h4 {
        margin-top: 0;
        margin-bottom: 10px;
        font-size: 16px;
        color: #333;
        border-bottom: 2px solid #f0f0f0;
        padding-bottom: 8px;
    }
    .status-item {
        display: flex;
        justify-content: space-between;
        padding: 6px 0;
        border-bottom: 1px solid #f9f9f9;
        font-size: 13px;
        color: #555;
    }
    .status-item:last-child { border-bottom: none; }
    .status-count {
        font-weight: bold;
        background: #eee;
        padding: 2px 8px;
        border-radius: 10px;
        color: #333;
    }

    /* Responsividade: Esconde o painel lateral em telas pequenas para não cobrir o form */
    @media (max-width: 1200px) {
        .status-panel {
            position: static; /* Volta para o fluxo normal */
            width: 100%;
            margin-bottom: 20px;
            box-shadow: none;
        }
        .container-wrapper {
            display: flex;
            flex-direction: column-reverse; /* Poe o contador em cima ou embaixo */
        }
    }

    @media (max-width: 768px) {
        .grid { grid-template-columns: 1fr; }
        .col-2, .col-3, .col-4, .col-6, .col-12 { grid-column: span 1; }
    }
</style>

<div class="status-panel">
    <h4>📊 Resumo de Status</h4>
    <?php 
    $totalGeral = 0;
    foreach ($listaStatus as $stName): 
        // Verifica se existe contagem para este status, senão 0
        $qtd = $statsCounts[$stName] ?? 0;
        $totalGeral += $qtd;
    ?>
        <div class="status-item">
            <span><?= h($stName) ?></span>
            <span class="status-count"><?= number_format($qtd, 0, ',', '.') ?></span>
        </div>
    <?php endforeach; ?>
    
    <div class="status-item" style="margin-top:5px; padding-top:10px; border-top:2px solid #eee; font-weight:bold; color:#000;">
        <span>TOTAL GERAL</span>
        <span class="status-count" style="background:#2196F3; color:#fff;"><?= number_format($totalGeral, 0, ',', '.') ?></span>
    </div>
</div>

<div class="card section" style="max-width: 1000px; margin: 20px auto 20px 20px; padding: 25px;">
    
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
        <h2 style="margin:0;">Controle de Pastas</h2>
        <a href="index.php" style="text-decoration:none; font-size:24px; color:#999;">&times;</a>
    </div>

    <?php if ($msg): ?>
        <div class="alert <?= $msgType ?>"><?= h($msg) ?></div>
    <?php endif; ?>

    <form method="post" id="formControle">
        
        <div class="grid">
            <div class="col-3">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Patrimônio Inicial</label></div>
                <input type="number" name="patrimonio_inicial" id="pat_ini" class="form-control" required placeholder="000000">
            </div>
            
            <div class="col-3">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Patrimônio Final</label></div>
                <input type="number" name="patrimonio_final" id="pat_fim" class="form-control" required placeholder="000000">
            </div>
            
            <div class="col-2" style="display:flex; align-items:flex-end;">
                <button type="button" class="btn-search" id="btn_pesquisar" onclick="buscarDados()">PESQUISAR</button>
            </div>
            
            <div class="col-4">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Total de Patrimônio</label></div>
                <input type="text" id="total_pat" class="form-control" readonly placeholder="0">
            </div>
        </div>

        <br>

        <div class="grid">
            <div class="col-6">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Secretaria</label></div>
                <input type="text" id="view_secretaria" class="form-control" placeholder="SECRETARIA..." disabled>
            </div>
            <div class="col-3">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Empenho</label></div>
                <input type="text" id="view_empenho" class="form-control" placeholder="0000" disabled>
            </div>
            <div class="col-3">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Pasta Nº</label></div>
                <input type="text" id="view_pasta" class="form-control" placeholder="00" disabled>
            </div>
        </div>

        <br>

        <div class="grid">
            <div class="col-6">
                <select name="status" id="status_input" class="form-control" style="font-weight:bold;">
                    <option value="">SELECIONE O STATUS...</option>
                    <?php foreach ($listaStatus as $st): ?>
                        <option value="<?= h($st) ?>"><?= h($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6">
                <select name="fotos" id="fotos_input" class="form-control">
                    <option value="">SELECIONE (FOTOS)...</option>
                    <?php foreach ($listaFotos as $ft): ?>
                        <option value="<?= h($ft) ?>"><?= h($ft) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <br>
        
        <div class="grid">
             <div class="col-6">
                <select name="caixa_arquivo" id="caixa_input" class="form-control">
                    <option value="">SELECIONE A CAIXA...</option>
                    <?php foreach ($listaCaixas as $cx): ?>
                        <option value="<?= h($cx) ?>"><?= h($cx) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <br>

        <div class="grid">
            <div class="col-3">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Emissão da Pasta</label></div>
                <input type="date" id="view_emissao" class="form-control" disabled>
                </div>
            
            <div class="col-3">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Início Patrimônio</label></div>
                <input type="date" name="inicio_patrimoniamento" id="dt_inicio" class="form-control">
            </div>
            <div class="col-3">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Fim Patrimônio</label></div>
                <input type="date" name="fim_patrimoniamento" id="dt_fim" class="form-control">
            </div>
            <div class="col-3">
                <div class="label-icon"><span class="icon-plus">⊕</span> <label>Arquivado</label></div>
                <input type="date" name="data_arquivamento" id="dt_arq" class="form-control">
            </div>
        </div>

        <br>

        <div style="width:100%;">
             <textarea id="view_equipamento" class="form-control" rows="6" placeholder="Equipamento (Visualização)..." disabled style="background:#f9f9f9;"></textarea>
        </div>

        <div class="footer-actions">
            <button type="button" class="btn-blue" onclick="window.location.href='controle_pastas.php'">LIMPAR ➤</button>
            <button type="submit" class="btn-green">SALVAR</button>
        </div>

    </form>
</div>

<script>
    // 1. Função de Cálculo Total
    const iniEl = document.getElementById('pat_ini');
    const fimEl = document.getElementById('pat_fim');
    const totalEl = document.getElementById('total_pat');

    function calcTotal() {
        const i = parseInt(iniEl.value) || 0;
        const f = parseInt(fimEl.value) || 0;
        if (f >= i && i > 0) {
            totalEl.value = (f - i) + 1;
        } else {
            totalEl.value = 0;
        }
    }
    iniEl.addEventListener('input', calcTotal);
    fimEl.addEventListener('input', calcTotal);

    // 2. Função de Pesquisar (AJAX)
    function buscarDados() {
        const pat = iniEl.value;
        const btn = document.getElementById('btn_pesquisar');
        
        if (!pat) {
            alert('Digite o Patrimônio Inicial para pesquisar.');
            return;
        }

        const txtOriginal = btn.innerText;
        btn.innerText = '...';
        btn.disabled = true;

        fetch('controle_pastas.php?acao=buscar_patrimonio&patrimonio=' + pat)
            .then(response => response.json())
            .then(data => {
                if (data.sucesso) {
                    const d = data.dados;
                    
                    document.getElementById('view_secretaria').value = d.secretaria || '';
                    document.getElementById('view_empenho').value = d.empenho || '';
                    document.getElementById('view_pasta').value = d.pasta || '';
                    document.getElementById('view_equipamento').value = d.equipamento_material || '';
                    document.getElementById('view_emissao').value = d.data_lancamento || '';
                    document.getElementById('status_input').value = d.status || '';
                    document.getElementById('fotos_input').value = d.fotos || '';
                    document.getElementById('caixa_input').value = d.caixa_arquivo || '';
                    document.getElementById('dt_inicio').value = d.inicio_patrimoniamento || '';
                    document.getElementById('dt_fim').value = d.fim_patrimoniamento || '';
                    document.getElementById('dt_arq').value = d.data_arquivamento || '';

                } else {
                    alert(data.msg);
                    limparCamposView();
                }
            })
            .catch(error => {
                console.error('Erro:', error);
                alert('Erro ao buscar dados.');
            })
            .finally(() => {
                btn.innerText = txtOriginal;
                btn.disabled = false;
            });
    }

    function limparCamposView() {
        document.getElementById('view_secretaria').value = '';
        document.getElementById('view_empenho').value = '';
        document.getElementById('view_pasta').value = '';
        document.getElementById('view_emissao').value = '';
        document.getElementById('view_equipamento').value = '';
        document.getElementById('status_input').value = '';
        document.getElementById('fotos_input').value = '';
        document.getElementById('caixa_input').value = '';
        document.getElementById('dt_inicio').value = '';
        document.getElementById('dt_fim').value = '';
        document.getElementById('dt_arq').value = '';
    }
</script>

<?php render_footer(); ?>