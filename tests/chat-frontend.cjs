const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname, '../js/chat.js'), 'utf8');

function element(tag) {
    assert.ok(['div', 'p', 'ul', 'ol', 'li', 'strong'].includes(tag), 'just text and Markdown elements');
    let text = '';
    return {
        tag, children: [],
        append(node) { this.children.push(node); },
        get textContent() { return text + this.children.map(node => node.textContent).join(''); },
        set textContent(value) { text = value; this.children = []; },
        set innerHTML(value) { assert.fail('Resposta deve ser construída com nós de texto'); }
    };
}

async function submit({ question, http, contentType, reply, error }, expected) {
    const input = { value: question, focus() {} };
    const messages = { items: [], appendChild(item) { this.items.push(item); } };
    const typing = { hidden: true };
    const button = { disabled: false };
    let listener;
    const form = {
        action: 'http://localhost/metro/chat_api.php',
        querySelector: () => ({ value: 'test-token' }),
        addEventListener: (event, callback) => { listener = callback; }
    };
    const ids = {
        'metro-chat-form': form, 'metro-chat-input': input, 'metro-chat-messages': messages,
        'metro-chat-typing': typing, 'metro-chat-send': button
    };
    const document = {
        getElementById: id => ids[id],
        querySelector: () => null,
        createElement: element,
        createTextNode: textContent => ({ textContent })
    };
    let captured;
    vm.runInNewContext(script, {
        document,
        fetch: async (url, options) => {
            captured = { url, options };
            return {
                ok: http >= 200 && http < 300,
                headers: { get: () => contentType },
                json: async () => ({ reply, error })
            };
        }
    });
    await listener({ preventDefault() {} });
    assert.equal(captured.url, form.action);
    assert.equal(captured.options.method, 'POST');
    assert.equal(captured.options.credentials, 'same-origin');
    assert.equal(captured.options.headers['X-CSRF-Token'], 'test-token');
    assert.equal(captured.options.headers['Content-Type'], 'application/json');
    assert.deepEqual(JSON.parse(captured.options.body), { message: question });
    assert.equal(messages.items[0].textContent, question);
    if (expected !== undefined) {
        assert.equal(messages.items[1].textContent, expected);
    }
    assert.equal(messages.items[1].className, 'metro-chat__message metro-chat__message--assistant');
    assert.equal(typing.hidden, true);
    assert.equal(button.disabled, false);
    return messages.items[1];
}

async function main() {
    const sample = { question: 'olá', http: 200, contentType: 'application/json; charset=utf-8' };
    await submit({ ...sample, reply: '<b>Olá!</b>' }, '<b>Olá!</b>');
    await submit({ ...sample, http: 503, error: 'Serviço temporariamente indisponível.' }, 'Serviço temporariamente indisponível.');
    await submit({ ...sample, contentType: 'text/html' }, 'Não foi possível receber a resposta. Tenta novamente mais tarde.');
    await submit({ ...sample, reply: '' }, 'Não foi possível receber a resposta. Tenta novamente mais tarde.');
    const markdown = await submit({ ...sample, reply: 'A **frota**\n\n- **Eurotram**\n- <b>Marca inerte</b>\n\n1. [texto](javascript:alert(1))' });
    assert.deepEqual(markdown.children.map(node => node.tag), ['p', 'ul', 'ol']);
    assert.equal(markdown.children[0].children.find(node => node.tag === 'strong').textContent, 'frota');
    assert.equal(markdown.children[1].children[0].children.find(node => node.tag === 'strong').textContent, 'Eurotram');
    assert.equal(markdown.children[1].children[1].textContent, '<b>Marca inerte</b>');
    assert.equal(markdown.children[2].children[0].textContent, '[texto](javascript:alert(1))');
    if (process.argv.includes('--apache')) {
        const responses = fs.readFileSync(0, 'utf8').trim().split(/\r?\n/).map(line => JSON.parse(line));
        assert.ok(responses.length >= 2);
        for (const response of responses) {
            assert.equal(response.http, 200);
            assert.ok(response.reply);
            const displayed = await submit(response);
            assert.ok(displayed.textContent.trim());
        }
        console.log(`${responses.length} respostas reais do Apache apresentadas no DOM simulado.`);
    }
    console.log('Validados pedido, apresentação de texto e tratamento de respostas inválidas.');
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
