<?php
function rol(): string
{
    return metro_current_user()['role'] ?? '';
}

function eh_admin(): bool
{
    return rol() === 'admin';
}

function exigir_admin(): void
{
    need();
    if (!eh_admin()) {
        http_response_code(403);
        exit('Acesso reservado à administração.');
    }
}

function avisar_admins($m)
{
    q("INSERT INTO notificacoes(user_id,mensagem) SELECT id,? FROM users WHERE role='admin'", 's', $m);
}
