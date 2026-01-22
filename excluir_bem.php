<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';

$pdo = db();

if (isset($_GET['id']) && is_positive_int($_GET['id'])) {
    $id = (int)$_GET['id'];
    
    try {
        // Primeiro verifica se o registro existe
        $stmt = $pdo->prepare('SELECT sequencia FROM Cadastro_Bens WHERE sequencia = ?');
        $stmt->execute([$id]);
        $registro = $stmt->fetch();
        
        if (!$registro) {
            set_flash('err', 'Registro não encontrado.');
            header('Location: lista_bens.php');
            exit;
        }
        
        // Exclui o registro
        $stmt = $pdo->prepare('DELETE FROM Cadastro_Bens WHERE sequencia = ?');
        $stmt->execute([$id]);
        
        set_flash('ok', 'Registro excluído com sucesso.');
    } catch (Exception $e) {
        set_flash('err', 'Erro ao excluir registro: ' . $e->getMessage());
    }
} else {
    set_flash('err', 'ID inválido para exclusão.');
}

header('Location: lista_bens.php');
exit;