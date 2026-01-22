<?php
$host = "192.168.200.217";
$user = "usuario_app";      // Seu usuário do MySQL
$pass = "senha_forte";          // Sua senha do MySQL
$dbname = "geral";

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("Falha na conexão: " . $conn->connect_error);
}

// Garante que acentos (Cedilha, Tildes) funcionem
$conn->set_charset("utf8mb4");
?>