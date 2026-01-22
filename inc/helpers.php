<?php
// inc/helpers.php

function h(?string $s): string {
  return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function start_session(): void {
  if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
  }
}

function set_flash(string $type, string $message): void {
  start_session();
  $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
  start_session();
  if (!isset($_SESSION['flash'])) return null;
  $f = $_SESSION['flash'];
  unset($_SESSION['flash']);
  return $f;
}

// Aceita "1234.56" ou "1.234,56" ou "1234,56"
function parse_money(?string $input): ?float {
  if ($input === null) return null;
  $s = trim($input);
  if ($s === '') return null;

  $s = str_replace([' ', 'R$', 'r$'], '', $s);

  if (strpos($s, ',') !== false) {
    $s = str_replace('.', '', $s);
    $s = str_replace(',', '.', $s);
  }

  if (!is_numeric($s)) return null;
  return (float)$s;
}

function format_money(?float $v): string {
  if ($v === null) return '';
  return number_format($v, 2, ',', '.');
}

function format_date_br(?string $ymd): string {
  if (!$ymd) return '';
  $dt = DateTime::createFromFormat('Y-m-d', $ymd);
  return $dt ? $dt->format('d/m/Y') : '';
}

// DATE armazenado como 1º dia do mês -> MM/AAAA
function format_month_br(?string $ymd): string {
  if (!$ymd) return '';
  $dt = DateTime::createFromFormat('Y-m-d', $ymd);
  return $dt ? $dt->format('m/Y') : '';
}

// Para input type="month" -> YYYY-MM
function month_input_value(?string $ymd): string {
  if (!$ymd) return '';
  $dt = DateTime::createFromFormat('Y-m-d', $ymd);
  return $dt ? $dt->format('Y-m') : '';
}

// Aceita "YYYY-MM" ou "MM/AAAA" e retorna "YYYY-MM-01"
function parse_month_to_date(?string $input): ?string {
  if ($input === null) return null;
  $s = trim($input);
  if ($s === '') return null;

  if (preg_match('/^\d{4}-\d{2}$/', $s)) {
    [$y, $m] = explode('-', $s);
  } elseif (preg_match('/^\d{2}\/\d{4}$/', $s)) {
    [$m, $y] = explode('/', $s);
  } else {
    return null;
  }

  $y = (int)$y; $m = (int)$m;
  if ($m < 1 || $m > 12) return null;
  if ($y < 1900 || $y > 2100) return null;

  return sprintf('%04d-%02d-01', $y, $m);
}

// Aceita "YYYY-MM-DD" ou "DD/MM/AAAA"
function parse_date(?string $input): ?string {
  if ($input === null) return null;
  $s = trim($input);
  if ($s === '') return null;

  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
    $dt = DateTime::createFromFormat('Y-m-d', $s);
    return $dt ? $dt->format('Y-m-d') : null;
  }
  if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $s)) {
    $dt = DateTime::createFromFormat('d/m/Y', $s);
    return $dt ? $dt->format('Y-m-d') : null;
  }
  return null;
}

function is_positive_int($v): bool {
  return is_numeric($v) && (int)$v > 0 && (string)(int)$v === (string)$v;
}
