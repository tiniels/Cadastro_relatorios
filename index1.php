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
if (!in_array('empenhos_ver', $perms) && !in_array('contabilidade_empenhor', $perms) && !in_array('admin_master', $perms)) {
    echo "<div class='card error'>Você não tem permissão para visualizar esta página.</div>";
    render_footer();
    exit;
}

// ---------------------------------------------------------
// 4. INÍCIO DA VISUALIZAÇÃO
// ---------------------------------------------------------
render_header('Painel de Empenhos'); 
?>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
    /* Ajustes para não quebrar o layout padrão do admin */
    .conteudo-extra { background-color: #f8f9fa; padding: 20px; border-radius: 8px; }
    .card-custom { box-shadow: 0 4px 6px rgba(0,0,0,0.1); border: none; margin-bottom: 20px; }
    .valor-monetario { font-weight: bold; color: #2ecc71; }
</style>

<div class="conteudo-extra">
    <h2 class="mb-4 text-center">Gerenciamento de Empenhos</h2>

    <div class="card card-custom">
        <div class="card-body">
            <h5 class="card-title">Importar Dados do Excel</h5>
            <p class="text-muted small">Salve sua planilha organizada como CSV (separado por ponto e vírgula) e envie abaixo.</p>
            <form action="importar.php" method="POST" enctype="multipart/form-data" class="d-flex gap-2">
                <input type="file" name="arquivo_csv" class="form-control" required accept=".csv">
                <button type="submit" class="btn btn-primary">Importar CSV</button>
            </form>
        </div>
    </div>

    <div class="card card-custom">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover table-striped">
                    <thead class="table-dark">
                        <tr>
                            <th>Empenho</th>
                            <th>Data</th>
                            <th>Fornecedor</th>
                            <th>Categoria</th>
                            <th>Processo</th>
                            <th>Valor (R$)</th>
                        </tr>
                    </thead>
                    <tbody id="tabela-corpo">
                        <tr><td colspan="6" class="text-center">Carregando dados...</td></tr>
                    </tbody>
                    <tfoot>
                        <tr class="table-secondary">
                            <td colspan="5" class="text-end fw-bold">TOTAL:</td>
                            <td id="total-valor" class="fw-bold">R$ 0,00</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    // Função para formatar moeda BRL
    const formatarMoeda = (valor) => {
        return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(valor);
    }

    // Carregar dados assim que a página abrir
    document.addEventListener("DOMContentLoaded", () => {
        // Certifique-se que o arquivo 'dados.php' também verifica a sessão do usuário!
        fetch('dados.php')
            .then(response => {
                if (!response.ok) throw new Error('Erro na rede');
                return response.json();
            })
            .then(data => {
                const tbody = document.getElementById('tabela-corpo');
                tbody.innerHTML = ''; // Limpa o "Carregando..."
                
                let total = 0;

                if(data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center">Nenhum registro encontrado.</td></tr>';
                    return;
                }

                data.forEach(item => {
                    const tr = document.createElement('tr');
                    
                    // Somar total (Garante que é float)
                    total += parseFloat(item.valor || 0);

                    tr.innerHTML = `
                        <td>${item.numero_empenho}</td>
                        <td>${item.data_empenho}</td>
                        <td>${item.fornecedor}</td>
                        <td class="small text-muted">${item.categoria}</td>
                        <td>${item.processo_adm}</td>
                        <td class="valor-monetario">${formatarMoeda(item.valor)}</td>
                    `;
                    tbody.appendChild(tr);
                });

                // Atualizar o Total no rodapé
                document.getElementById('total-valor').innerText = formatarMoeda(total);
            })
            .catch(error => {
                console.error('Erro:', error);
                document.getElementById('tabela-corpo').innerHTML = 
                    '<tr><td colspan="6" class="text-center text-danger">Erro ao carregar dados. Verifique se você está logado.</td></tr>';
            });
    });
</script>

<?php render_footer(); ?>