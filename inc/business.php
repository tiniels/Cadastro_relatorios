<?php
// inc/business.php
require_once __DIR__ . '/helpers.php';

function calcular_saldo(float $valores, float $valor_baixa): float {
  $saldo = $valores - $valor_baixa;
  if ($saldo < 0) $saldo = 0;
  return $saldo;
}

/**
 * Determina a CONDIÇÃO final conforme regras.
 * $baseStatus é usado em edição (sem variantes "PARCIAL").
 */
function determinar_condicao(
  int $anoEmpenho,
  int $anoEspecial,
  float $valores,
  float $valorBaixa,
  ?string $baseStatus
): string {
  $saldo = calcular_saldo($valores, $valorBaixa);

  if ($anoEmpenho === $anoEspecial) {
    $base = $baseStatus ?: 'LIQUIDADO';

    if ($base === 'ESTORNO') {
      if ($valorBaixa > 0 && $valorBaixa < $valores) return 'ESTORNO PARCIAL';
      return 'ESTORNO';
    }

    if ($base === 'PRIORIDADE') {
      if ($saldo == 0.0) return 'LIQUIDADO';
      if ($valorBaixa > 0 && $valorBaixa < $valores) return 'PRIORIDADE PARCIAL';
      return 'PRIORIDADE';
    }

    if ($saldo == 0.0) return 'LIQUIDADO';
    if (abs($saldo - $valores) < 0.00001) return 'BRANCO';
    return 'LIQUIDAÇÃO PARCIAL';
  }

  // Ano != 2026
  $base = $baseStatus ?: 'REEMPENHO LIQUIDADO';

  if ($base === 'ESTORNO') {
    if ($valorBaixa > 0 && $valorBaixa < $valores) return 'ESTORNO PARCIAL';
    return 'ESTORNO';
  }

  if ($saldo == 0.0) return 'REEMPENHO LIQUIDADO';

  if ($base === 'PRIORIDADE REEMPENHO') {
    return 'PRIORIDADE REEMPENHO';
  }

  if (abs($saldo - $valores) < 0.00001) return 'REEMPENHADO';
  return 'REEMPENHADO PARCIAL';
}

function base_status_from_condicao(int $anoEmpenho, int $anoEspecial, string $condicao): string {
  if ($anoEmpenho === $anoEspecial) {
    if (str_starts_with($condicao, 'PRIORIDADE')) return 'PRIORIDADE';
    if (str_starts_with($condicao, 'ESTORNO')) return 'ESTORNO';
    return 'LIQUIDADO';
  }
  if (str_starts_with($condicao, 'PRIORIDADE')) return 'PRIORIDADE REEMPENHO';
  if (str_starts_with($condicao, 'ESTORNO')) return 'ESTORNO';
  return 'REEMPENHO LIQUIDADO';
}
