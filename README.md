# Cadastro de Empenho (PHP 8 + MySQL) — UI em Português

Este projeto implementa:
- Lookup por EMPENHO + ANO (abre edição se existir, ou cadastro novo se não existir)
- Formulário de cadastro/edição com regras de negócio (ANO 2026 vs outros anos)
- Lista em formato “planilha” com filtros e link “Editar”
- Exportação CSV (com filtros) usando separador `;` e BOM UTF-8 (compatível com Excel)

## Requisitos
- PHP 8.x
- MySQL 8.x (ou 5.7+)
- Extensão PDO MySQL habilitada

## Instalação do banco
1) Execute `sql/schema.sql` no MySQL.

2) Configure as credenciais do banco em `inc/config.php`.

## Rodar localmente
No diretório do projeto:
```bash
php -S localhost:8000
```
Acesse:
- http://localhost:8000/index.php

## Páginas
- `index.php` — Busca/lookup de Empenho + Ano
- `empenho.php` — Cadastro/Edição
- `lista.php` — Lista + filtros + Exportar CSV
- `exportar_csv.php` — Download CSV (respeita filtros da lista)

## Notas
- “Mês Lançamento” e “Mês Liquidado” são armazenados como o 1º dia do mês no MySQL.
- SALDO é sempre calculado no backend: `valores - valor_baixa`.
- CONDIÇÃO é calculada no backend conforme regras.
