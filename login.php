<?php
// login.php
session_start();

// Carrega as configurações do banco
require_once __DIR__ . '/config.php';

// ---------------------------------------------------------
// CORREÇÃO: VERIFICAÇÃO SE JÁ ESTÁ LOGADO
// ---------------------------------------------------------
// Se o usuário JÁ estiver logado, não precisa ver o login, manda direto para o adm
if (isset($_SESSION['logado']) && $_SESSION['logado'] === true) {
    header("Location: https://admgestaodepatrimonio.santanadeparnaiba.sp.gov.br/adm/login.php");
    exit;
}

// ---------------------------------------------------------
// PROCESSAMENTO DO FORMULÁRIO
// ---------------------------------------------------------
$erro = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $usuario = trim($_POST['usuario']);
    $senha = $_POST['senha'];

    if (empty($usuario) || empty($senha)) {
        $erro = "Por favor, preencha todos os campos.";
    } else {
        // Query preparada
        $stmt = $conn->prepare("SELECT id, nome_completo, senha, permissoes FROM usuarios_admin WHERE usuario = ?");
        $stmt->bind_param("s", $usuario);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            if (password_verify($senha, $row['senha'])) {
                // SUCESSO
                $_SESSION['logado'] = true;
                $_SESSION['usuario_id'] = $row['id'];
                $_SESSION['nome_completo'] = $row['nome_completo'];
                
                // Decodifica permissões (com verificação de erro caso seja nulo)
                $_SESSION['permissoes'] = !empty($row['permissoes']) ? json_decode($row['permissoes'], true) : []; 
                
                header("Location: adm.php");
                exit;
            } else {
                $erro = "Senha incorreta.";
            }
        } else {
            $erro = "Usuário não encontrado.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Login - Acesso Restrito</title>
</head>
<body>
    <?php if(!empty($erro)) echo "<p style='color:red'>$erro</p>"; ?>
    
    <form method="POST" action="">
        <input type="text" name="usuario" placeholder="Usuário" required>
        <input type="password" name="senha" placeholder="Senha" required>
        <button type="submit">Entrar</button>
    </form>
</body>
</html>