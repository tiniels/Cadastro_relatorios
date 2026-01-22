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

$perms = $_SESSION['permissoes'] ?? [];
if (!in_array('empenhos_ver', $perms) && !in_array('contabilidade_empenho', $perms) && !in_array('admin_master', $perms)) {
    echo "<div class='card error'>Você não tem permissão para visualizar esta página.</div>";
    render_footer();
    exit;
}

// Permissões específicas para botões de ação
$podeEditar = in_array('bens_editar', $perms) || in_array('admin_master', $perms);
$podeExcluir = in_array('bens_excluir', $perms) || in_array('admin_master', $perms);

// ---------------------------------------------------------
// 2. CONFIGURAÇÃO DE COLUNAS E LÓGICA DE DADOS
// ---------------------------------------------------------
$pdo = db();

// Ordem explícita das colunas
$FIELDS = [
    'sequencia', 'equipamento_material', 'empenho', 'data_nf', 'cecam', 'n_nota',
    'valor_do_bem', 'pasta', 'data', 'categoria', 'secretaria', 'doador',
    'local', 'condicao', 'obs', 'data_lancamento', 'data_liquidado',
    'data_recebimento_nota', 'data_planilha', 'item', 'reempenho', 'status',
    'fotos', 'inicio_patrimoniamento', 'fim_patrimoniamento', 'data_arquivamento',
    'obs_pastas', 'caixa_arquivo', 'numero_processo',
];

// Labels para o cabeçalho
$LABELS = [
    'sequencia' => 'Sequência',
    'equipamento_material' => 'Equipamento / Material',
    'empenho' => 'Empenho',
    'data_nf' => 'Data N.F.',
    'cecam' => 'CECAM',
    'n_nota' => 'Nº Nota',
    'valor_do_bem' => 'Valor (R$)',
    'pasta' => 'Pasta',
    'data' => 'Data Cadastro',
    'categoria' => 'Categoria',
    'secretaria' => 'Secretaria',
    'doador' => 'Doador',
    'local' => 'Local',
    'condicao' => 'Condição',
    'obs' => 'Observações',
    'data_lancamento' => 'Data Lançamento',
    'data_liquidado' => 'Data Liquidado',
    'data_recebimento_nota' => 'Data Rec./Liq.',
    'data_planilha' => 'Data Planilha',
    'item' => 'Item',
    'reempenho' => 'Reempenho',
    'status' => 'Status',
    'fotos' => 'Fotos/Docs',
    'inicio_patrimoniamento' => 'Início Pat.',
    'fim_patrimoniamento' => 'Fim Pat.',
    'data_arquivamento' => 'Arquivamento',
    'obs_pastas' => 'OBS Pastas',
    'caixa_arquivo' => 'Caixa Arq.',
    'numero_processo' => 'Nº Processo',
];

// Validação de colunas contra o banco (evita erros SQL se coluna não existir)
try {
    $colsStmt = $pdo->query('DESCRIBE Cadastro_Bens');
    $colsRows = $colsStmt->fetchAll(PDO::FETCH_ASSOC);
    $existentes = array_flip(array_map(fn($r) => $r['Field'], $colsRows));
    $FIELDS = array_values(array_filter($FIELDS, fn($c) => isset($existentes[$c])));
} catch (Exception $e) {
    // Se der erro no DESCRIBE, segue com array vazio ou trata erro
    $FIELDS = [];
}

// Paginação
$registrosPorPagina = 10;
$paginaAtual = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$offset = ($paginaAtual - 1) * $registrosPorPagina;

// Filtros
$filtro = isset($_GET['filtro']) ? trim((string)$_GET['filtro']) : '';
$filtro_tipo = isset($_GET['filtro_tipo']) ? (string)$_GET['filtro_tipo'] : 'sequencia';

$allowedFilters = [
    'sequencia' => 'sequencia',
    'empenho' => 'empenho',
    'equipamento' => 'equipamento_material',
    'categoria' => 'categoria',
    'secretaria' => 'secretaria',
    'status' => 'status',
    'cecam' => 'cecam',
    'pasta' => 'pasta',
];

// Garante que o filtro é uma coluna válida
$filterCol = $allowedFilters[$filtro_tipo] ?? 'sequencia';

// Construção da Query
$quotedCols = implode(', ', array_map(fn($c) => "`{$c}`", $FIELDS));
$baseSql = "FROM `Cadastro_Bens`";
$whereSql = '';
$params = [];

if ($filtro !== '') {
    $whereSql = " WHERE `{$filterCol}` LIKE :filtro";
    $params[':filtro'] = "%{$filtro}%";
}

// Contagem total para paginação
$stmtCount = $pdo->prepare("SELECT COUNT(*) {$baseSql}{$whereSql}");
foreach ($params as $k => $v) $stmtCount->bindValue($k, $v, PDO::PARAM_STR);
$stmtCount->execute();
$totalRegistros = (int)$stmtCount->fetchColumn();
$totalPaginas = (int)ceil($totalRegistros / $registrosPorPagina);

// Busca dos dados
$sql = "SELECT {$quotedCols} {$baseSql}{$whereSql} ORDER BY `sequencia` DESC LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v, PDO::PARAM_STR);
$stmt->bindValue(':limit', $registrosPorPagina, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$registros = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------------
// 3. FUNÇÕES AUXILIARES DE VIEW
// ---------------------------------------------------------
function is_date_like(string $col): bool {
    return in_array($col, [
        'data_nf','data','data_lancamento','data_liquidado','data_recebimento_nota','data_planilha',
        'inicio_patrimoniamento','fim_patrimoniamento','data_arquivamento'
    ], true);
}

function fmt_cell(string $col, $val): string {
    if ($val === null || $val === '') return '-';

    // Valores monetários
    if (in_array($col, ['valor_do_bem'], true) && is_numeric($val)) {
        return 'R$ ' . number_format((float)$val, 2, ',', '.');
    }

    // Datas
    if (is_date_like($col) && is_string($val)) {
        $ts = strtotime($val);
        if ($ts !== false) {
            return date('d/m/Y', $ts);
        }
        return h($val);
    }

    // Links de Fotos
    if ($col === 'fotos' && is_string($val)) {
        $v = trim($val);
        if (preg_match('~^https?://~i', $v)) {
            return '<a href="' . h($v) . '" target="_blank" rel="noopener">Abrir</a>';
        }
        return h($v);
    }

    return h((string)$val);
}

// ---------------------------------------------------------
// 4. VISUALIZAÇÃO (HTML)
// ---------------------------------------------------------
render_header('Lista de Bens Patrimoniais');
?>

<style>
/* CSS Específico para esta página */
.container-lista { max-width: 100%; margin: 0 auto; }
.table-container { overflow-x: auto; margin-bottom: 20px; border: 1px solid #e5e7eb; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }

/* Tabela com muitas colunas */
table.data-table { width: 100%; border-collapse: collapse; min-width: 2000px; /* Força scroll horizontal */ font-size: 0.9rem; }
table.data-table th, table.data-table td { padding: 10px 12px; text-align: left; border-bottom: 1px solid #e5e7eb; white-space: nowrap; }
table.data-table th { background-color: #f3f4f6; font-weight: 600; color: #1f2937; position: sticky; top: 0; z-index: 10; box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
table.data-table tr:hover { background-color: #f9fafb; }

.cell-truncate { max-width: 250px; overflow: hidden; text-overflow: ellipsis; }

.actions-cell { display: flex; gap: 8px; position: sticky; right: 0; background: #fff; border-left: 1px solid #e5e7eb; padding: 8px; z-index: 5; }
tr:hover .actions-cell { background: #f9fafb; }
th.actions-header { position: sticky; right: 0; z-index: 20; background-color: #f3f4f6; border-left: 1px solid #e5e7eb; text-align: center; }

.btn-small { padding: 4px 10px; font-size: 13px; }
.filter-section { background-color: #fff; padding: 20px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #e5e7eb; box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
.filter-row { display: flex; gap: 15px; flex-wrap: wrap; align-items: end; }
.filter-row > div { flex: 1; min-width: 200px; }

.pagination { display: flex; justify-content: center; gap: 5px; margin-top: 20px; flex-wrap: wrap; }
.pagination a, .pagination span { padding: 8px 12px; border: 1px solid #e5e7eb; border-radius: 6px; text-decoration: none; color: #374151; background: #fff; }
.pagination a:hover { background-color: #f3f4f6; }
.pagination .active { background-color: #2563eb; color: #fff; border-color: #2563eb; }
</style>

<div class="container-lista">
  <div class="card" style="margin-bottom: 20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;gap:12px;flex-wrap:wrap;">
      <h2 style="margin:0; color:#1e293b;">Lista de Bens Patrimoniais</h2>
      <?php if ($podeEditar): ?>
        <a href="bens.php?novo=1" class="btn btn-primary">+ Novo Bem</a>
      <?php endif; ?>
    </div>

    <div class="filter-section">
      <h3 style="margin-top:0;margin-bottom:15px;font-size:1.1rem;color:#1e293b;">Filtrar Registros</h3>
      <form method="get" class="filter-row">
        <div>
          <label for="filtro_tipo" style="display:block;margin-bottom:5px;font-weight:500;">Tipo de Filtro:</label>
          <select id="filtro_tipo" name="filtro_tipo" style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;">
            <option value="sequencia" <?= $filtro_tipo === 'sequencia' ? 'selected' : '' ?>>Sequência</option>
            <option value="empenho" <?= $filtro_tipo === 'empenho' ? 'selected' : '' ?>>Empenho</option>
            <option value="equipamento" <?= $filtro_tipo === 'equipamento' ? 'selected' : '' ?>>Equipamento/Material</option>
            <option value="categoria" <?= $filtro_tipo === 'categoria' ? 'selected' : '' ?>>Categoria</option>
            <option value="secretaria" <?= $filtro_tipo === 'secretaria' ? 'selected' : '' ?>>Secretaria</option>
            <option value="status" <?= $filtro_tipo === 'status' ? 'selected' : '' ?>>Status</option>
            <option value="cecam" <?= $filtro_tipo === 'cecam' ? 'selected' : '' ?>>CECAM</option>
            <option value="pasta" <?= $filtro_tipo === 'pasta' ? 'selected' : '' ?>>Pasta</option>
          </select>
        </div>
        <div>
          <label for="filtro" style="display:block;margin-bottom:5px;font-weight:500;">Valor:</label>
          <input type="text" id="filtro" name="filtro" value="<?= h($filtro) ?>"
                 style="width:100%;padding:8px;border-radius:6px;border:1px solid #d1d5db;"
                 placeholder="Digite para buscar...">
        </div>
        <div style="display:flex;align-items:end;gap:10px; flex: 0 1 auto;">
          <button type="submit" class="btn btn-primary" style="height:42px;">Filtrar</button>
          <?php if ($filtro !== ''): ?>
            <a href="lista_bens.php" class="btn secondary" style="height:42px; display:inline-flex; align-items:center;">Limpar</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <div class="table-container">
      <table class="data-table">
        <thead>
          <tr>
            <?php foreach ($FIELDS as $c): ?>
              <th><?= h($LABELS[$c] ?? $c) ?></th>
            <?php endforeach; ?>
            <th class="actions-header">Ações</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($registros) > 0): ?>
            <?php foreach ($registros as $registro): ?>
              <tr>
                <?php foreach ($FIELDS as $c): ?>
                  <?php $v = $registro[$c] ?? null; ?>
                  <td class="cell-truncate" title="<?= h((string)($v ?? '')) ?>"><?= fmt_cell($c, $v) ?></td>
                <?php endforeach; ?>
                
                <td class="actions-cell">
                  <?php if ($podeEditar): ?>
                    <a href="bens.php?sequencia=<?= h($registro['sequencia'] ?? '') ?>" class="btn btn-primary btn-small">Editar</a>
                  <?php endif; ?>
                  
                  <?php if ($podeExcluir): ?>
                    <a href="excluir_bem.php?id=<?= h($registro['sequencia'] ?? '') ?>" class="btn btn-delete btn-small"
                       onclick="return confirm('Tem certeza que deseja excluir o bem sequencia <?= h($registro['sequencia']) ?>?');">Excluir</a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="<?= count($FIELDS) + 1 ?>" style="text-align:center;padding:30px;color:#6b7280;">
                <?= $filtro !== '' ? 'Nenhum registro encontrado para a busca.' : 'Nenhum bem patrimonial cadastrado.' ?>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPaginas > 1): ?>
      <div class="pagination">
        <?php if ($paginaAtual > 1): ?>
          <a href="?pagina=<?= $paginaAtual - 1 ?>&filtro=<?= h($filtro) ?>&filtro_tipo=<?= h($filtro_tipo) ?>">&laquo; Anterior</a>
        <?php endif; ?>

        <?php 
        // Lógica simples de paginação (mostra vizinhos)
        $range = 2;
        for ($i = 1; $i <= $totalPaginas; $i++): 
            if ($i == 1 || $i == $totalPaginas || ($i >= $paginaAtual - $range && $i <= $paginaAtual + $range)):
        ?>
            <?php if ($i == $paginaAtual): ?>
              <span class="active"><?= $i ?></span>
            <?php else: ?>
              <a href="?pagina=<?= $i ?>&filtro=<?= h($filtro) ?>&filtro_tipo=<?= h($filtro_tipo) ?>"><?= $i ?></a>
            <?php endif; ?>
        <?php elseif ($i == $paginaAtual - $range - 1 || $i == $paginaAtual + $range + 1): ?>
            <span>...</span>
        <?php endif; endfor; ?>

        <?php if ($paginaAtual < $totalPaginas): ?>
          <a href="?pagina=<?= $paginaAtual + 1 ?>&filtro=<?= h($filtro) ?>&filtro_tipo=<?= h($filtro_tipo) ?>">Próxima &raquo;</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php render_footer(); ?>