<?php
// CONFIGURAÇÕES
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(300); 

include 'conexao.php';

if (isset($_FILES['arquivo_csv'])) {
    $arquivo = $_FILES['arquivo_csv']['tmp_name'];
    
    if (($handle = fopen($arquivo, "r")) !== FALSE) {
        
        // Pula cabeçalho
        fgetcsv($handle, 1000, ";"); 
        
        $sucessos = 0;
        $erros = 0;
        $linha_atual = 1; 

        echo "<h3>Relatório de Importação:</h3>";

        while (($data = fgetcsv($handle, 1000, ";")) !== FALSE) {
            $linha_atual++;
            if(count($data) < 6) continue;

            // =================================================================
            // 1. DADOS DO EXCEL
            // =================================================================
            $empenho    = $conn->real_escape_string(mb_convert_encoding($data[0], "UTF-8", "Windows-1252"));
            $fornecedor = $conn->real_escape_string(mb_convert_encoding($data[1], "UTF-8", "Windows-1252"));
            $processo   = $conn->real_escape_string(mb_convert_encoding($data[4], "UTF-8", "Windows-1252"));
            $categoria  = $conn->real_escape_string(mb_convert_encoding($data[5], "UTF-8", "Windows-1252"));

            // --- CORREÇÃO DO VALOR (Removendo R$) ---
            $valor_br = trim($data[2]);
            // Remove: "R$", "r$", "pontos de milhar" e "espaços vazios"
            $valor_sem_texto = str_ireplace(['R$', ' ', '.'], '', $valor_br);
            // Troca a vírgula final por ponto
            $valor = str_replace(',', '.', $valor_sem_texto);
            
            // Tratamento da Data
            $data_origem = trim($data[3]);
            if (!preg_match('/^[0-9]/', $data_origem)) {
                $dt_emp = date('Y-m-d');
                $ano_emp = date('Y');
            } else {
                $objData = DateTime::createFromFormat('d/m/Y', $data_origem);
                if ($objData) {
                    $dt_emp = $objData->format('Y-m-d');
                    $ano_emp = $objData->format('Y');
                } else {
                    $dt_emp = date('Y-m-d');
                    $ano_emp = date('Y');
                }
            }

            // =================================================================
            // 2. DADOS AUTOMÁTICOS
            // =================================================================
            
            $saldo_nao_liquidado = $valor; 
            $data_lancamento = $dt_emp;    
            $condicao = '1';               
            
            // Colunas extras
            $data_planilha = date('Y-m-d'); 
            $num_contrato = "0";
            $num_reempenho = "0";

            // =================================================================
            // 3. GRAVAÇÃO NO BANCO
            // =================================================================
            $sql = "INSERT INTO empenhos (
                        empenho, 
                        fornecedor, 
                        valores, 
                        dt_emp, 
                        ano_empenho, 
                        proc_adm, 
                        conta_categoria,
                        saldo_de_nao_liquidados, 
                        data_lancamento, 
                        condicao,
                        
                        data_do_lancamento_na_planilha,
                        numero_do_contrato,
                        numero_do_reempenho
                    ) 
                    VALUES (
                        '$empenho', 
                        '$fornecedor', 
                        '$valor', 
                        '$dt_emp', 
                        '$ano_emp', 
                        '$processo', 
                        '$categoria',
                        '$saldo_nao_liquidado', 
                        '$data_lancamento', 
                        '$condicao',
                        
                        '$data_planilha',
                        '$num_contrato',
                        '$num_reempenho'
                    )";
            
            try {
                if ($conn->query($sql) === TRUE) {
                    $sucessos++;
                }
            } catch (mysqli_sql_exception $e) {
                $erros++;
                echo "<div style='color: red; border: 1px solid red; padding: 10px; margin: 5px; font-family: Arial;'>";
                echo "<strong>ERRO NA LINHA $linha_atual:</strong> " . $e->getMessage();
                echo "<br>Valor tentado: '$valor' (Original: '$valor_br')";
                echo "</div>";
                exit; 
            }
        }
        
        fclose($handle);
        
        if ($erros == 0) {
             echo "<script>alert('Sucesso! $sucessos registros importados.'); window.location.href='index1.php';</script>";
        }
    }
}
?>