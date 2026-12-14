
document.addEventListener('DOMContentLoaded', function () {

    var chatForm = document.getElementById('aiChatForm');
    var messageInput = document.getElementById('aiMessageInput');
    var messagesContainer = document.getElementById('aiMessages');
    var sendButton = document.getElementById('aiSendButton');
    var typingIndicator = document.getElementById('aiTyping');
    var suggestions = document.getElementById('aiSuggestions');

    if (!chatForm || !messageInput || !messagesContainer) {
        return;
    }

    var isSending = false;
    var activeConversationId = null;

    var conversationsEndpoint =
        window.EDUVENTA_AI.conversationsEndpoint ||
        window.EDUVENTA_AI.endpoint.replace('chat.php', 'conversations.php');


    /*
    |--------------------------------------------------------------------------
    | Ajouter les styles du panneau des conversations
    |--------------------------------------------------------------------------
    */

    var style = document.createElement('style');

    style.textContent = `
        .ai-chat-header-right {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 9px;
        }

        .ai-header-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 38px;
            padding: 8px 12px;
            border: 1px solid #e8e3ff;
            border-radius: 10px;
            background: #fff;
            color: #6554ca;
            font: inherit;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s ease;
        }

        .ai-header-action:hover {
            border-color: #c9bdf7;
            background: #f7f5ff;
            transform: translateY(-1px);
        }

        .ai-header-new {
            border-color: #7561d8;
            background: #7561d8;
            color: #fff;
        }

        .ai-header-new:hover {
            border-color: #5f4bc3;
            background: #5f4bc3;
            color: #fff;
        }

        .ai-history-overlay {
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: rgba(15, 23, 42, .25);
            opacity: 0;
            visibility: hidden;
            transition: .2s ease;
        }

        .ai-history-overlay.open {
            opacity: 1;
            visibility: visible;
        }

        .ai-history-panel {
            position: absolute;
            top: 0;
            right: 0;
            width: min(340px, 90vw);
            height: 100%;
            display: flex;
            flex-direction: column;
            background: #ffffff;
            box-shadow: -8px 0 30px rgba(0,0,0,.12);
            transform: translateX(100%);
            transition: .25s ease;
        }

        .ai-history-overlay.open .ai-history-panel {
            transform: translateX(0);
        }

        .ai-history-header {
            padding: 20px;
            border-bottom: 1px solid #edf0f5;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .ai-history-header strong {
            font-size: 16px;
            color: #20243a;
        }

        .ai-history-close {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 9px;
            background: #f5f4fa;
            font-size: 21px;
            cursor: pointer;
            color: #64748b;
        }

        .ai-new-conversation {
            margin: 16px;
            padding: 12px 14px;
            border: 0;
            border-radius: 10px;
            background: #6657df;
            color: #ffffff;
            font-weight: 600;
            cursor: pointer;
            text-align: left;
        }

        .ai-new-conversation:hover {
            background: #5545ca;
        }

        .ai-history-label {
            padding: 4px 18px 10px;
            color: #9299a8;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .7px;
        }

        .ai-history-list {
            flex: 1;
            overflow-y: auto;
            padding: 0 10px 15px;
        }

        .ai-history-item {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 5px;
            padding: 4px;
            border-radius: 9px;
        }

        .ai-history-item.active {
            background: #f0efff;
        }

        .ai-history-open {
            flex: 1;
            min-width: 0;
            padding: 10px;
            border: 0;
            background: transparent;
            color: #34384b;
            text-align: left;
            cursor: pointer;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 13px;
        }

        .ai-history-item.active .ai-history-open {
            color: #5145cd;
            font-weight: 600;
        }

        .ai-history-delete {
            width: 32px;
            height: 32px;
            flex-shrink: 0;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: #9ca3af;
            cursor: pointer;
        }

        .ai-history-delete:hover {
            background: #fee2e2;
            color: #dc2626;
        }

        .ai-history-empty {
            padding: 18px 12px;
            color: #9299a8;
            font-size: 13px;
            text-align: center;
        }

        .ai-markdown-heading {
            margin: 16px 0 9px;
            color: inherit;
            font-size: 1.08em;
            font-weight: 700;
        }

        .ai-message-bubble p {
            margin: 7px 0;
            line-height: 1.7;
        }

        .ai-message-bubble ul,
        .ai-message-bubble ol {
            margin: 9px 0;
            padding-left: 24px;
            line-height: 1.7;
        }

        .ai-message-bubble li {
            margin: 4px 0;
        }

        .ai-message-bubble pre {
            overflow-x: auto;
            padding: 13px;
            margin: 12px 0;
            border-radius: 9px;
            background: #202334;
            color: #f8fafc;
            white-space: pre-wrap;
        }

        .ai-message-bubble code {
            padding: 2px 5px;
            border-radius: 4px;
            background: rgba(120,120,120,.12);
            font-family: Consolas, monospace;
        }

        .ai-message-bubble pre code {
            padding: 0;
            background: transparent;
        }

        .ai-message-bubble blockquote {
            margin: 10px 0;
            padding: 8px 13px;
            border-left: 3px solid #8b80ed;
            background: rgba(120,110,220,.07);
        }

        .ai-message-bubble hr {
            border: 0;
            border-top: 1px solid #e5e7eb;
            margin: 14px 0;
        }

        @media (max-width: 700px) {
            .ai-chat-header-right {
                gap: 6px;
            }

            .ai-header-action {
                min-height: 35px;
                padding: 7px 9px;
                font-size: 10px;
            }

            .ai-version {
                display: none;
            }
        }

        @media (max-width: 430px) {
            .ai-header-action span {
                display: none;
            }

            .ai-header-action {
                width: 36px;
                min-width: 36px;
                padding: 0;
            }
        }
    `;

    document.head.appendChild(style);


    /*
    |--------------------------------------------------------------------------
    | Créer le panneau d'historique
    |--------------------------------------------------------------------------
    */

    var historyToggle = document.getElementById('aiHistoryButton');
    var newConversationHeaderButton =
        document.getElementById('aiNewConversationButton');

    var historyOverlay = document.createElement('div');
    historyOverlay.className = 'ai-history-overlay';

    var historyPanel = document.createElement('aside');
    historyPanel.className = 'ai-history-panel';

    historyPanel.innerHTML = `
        <div class="ai-history-header">
            <strong>Mes conversations</strong>
            <button type="button" class="ai-history-close" aria-label="Fermer">
                &times;
            </button>
        </div>

        <button type="button" class="ai-new-conversation">
            <i class="fa-solid fa-plus"></i>
            &nbsp; Nouvelle conversation
        </button>

        <div class="ai-history-label">Historique</div>

        <div class="ai-history-list"></div>
    `;

    historyOverlay.appendChild(historyPanel);

    document.body.appendChild(historyOverlay);

    var historyList = historyPanel.querySelector('.ai-history-list');
    var newConversationButton =
        historyPanel.querySelector('.ai-new-conversation');

    var closeHistoryButton =
        historyPanel.querySelector('.ai-history-close');


    function openHistory() {
        historyOverlay.classList.add('open');
    }

    function closeHistory() {
        historyOverlay.classList.remove('open');
    }

    if (historyToggle) {
        historyToggle.addEventListener('click', openHistory);
    }

    closeHistoryButton.addEventListener('click', closeHistory);

    historyOverlay.addEventListener('click', function (event) {
        if (event.target === historyOverlay) {
            closeHistory();
        }
    });


    /*
    |--------------------------------------------------------------------------
    | Markdown : mise en forme du texte
    |--------------------------------------------------------------------------
    */

    function addInlineMarkdown(container, text) {

        var regex = /(\*\*[^*]+?\*\*|__.+?__|`[^`]+`|\*[^*\n]+?\*|_[^_\n]+?_)/g;

        var lastIndex = 0;
        var match;

        while ((match = regex.exec(text)) !== null) {

            if (match.index > lastIndex) {
                container.appendChild(
                    document.createTextNode(
                        text.substring(lastIndex, match.index)
                    )
                );
            }

            var token = match[0];
            var element;

            if (token.startsWith('**') || token.startsWith('__')) {

                element = document.createElement('strong');
                element.textContent = token.substring(2, token.length - 2);

            } else if (token.startsWith('*') || token.startsWith('_')) {

                element = document.createElement('em');
                element.textContent = token.substring(1, token.length - 1);

            } else if (token.startsWith('`')) {

                element = document.createElement('code');
                element.textContent = token.substring(1, token.length - 1);
            }

            if (element) {
                container.appendChild(element);
            }

            lastIndex = regex.lastIndex;
        }

        if (lastIndex < text.length) {
            container.appendChild(
                document.createTextNode(text.substring(lastIndex))
            );
        }
    }


    function isBlockStart(line) {

        return (
            /^#{1,4}\s+/.test(line) ||
            /^\s*[-*+]\s+/.test(line) ||
            /^\s*\d+[.)]\s+/.test(line) ||
            /^\s*>\s?/.test(line) ||
            /^```/.test(line) ||
            /^\s*(---+|\*\*\*|___)\s*$/.test(line)
        );
    }


    function renderMarkdown(container, text) {

        var lines = String(text || '').replace(/\r\n/g, '\n').split('\n');
        var i = 0;

        while (i < lines.length) {

            var line = lines[i];

            if (line.trim() === '') {
                i++;
                continue;
            }

            // Bloc de code.
            if (/^```/.test(line.trim())) {

                i++;

                var codeContent = [];

                while (i < lines.length && !/^```/.test(lines[i].trim())) {
                    codeContent.push(lines[i]);
                    i++;
                }

                if (i < lines.length) {
                    i++;
                }

                var pre = document.createElement('pre');
                var code = document.createElement('code');

                code.textContent = codeContent.join('\n');

                pre.appendChild(code);
                container.appendChild(pre);

                continue;
            }

            // Titres.
            var headingMatch = line.match(/^(#{1,4})\s+(.+)$/);

            if (headingMatch) {

                var heading = document.createElement(
                    headingMatch[1].length <= 2 ? 'h3' : 'h4'
                );

                heading.className = 'ai-markdown-heading';

                addInlineMarkdown(heading, headingMatch[2]);

                container.appendChild(heading);

                i++;
                continue;
            }

            // Séparateur.
            if (/^\s*(---+|\*\*\*|___)\s*$/.test(line)) {

                container.appendChild(document.createElement('hr'));

                i++;
                continue;
            }

            // Liste non ordonnée.
            if (/^\s*[-*+]\s+/.test(line)) {

                var ul = document.createElement('ul');

                while (i < lines.length && /^\s*[-*+]\s+/.test(lines[i])) {

                    var li = document.createElement('li');

                    addInlineMarkdown(
                        li,
                        lines[i].replace(/^\s*[-*+]\s+/, '')
                    );

                    ul.appendChild(li);
                    i++;
                }

                container.appendChild(ul);
                continue;
            }

            // Liste ordonnée.
            if (/^\s*\d+[.)]\s+/.test(line)) {

                var ol = document.createElement('ol');

                while (i < lines.length && /^\s*\d+[.)]\s+/.test(lines[i])) {

                    var li = document.createElement('li');

                    addInlineMarkdown(
                        li,
                        lines[i].replace(/^\s*\d+[.)]\s+/, '')
                    );

                    ol.appendChild(li);
                    i++;
                }

                container.appendChild(ol);
                continue;
            }

            // Citation.
            if (/^\s*>\s?/.test(line)) {

                var quote = document.createElement('blockquote');

                while (i < lines.length && /^\s*>\s?/.test(lines[i])) {

                    var quoteParagraph = document.createElement('p');

                    addInlineMarkdown(
                        quoteParagraph,
                        lines[i].replace(/^\s*>\s?/, '')
                    );

                    quote.appendChild(quoteParagraph);
                    i++;
                }

                container.appendChild(quote);
                continue;
            }

            // Paragraphe.
            var paragraph = document.createElement('p');

            while (
                i < lines.length &&
                lines[i].trim() !== '' &&
                !isBlockStart(lines[i])
            ) {

                if (paragraph.childNodes.length > 0) {
                    paragraph.appendChild(document.createElement('br'));
                }

                addInlineMarkdown(paragraph, lines[i]);

                i++;
            }

            if (paragraph.childNodes.length > 0) {
                container.appendChild(paragraph);
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Afficher un message
    |--------------------------------------------------------------------------
    */

    function addMessage(text, type) {

        var message = document.createElement('div');
        message.className = 'ai-message ai-message-' + type;

        var avatar = document.createElement('div');
        avatar.className = 'ai-message-avatar';

        var icon = document.createElement('i');

        icon.className = type === 'bot'
            ? 'fa-solid fa-robot'
            : 'fa-solid fa-user';

        avatar.appendChild(icon);

        var content = document.createElement('div');
        content.className = 'ai-message-content';

        var name = document.createElement('div');
        name.className = 'ai-message-name';

        var nameText = document.createElement('strong');

        nameText.textContent = type === 'bot'
            ? 'EDUVENTA AI'
            : 'Vous';

        var time = document.createElement('span');

        time.textContent = new Date().toLocaleTimeString(
            'fr-FR',
            {
                hour: '2-digit',
                minute: '2-digit'
            }
        );

        name.appendChild(nameText);
        name.appendChild(time);

        var bubble = document.createElement('div');
        bubble.className = 'ai-message-bubble';

        if (type === 'bot') {
            renderMarkdown(bubble, text);
        } else {
            bubble.textContent = text;
        }

        content.appendChild(name);
        content.appendChild(bubble);

        message.appendChild(avatar);
        message.appendChild(content);

        messagesContainer.appendChild(message);

        scrollToBottom();
    }


    function clearMessages() {
        messagesContainer.innerHTML = '';
    }


    /*
    |--------------------------------------------------------------------------
    | Message de bienvenue pour une conversation vide
    |--------------------------------------------------------------------------
    */

    function showWelcomeMessage() {

        addMessage(
            'Bonjour ! 👋\n\n' +
            "Je suis ton assistant d'apprentissage.\n\n" +
            "Tu peux me demander d'expliquer une notion, " +
            "de t'aider à réviser ou de te proposer des exercices.\n\n" +
            'Par quoi veux-tu commencer ?',
            'bot'
        );
    }


    function scrollToBottom() {
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }


    function showTyping(show) {

        if (!typingIndicator) {
            return;
        }

        typingIndicator.hidden = !show;

        if (show) {
            scrollToBottom();
        }
    }


    function resizeInput() {

        messageInput.style.height = 'auto';

        messageInput.style.height =
            Math.min(messageInput.scrollHeight, 120) + 'px';
    }

    messageInput.addEventListener('input', resizeInput);


    /*
    |--------------------------------------------------------------------------
    | Appel à l'API des conversations
    |--------------------------------------------------------------------------
    */

    async function conversationRequest(method, data) {

        var options = {
            method: method,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json'
            }
        };

        var url = conversationsEndpoint;

        if (method === 'POST') {

            var formData = new FormData();

            Object.keys(data).forEach(function (key) {
                formData.append(key, data[key]);
            });

            formData.append(
                '_csrf',
                window.EDUVENTA_AI.csrfToken
            );

            options.body = formData;

        } else if (data) {

            var params = new URLSearchParams(data);

            url += '?' + params.toString();
        }

        var response = await fetch(url, options);
        var result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(
                result.message || 'Une erreur est survenue.'
            );
        }

        return result;
    }


    /*
    |--------------------------------------------------------------------------
    | Charger la liste des conversations
    |--------------------------------------------------------------------------
    */

    async function loadConversationList() {

        var result = await conversationRequest('GET', {
            action: 'list'
        });

        historyList.innerHTML = '';

        if (!result.conversations.length) {

            var empty = document.createElement('div');
            empty.className = 'ai-history-empty';
            empty.textContent = 'Aucune conversation pour le moment.';

            historyList.appendChild(empty);

            return;
        }

        result.conversations.forEach(function (conversation) {

            var item = document.createElement('div');
            item.className = 'ai-history-item';

            if (
                Number(conversation.id) ===
                Number(activeConversationId)
            ) {
                item.classList.add('active');
            }

            var openButton = document.createElement('button');
            openButton.type = 'button';
            openButton.className = 'ai-history-open';

            openButton.textContent =
                conversation.title || 'Nouvelle conversation';

            openButton.title = openButton.textContent;

            openButton.addEventListener('click', function () {
                openConversation(conversation.id);
            });

            var deleteButton = document.createElement('button');
            deleteButton.type = 'button';
            deleteButton.className = 'ai-history-delete';
            deleteButton.title = 'Supprimer cette conversation';

            deleteButton.innerHTML =
                '<i class="fa-regular fa-trash-can"></i>';

            deleteButton.addEventListener('click', function () {

                deleteConversation(conversation.id);
            });

            item.appendChild(openButton);
            item.appendChild(deleteButton);

            historyList.appendChild(item);
        });
    }


    /*
    |--------------------------------------------------------------------------
    | Créer une nouvelle conversation
    |--------------------------------------------------------------------------
    */

    async function createConversation() {

        try {

            var result = await conversationRequest('POST', {
                action: 'create'
            });

            activeConversationId = Number(result.conversation.id);

            clearMessages();
            showWelcomeMessage();

            if (suggestions) {
                suggestions.style.display = '';
            }

            closeHistory();

            await loadConversationList();

            messageInput.focus();

        } catch (error) {

            addMessage(
                error.message || 'Impossible de créer une conversation.',
                'bot'
            );
        }
    }

    newConversationButton.addEventListener(
        'click',
        createConversation
    );

    if (newConversationHeaderButton) {
        newConversationHeaderButton.addEventListener(
            'click',
            createConversation
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Ouvrir une conversation existante
    |--------------------------------------------------------------------------
    */

    async function openConversation(conversationId) {

        try {

            var result = await conversationRequest('GET', {
                action: 'messages',
                conversation_id: conversationId
            });

            activeConversationId = Number(conversationId);

            clearMessages();

            result.messages.forEach(function (item) {

                addMessage(
                    item.content,
                    item.role === 'assistant' ? 'bot' : 'user'
                );

            });

            if (result.messages.length === 0) {
                showWelcomeMessage();
            }

            if (suggestions) {
                suggestions.style.display =
                    result.messages.length === 0 ? '' : 'none';
            }

            await loadConversationList();

            closeHistory();

            scrollToBottom();

        } catch (error) {

            addMessage(
                error.message || 'Impossible de charger cette conversation.',
                'bot'
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Supprimer une conversation
    |--------------------------------------------------------------------------
    */

    async function deleteConversation(conversationId) {

        if (!confirm('Supprimer définitivement cette conversation ?')) {
            return;
        }

        try {

            await conversationRequest('POST', {
                action: 'delete',
                conversation_id: conversationId
            });

            if (
                Number(activeConversationId) ===
                Number(conversationId)
            ) {

                activeConversationId = null;

                clearMessages();
            }

            await loadConversationList();

            if (!activeConversationId) {

                await createConversation();
            }

        } catch (error) {

            alert(
                error.message || 'Impossible de supprimer cette conversation.'
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Envoyer un message à Gemini
    |--------------------------------------------------------------------------
    */

    async function sendMessage(text) {

        if (isSending) {
            return;
        }

        text = text.trim();

        if (text === '') {
            return;
        }

        if (text.length > 2000) {

            addMessage(
                'Ton message ne doit pas dépasser 2000 caractères.',
                'bot'
            );

            return;
        }

        if (!activeConversationId) {
            await createConversation();
        }

        if (!activeConversationId) {
            return;
        }

        isSending = true;

        addMessage(text, 'user');

        if (suggestions) {
            suggestions.style.display = 'none';
        }

        messageInput.value = '';
        resizeInput();

        if (sendButton) {
            sendButton.disabled = true;
        }

        showTyping(true);

        var formData = new FormData();

        formData.append('message', text);

        formData.append(
            'conversation_id',
            activeConversationId
        );

        formData.append(
            '_csrf',
            window.EDUVENTA_AI.csrfToken
        );

        try {

            var response = await fetch(
                window.EDUVENTA_AI.endpoint,
                {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json'
                    }
                }
            );

            var data = await response.json();

            if (!response.ok || !data.success) {

                throw new Error(
                    data.message || 'Une erreur est survenue. Réessaie.'
                );
            }

            if (
                typeof data.answer !== 'string' ||
                !data.answer.trim()
            ) {
                throw new Error('Le service IA a retourné une réponse vide.');
            }

            addMessage(data.answer, 'bot');

            // Actualiser le titre et l'ordre des conversations.
            await loadConversationList();

        } catch (error) {

            addMessage(
                error.message ||
                'Impossible de contacter EDUVENTA AI. Vérifie ta connexion Internet.',
                'bot'
            );

        } finally {

            showTyping(false);

            if (sendButton) {
                sendButton.disabled = false;
            }

            isSending = false;

            messageInput.focus();
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Envoyer avec le formulaire
    |--------------------------------------------------------------------------
    */

    chatForm.addEventListener('submit', function (event) {

        event.preventDefault();

        sendMessage(messageInput.value);

    });


    /*
    |--------------------------------------------------------------------------
    | Entrée pour envoyer
    |--------------------------------------------------------------------------
    */

    messageInput.addEventListener('keydown', function (event) {

        if (
            event.key === 'Enter' &&
            !event.shiftKey &&
            !event.isComposing
        ) {

            event.preventDefault();

            chatForm.requestSubmit();
        }

    });


    /*
    |--------------------------------------------------------------------------
    | Boutons de suggestions
    |--------------------------------------------------------------------------
    */

    var suggestionButtons = document.querySelectorAll('.ai-suggestion');

    suggestionButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            var prompt = button.getAttribute('data-prompt');

            if (prompt) {
                sendMessage(prompt);
            }

        });

    });


    /*
    |--------------------------------------------------------------------------
    | Initialisation
    |--------------------------------------------------------------------------
    */

    async function initializeChat() {

        try {

            var result = await conversationRequest('GET', {
                action: 'list'
            });

            if (result.conversations.length > 0) {

                // Ouvrir automatiquement la conversation la plus récente.
                await openConversation(result.conversations[0].id);

            } else {

                await createConversation();

            }

        } catch (error) {

            console.error(
                'Erreur initialisation EDUVENTA AI :',
                error
            );

            addMessage(
                'Impossible de charger tes conversations. Recharge la page et réessaie.',
                'bot'
            );
        }
    }

    initializeChat();

});
