-- 020 — Vinculo com o ERP (2026-12-09, Seu Posto)
--
-- Qual unidade do Orange e' qual empresa do ERP, e qual ficha e' qual
-- funcionario. Gravado pela carga inicial (br:erp:carga) e, depois, pela
-- sincronizacao do Orange para o ERP. Um funcionario do Orange pode ter mais
-- de um id do ERP (a mesma pessoa cadastrada em duas empresas).
CREATE TABLE IF NOT EXISTS ohrm_br_erp_vinculo (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(20) NOT NULL,           -- EMPRESA | FUNCIONARIO
  erp_id CHAR(36) NOT NULL,            -- uuid no ERP
  orange_id INT NOT NULL,              -- ohrm_subunit.id ou hs_hr_employee.emp_number
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_br_erp_vinculo (tipo, erp_id),
  KEY ix_br_erp_vinculo_orange (tipo, orange_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
