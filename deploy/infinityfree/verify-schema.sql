-- Read-only. Select the destination database in phpMyAdmin first.
-- No application rows or credentials are selected. Every result must be OK.
SELECT DATABASE() AS selected_database;
SELECT expected.table_name, expected.column_name,
       CASE WHEN actual.COLUMN_NAME IS NULL THEN 'MISSING' ELSE 'OK' END AS status
FROM (
  SELECT 'users' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'users' AS table_name, 'nome' AS column_name
  UNION ALL SELECT 'users' AS table_name, 'email' AS column_name
  UNION ALL SELECT 'users' AS table_name, 'password_hash' AS column_name
  UNION ALL SELECT 'users' AS table_name, 'role' AS column_name
  UNION ALL SELECT 'users' AS table_name, 'maquinista_id' AS column_name
  UNION ALL SELECT 'users' AS table_name, 'created_at' AS column_name
  UNION ALL SELECT 'password_resets' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'password_resets' AS table_name, 'user_id' AS column_name
  UNION ALL SELECT 'password_resets' AS table_name, 'token_hash' AS column_name
  UNION ALL SELECT 'password_resets' AS table_name, 'expires' AS column_name
  UNION ALL SELECT 'maquinistas' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'maquinistas' AS table_name, 'nome' AS column_name
  UNION ALL SELECT 'maquinistas' AS table_name, 'numero' AS column_name
  UNION ALL SELECT 'maquinistas' AS table_name, 'linha' AS column_name
  UNION ALL SELECT 'maquinistas' AS table_name, 'turno' AS column_name
  UNION ALL SELECT 'maquinistas' AS table_name, 'estado' AS column_name
  UNION ALL SELECT 'maquinistas' AS table_name, 'ficheiro' AS column_name
  UNION ALL SELECT 'maquinistas' AS table_name, 'created_at' AS column_name
  UNION ALL SELECT 'noticias' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'noticias' AS table_name, 'titulo' AS column_name
  UNION ALL SELECT 'noticias' AS table_name, 'texto' AS column_name
  UNION ALL SELECT 'noticias' AS table_name, 'data' AS column_name
  UNION ALL SELECT 'horarios' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'horarios' AS table_name, 'linha' AS column_name
  UNION ALL SELECT 'horarios' AS table_name, 'percurso' AS column_name
  UNION ALL SELECT 'horarios' AS table_name, 'primeiro' AS column_name
  UNION ALL SELECT 'horarios' AS table_name, 'ultimo' AS column_name
  UNION ALL SELECT 'horarios' AS table_name, 'frequencia' AS column_name
  UNION ALL SELECT 'modelos' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'modelos' AS table_name, 'nome' AS column_name
  UNION ALL SELECT 'modelos' AS table_name, 'fabricante' AS column_name
  UNION ALL SELECT 'modelos' AS table_name, 'descricao' AS column_name
  UNION ALL SELECT 'notificacoes' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'notificacoes' AS table_name, 'user_id' AS column_name
  UNION ALL SELECT 'notificacoes' AS table_name, 'mensagem' AS column_name
  UNION ALL SELECT 'notificacoes' AS table_name, 'lida' AS column_name
  UNION ALL SELECT 'notificacoes' AS table_name, 'created_at' AS column_name
  UNION ALL SELECT 'atividade' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'atividade' AS table_name, 'user_id' AS column_name
  UNION ALL SELECT 'atividade' AS table_name, 'acao' AS column_name
  UNION ALL SELECT 'atividade' AS table_name, 'ip' AS column_name
  UNION ALL SELECT 'atividade' AS table_name, 'created_at' AS column_name
  UNION ALL SELECT 'chat_settings' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'chat_settings' AS table_name, 'encrypted_key' AS column_name
  UNION ALL SELECT 'chat_settings' AS table_name, 'updated_by' AS column_name
  UNION ALL SELECT 'chat_settings' AS table_name, 'updated_at' AS column_name
  UNION ALL SELECT 'escalas' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'escalas' AS table_name, 'maquinista_id' AS column_name
  UNION ALL SELECT 'escalas' AS table_name, 'data' AS column_name
  UNION ALL SELECT 'escalas' AS table_name, 'linha' AS column_name
  UNION ALL SELECT 'escalas' AS table_name, 'inicio' AS column_name
  UNION ALL SELECT 'escalas' AS table_name, 'fim' AS column_name
  UNION ALL SELECT 'operacoes' AS table_name, 'id' AS column_name
  UNION ALL SELECT 'operacoes' AS table_name, 'user_id' AS column_name
  UNION ALL SELECT 'operacoes' AS table_name, 'nome' AS column_name
  UNION ALL SELECT 'operacoes' AS table_name, 'linha' AS column_name
  UNION ALL SELECT 'operacoes' AS table_name, 'tipo' AS column_name
  UNION ALL SELECT 'operacoes' AS table_name, 'descricao' AS column_name
  UNION ALL SELECT 'operacoes' AS table_name, 'created_at' AS column_name
) AS expected
LEFT JOIN information_schema.COLUMNS AS actual
  ON actual.TABLE_SCHEMA = DATABASE()
 AND BINARY actual.TABLE_NAME = BINARY expected.table_name
 AND BINARY actual.COLUMN_NAME = BINARY expected.column_name
ORDER BY expected.table_name, expected.column_name;
