<?php
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo 'Método não permitido.';
  exit;
}

$token = $_POST['_csrf'] ?? null;
if (!csrf_validate($token)) {
  set_flash('err', 'Falha de segurança: token inválido. Atualize a página e tente novamente.');
  header('Location: lista.php');
  exit;
}

$empenho = trim($_POST['empenho'] ?? '');
$ano = trim($_POST['ano_empenho'] ?? '');
$retorno = trim($_POST['retorno'] ?? 'lista.php');

if (!is_positive_int($empenho) || !preg_match('/^\d{4}$/', $ano)) {
  set_flash('err', 'Parâmetros inválidos para exclusão.');
  header('Location: lista.php');
  exit;
}

// Evita open redirect (permitir apenas destinos internos conhecidos)
if (!preg_match('/^(index|lista|empenho)\.php(\?.*)?$/', $retorno)) {
  $retorno = 'lista.php';
}

try {
  $pdo = db();
  $stmt = $pdo->prepare('DELETE FROM empenhos WHERE empenho = ? AND ano_empenho = ?');
  $stmt->execute([(int)$empenho, (int)$ano]);

  if ($stmt->rowCount() > 0) {
    set_flash('ok', 'Registro excluído com sucesso.');
  } else {
    set_flash('warn', 'Nenhum registro foi excluído (talvez já tenha sido removido).');
  }
} catch (Throwable $e) {
  set_flash('err', 'Erro ao excluir: ' . $e->getMessage());
  $retorno = 'lista.php';
}

header('Location: ' . $retorno);
exit;
