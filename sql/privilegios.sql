-- Criar previamente a conta metro_app@localhost com uma senha aleatória.
-- Ajustar o nome do esquema e o endereço da conta à instalação.
GRANT SELECT, INSERT, DELETE, UPDATE (nome,email,password_hash) ON metro_porto.users TO 'metro_app'@'localhost';
GRANT SELECT, INSERT, DELETE ON metro_porto.password_resets TO 'metro_app'@'localhost';
GRANT SELECT, INSERT, DELETE, UPDATE (nome,numero,linha,turno,estado,ficheiro) ON metro_porto.maquinistas TO 'metro_app'@'localhost';
GRANT SELECT, INSERT, DELETE ON metro_porto.escalas TO 'metro_app'@'localhost';
GRANT SELECT, INSERT ON metro_porto.atividade TO 'metro_app'@'localhost';
GRANT SELECT, INSERT, UPDATE (lida) ON metro_porto.notificacoes TO 'metro_app'@'localhost';
GRANT SELECT, INSERT ON metro_porto.noticias TO 'metro_app'@'localhost';
GRANT SELECT ON metro_porto.horarios TO 'metro_app'@'localhost';
GRANT SELECT ON metro_porto.modelos TO 'metro_app'@'localhost';
GRANT SELECT, INSERT ON metro_porto.operacoes TO 'metro_app'@'localhost';
GRANT SELECT, INSERT, DELETE, UPDATE (encrypted_key,updated_by,updated_at) ON metro_porto.chat_settings TO 'metro_app'@'localhost';
