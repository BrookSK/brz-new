-- Envio de e-mails para clientes (/admin/envio-emails): envios, fila com limite por hora,
-- modelos salvos, descadastros e configuração.
-- O EmailMassaService também cria as tabelas sozinho (CREATE TABLE IF NOT EXISTS) se esta migration não rodar.

CREATE TABLE IF NOT EXISTS email_massa_envios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chave VARCHAR(64) NOT NULL,
    assunto VARCHAR(255) NOT NULL,
    conteudo MEDIUMTEXT NOT NULL,
    destino VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'enviando',
    total INT NOT NULL DEFAULT 0,
    criado_por INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    concluido_em DATETIME NULL,
    UNIQUE KEY uniq_chave (chave),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_massa_fila (
    id INT AUTO_INCREMENT PRIMARY KEY,
    envio_id INT NOT NULL,
    usuario_id INT NOT NULL,
    email VARCHAR(190) NOT NULL,
    nome VARCHAR(255) NULL,
    suite VARCHAR(30) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pendente',
    tentativas INT NOT NULL DEFAULT 0,
    erro VARCHAR(500) NULL,
    tentado_em DATETIME NULL,
    enviado_em DATETIME NULL,
    UNIQUE KEY uniq_envio_email (envio_id, email),
    KEY idx_status (status, envio_id),
    KEY idx_tentado (tentado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_massa_modelos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    assunto VARCHAR(255) NOT NULL,
    conteudo MEDIUMTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_massa_descadastros (
    email VARCHAR(190) NOT NULL PRIMARY KEY,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_massa_config (
    chave VARCHAR(60) NOT NULL PRIMARY KEY,
    valor VARCHAR(500) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
