document.addEventListener('DOMContentLoaded', function () {
    var widget = document.getElementById('eduventaAiWidget');
    if (!widget) return;
    var launcher = document.getElementById('eduventaAiLauncher');
    var windowBox = document.getElementById('eduventaAiWindow');
    var closeButton = document.getElementById('eduventaAiClose');
    var form = document.getElementById('eduventaAiWidgetForm');
    var input = document.getElementById('eduventaAiWidgetInput');
    var messages = document.getElementById('eduventaAiWidgetMessages');
    var status = document.getElementById('eduventaAiWidgetStatus');
    var sendButton = document.getElementById('eduventaAiWidgetSend');
    var conversationId = null;
    var busy = false;

    function openWidget() {
        widget.classList.add('open');
        windowBox.setAttribute('aria-hidden', 'false');
        launcher.setAttribute('aria-expanded', 'true');
        input.focus();
        if (!conversationId) createConversation();
    }
    function closeWidget() {
        widget.classList.remove('open');
        windowBox.setAttribute('aria-hidden', 'true');
        launcher.setAttribute('aria-expanded', 'false');
    }
    function addMessage(text, role) {
        var welcome = messages.querySelector('.eduventa-ai-welcome');
        if (welcome) welcome.remove();
        var item = document.createElement('div');
        item.className = 'eduventa-ai-widget-message ' + role;
        item.textContent = text;
        messages.appendChild(item);
        messages.scrollTop = messages.scrollHeight;
    }
    async function postForm(url, values) {
        var data = new FormData();
        data.append('_csrf', widget.dataset.csrf);
        Object.keys(values).forEach(function (key) { data.append(key, values[key]); });
        var response = await fetch(url, { method: 'POST', body: data, credentials: 'same-origin' });
        var result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Une erreur est survenue.');
        return result;
    }
    async function createConversation() {
        status.textContent = 'Préparation de la conversation...';
        try {
            var result = await postForm(widget.dataset.conversationsUrl, { action: 'create' });
            conversationId = Number(result.conversation.id);
            status.textContent = '';
        } catch (error) {
            status.textContent = error.message;
        }
    }
    launcher.addEventListener('click', function () {
        if (widget.classList.contains('open')) closeWidget(); else openWidget();
    });
    closeButton.addEventListener('click', closeWidget);
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        var message = input.value.trim();
        if (!message || busy) return;
        busy = true; sendButton.disabled = true; status.textContent = 'EDUVENTA AI réfléchit...';
        try {
            if (!conversationId) await createConversation();
            if (!conversationId) throw new Error('Impossible de créer la conversation. Réessaie.');
            addMessage(message, 'user'); input.value = '';
            var result = await postForm(widget.dataset.chatUrl, { message: message, conversation_id: conversationId });
            addMessage(result.answer || 'Je n’ai pas reçu de réponse.', 'bot');
            status.textContent = '';
        } catch (error) {
            addMessage(error.message || 'Une erreur est survenue.', 'bot');
            status.textContent = '';
        } finally {
            busy = false; sendButton.disabled = false; input.focus();
        }
    });
});
