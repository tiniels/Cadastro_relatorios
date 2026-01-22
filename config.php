<?php
// config.php

// Definições do Banco
$servername = "192.168.200.217";
$username   = "usuario_app";
$password   = "senha_forte";
$dbname     = "geral";

// Criação da conexão
$conn = new mysqli($servername, $username, $password, $dbname);

// Configura charset para evitar problemas de acentuação
$conn->set_charset("utf8mb4");

// Verifica erros
if ($conn->connect_error) {
    // Em produção, evite exibir o erro detalhado para o usuário, use logs.
    die("Erro de conexão com o banco de dados.");
}
?>