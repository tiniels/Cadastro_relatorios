<?php
include 'conexao.php';

$sql = "SELECT * FROM empenhos ORDER BY id DESC";
$result = $conn->query($sql);

$dados = array();
while($row = $result->fetch_assoc()) {
    $dados[] = $row;
}

// Retorna JSON para o JavaScript
header('Content-Type: application/json');
echo json_encode($dados);
?>