CREATE DATABASE IF NOT EXISTS metro_porto CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE metro_porto;
CREATE TABLE users(id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(80) NOT NULL, email VARCHAR(120) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, role VARCHAR(20) NOT NULL DEFAULT 'maquinista', maquinista_id INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE password_resets(id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, token_hash CHAR(64) NOT NULL, expires DATETIME NOT NULL, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE);
CREATE TABLE maquinistas(id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(80) NOT NULL, numero VARCHAR(10) NOT NULL UNIQUE, linha CHAR(1) NOT NULL, turno VARCHAR(10) NOT NULL, estado VARCHAR(10) NOT NULL, ficheiro VARCHAR(40) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE noticias(id INT AUTO_INCREMENT PRIMARY KEY, titulo VARCHAR(150) NOT NULL, texto TEXT NOT NULL, data TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE horarios(id INT AUTO_INCREMENT PRIMARY KEY, linha CHAR(1) NOT NULL, percurso VARCHAR(120) NOT NULL, primeiro TIME NOT NULL, ultimo TIME NOT NULL, frequencia VARCHAR(40) NOT NULL);
CREATE TABLE modelos(id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(80) NOT NULL, fabricante VARCHAR(80) NOT NULL, descricao TEXT NOT NULL);
CREATE TABLE notificacoes(id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, mensagem VARCHAR(255) NOT NULL, lida TINYINT DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE);
CREATE TABLE atividade(id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, acao VARCHAR(255) NOT NULL, ip VARCHAR(45), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE chat_settings(id TINYINT UNSIGNED NOT NULL PRIMARY KEY, encrypted_key TEXT NOT NULL, updated_by INT NOT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO noticias(titulo,texto) VALUES('Bem-vindo ao site do Metro do Porto','Notícia de exemplo. Edita ou acrescenta notícias no painel de gestão.');
INSERT INTO horarios(linha,percurso,primeiro,ultimo,frequencia) VALUES
('A','Estádio do Dragão ⇄ Sr. de Matosinhos','06:00','01:00','6-15 min (EXEMPLO)'),
('B','Estádio do Dragão ⇄ Póvoa de Varzim','06:00','01:00','10-30 min (EXEMPLO)'),
('C','Campanhã ⇄ ISMAI','06:00','01:00','10-20 min (EXEMPLO)'),
('D','Hospital S. João ⇄ Santo Ovídio','06:00','01:00','6-15 min (EXEMPLO)'),
('E','Trindade ⇄ Aeroporto','06:00','01:00','10-30 min (EXEMPLO)'),
('F','Fânzeres ⇄ Senhor de Matosinhos','06:00','01:00','10-20 min (EXEMPLO)');
INSERT INTO modelos(nome,fabricante,descricao) VALUES('Eurotram','Bombardier','Veículo de piso baixo parcial usado desde a abertura da rede. Confirma e completa os dados técnicos.');
