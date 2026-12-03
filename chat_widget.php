<?php
if (!function_exists('csrf') || session_status() !== PHP_SESSION_ACTIVE) {
    http_response_code(404);
    exit;
}
if (metro_env('METRO_CHAT_ENABLED', '1') !== '1') {
    return;
}
?>
<section class="metro-chat card" aria-labelledby="metro-chat-title">
    <header class="metro-chat__header">
        <div>
            <h2 id="metro-chat-title">Assistente de horários</h2>
            <p>Pergunta sobre linhas e horários de referência</p>
        </div>
        <span class="metro-chat__badge" aria-hidden="true">IA</span>
    </header>
    <p class="metro-chat__notice">
        O Gemini recebe as perguntas sobre a rede e os dados públicos de referência. O portal responde localmente às consultas de escalas. Evita incluir dados pessoais nas mensagens.
    </p>
    <div class="metro-chat__messages" id="metro-chat-messages" role="log" aria-live="polite" aria-relevant="additions">
        <p class="metro-chat__message metro-chat__message--assistant">
            Olá! Posso ajudar com a informação de linhas e horários que esteja registada no portal.
        </p>
    </div>
    <p class="metro-chat__typing" id="metro-chat-typing" role="status" hidden>A escrever...</p>
    <form class="metro-chat__form" id="metro-chat-form" method="post" action="chat_api.php">
        <?= csrf() ?>
        <label class="sr-only" for="metro-chat-input">A tua mensagem</label>
        <textarea id="metro-chat-input" name="message" rows="2" maxlength="1000" placeholder="Ex.: Que informação existe sobre a linha D?" required></textarea>
        <button type="submit" id="metro-chat-send">Enviar</button>
    </form>
</section>
<script src="js/chat.js?v=<?= e(hash_file('sha256', __DIR__ . '/js/chat.js')) ?>" defer></script>
