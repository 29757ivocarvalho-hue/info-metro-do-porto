(function () {
    const dialog = document.getElementById('metro-chat-dialog');
    const openButton = document.querySelector('[data-open-chat]');
    const closeButton = document.querySelector('[data-close-chat]');

    if (dialog && openButton) {
        openButton.addEventListener('click', function () {
            dialog.showModal();
            document.getElementById('metro-chat-input').focus();
        });
    }

    if (dialog && closeButton) {
        closeButton.addEventListener('click', function () {
            dialog.close();
        });
    }

    const form = document.getElementById('metro-chat-form');
    if (!form) return;

    const input = document.getElementById('metro-chat-input');
    const messages = document.getElementById('metro-chat-messages');
    const typing = document.getElementById('metro-chat-typing');
    const sendButton = document.getElementById('metro-chat-send');
    const csrfInput = form.querySelector('[name="csrf"]');

    function appendInline(parent, text) {
        const matches = text.matchAll(/\*\*([^*\n]+)\*\*|__([^_\n]+)__/g);
        let offset = 0;
        for (const match of matches) {
            parent.append(document.createTextNode(text.slice(offset, match.index)));
            const strong = document.createElement('strong');
            strong.textContent = match[1] ?? match[2];
            parent.append(strong);
            offset = match.index + match[0].length;
        }
        parent.append(document.createTextNode(text.slice(offset)));
    }

    function renderMarkdown(parent, text) {
        let list = null;
        let listTag = '';
        let paragraph = null;
        for (const line of text.split(/\r?\n/)) {
            const bullet = /^\s*([-+*]|\d+[.)])\s+(.+)$/.exec(line);
            if (bullet) {
                paragraph = null;
                const tag = /^\d/.test(bullet[1]) ? 'ol' : 'ul';
                if (!list || listTag !== tag) {
                    list = document.createElement(tag);
                    listTag = tag;
                    parent.append(list);
                }
                const item = document.createElement('li');
                appendInline(item, bullet[2]);
                list.append(item);
                continue;
            }
            list = null;
            if (!line.trim()) {
                paragraph = null;
                continue;
            }
            if (!paragraph) {
                paragraph = document.createElement('p');
                parent.append(paragraph);
            } else {
                paragraph.append(document.createTextNode('\n'));
            }
            appendInline(paragraph, line);
        }
    }

    function addMessage(text, role, format = false) {
        const message = document.createElement(format ? 'div' : 'p');
        message.className = 'metro-chat__message metro-chat__message--' + role;
        if (format) {
            renderMarkdown(message, text);
        } else {
            message.textContent = text;
        }
        messages.appendChild(message);
        messages.scrollTop = messages.scrollHeight;
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        const message = input.value.trim();
        if (!message || sendButton.disabled) return;

        addMessage(message, 'user');
        input.value = '';
        sendButton.disabled = true;
        typing.hidden = false;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfInput.value
                },
                body: JSON.stringify({ message: message })
            });
            const mime = (response.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase();
            if (mime !== 'application/json') {
                throw new Error('Resposta fora do formato esperado.');
            }
            const data = await response.json();
            if (!response.ok) {
                if (typeof data?.error === 'string' && data.error.trim()) {
                    addMessage(data.error, 'assistant');
                    return;
                }
                throw new Error('Pedido recusado.');
            }
            if (typeof data?.reply !== 'string' || !data.reply.trim()) {
                throw new Error('Resposta sem texto.');
            }
            addMessage(data.reply, 'assistant', true);
        } catch {
            addMessage('Não foi possível receber a resposta. Tenta novamente mais tarde.', 'assistant');
        } finally {
            typing.hidden = true;
            sendButton.disabled = false;
            input.focus();
        }
    });
})();
