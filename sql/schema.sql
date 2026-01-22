-- Schema: Cadastro de Empenho (MySQL)
-- Charset recomendado: utf8mb4
CREATE DATABASE IF NOT EXISTS cadastro_empenho
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE geral;

CREATE TABLE IF NOT EXISTS empenhos (
  empenho INT NOT NULL,
  ano_empenho INT NOT NULL,

  fornecedor VARCHAR(255) NOT NULL,
  valores DECIMAL(10,2) NOT NULL,
  dt_emp DATE NOT NULL,
  proc_adm VARCHAR(255) NOT NULL,

  valor_baixa DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  saldo_de_nao_liquidados DECIMAL(10,2) NOT NULL,

  conta_categoria VARCHAR(255) NOT NULL,

  obs TEXT NULL,

  -- Mês/Ano (MM/AAAA) armazenado como primeiro dia do mês
  data_lancamento DATE NOT NULL,
  data_liquidado DATE NULL,

  condicao VARCHAR(50) NOT NULL,

  -- Data do registro no sistema (não deve mudar em edições)
  data_do_lancamento_na_planilha DATE NOT NULL,

  numero_do_contrato VARCHAR(50) NULL,
  numero_do_reempenho INT NULL,

  PRIMARY KEY (empenho, ano_empenho),
  INDEX idx_ano (ano_empenho),
  INDEX idx_fornecedor (fornecedor),
  INDEX idx_condicao (condicao)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS despesas_liquidadas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ano SMALLINT NOT NULL,
  mes TINYINT NOT NULL,
  empenho INT NOT NULL,
  valor_liquidado DECIMAL(15,2) NOT NULL,
  UNIQUE KEY uniq_mes_empenho (ano, mes, empenho)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
