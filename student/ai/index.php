
<?php

require_once dirname(__DIR__, 2) . '/config/app.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

auth_require_role('student');

$pageTitle = 'EDUVENTA AI';
$activePage = 'ai';

$csrfToken = auth_csrf_token();

require_once dirname(__DIR__) . '/_header.php';

?>

<div class="ai-page">

    <!-- INTRODUCTION -->
    <section class="ai-welcome">

        <div class="ai-welcome-content">

            <span class="ai-welcome-label">
                <i class="fa-solid fa-sparkles"></i>
                YOUR LEARNING COMPANION
            </span>

            <h2>
                Bonjour ! Comment puis-je
                <span>t'aider aujourd'hui ?</span>
            </h2>

            <p>
                Je suis EDUVENTA AI, ton assistant pédagogique.
                Pose-moi tes questions, demande des explications
                ou entraîne-toi avec moi.
            </p>

        </div>

        <div class="ai-welcome-icon">
            <i class="fa-solid fa-robot"></i>
        </div>

    </section>


    <!-- CHAT PRINCIPAL -->
    <section class="ai-chat-card">

        <div class="ai-chat-header">

            <div class="ai-chat-identity">

                <div class="ai-avatar">
                    <i class="fa-solid fa-robot"></i>
                    <span class="ai-status-dot"></span>
                </div>

                <div>
                    <h3>EDUVENTA AI</h3>
                    <p>
                        <span class="ai-online-dot"></span>
                        Assistant pédagogique
                    </p>
                </div>

            </div>

            <div class="ai-chat-header-right">
                <span class="ai-version">AI ASSISTANT</span>

                <button
                    type="button"
                    class="ai-header-action ai-header-new"
                    id="aiNewConversationButton"
                >
                    <i class="fa-solid fa-plus"></i>
                    <span>Nouvelle conversation</span>
                </button>

                <button
                    type="button"
                    class="ai-header-action ai-header-history"
                    id="aiHistoryButton"
                    aria-label="Afficher l'historique des conversations"
                    title="Mes conversations"
                >
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Historique</span>
                </button>
            </div>

        </div>


        <!-- ZONE DES MESSAGES -->
        <div class="ai-chat-messages" id="aiMessages">

            <div class="ai-message ai-message-bot">

                <div class="ai-message-avatar">
                    <i class="fa-solid fa-robot"></i>
                </div>

                <div class="ai-message-content">

                    <div class="ai-message-name">
                        EDUVENTA AI
                        <span>Maintenant</span>
                    </div>

                    <div class="ai-message-bubble">
                        Bonjour ! 👋

                        Je suis ton assistant d'apprentissage.

                        Tu peux me demander d'expliquer une notion,
                        de t'aider à réviser ou de te proposer
                        des exercices.

                        Par quoi veux-tu commencer ?
                    </div>

                </div>

            </div>

        </div>


        <!-- INDICATEUR DE CHARGEMENT -->
        <div class="ai-typing" id="aiTyping" hidden>

            <div class="ai-message-avatar">
                <i class="fa-solid fa-robot"></i>
            </div>

            <div class="ai-typing-content">
                <span></span>
                <span></span>
                <span></span>
                <small>EDUVENTA AI réfléchit...</small>
            </div>

        </div>


        <!-- SUGGESTIONS -->
        <div class="ai-suggestions" id="aiSuggestions">

            <p>Tu peux commencer par :</p>

            <div class="ai-suggestion-list">

                <button
                    type="button"
                    class="ai-suggestion"
                    data-prompt="Explique-moi la programmation avec des exemples simples."
                >
                    <i class="fa-solid fa-code"></i>
                    Explique-moi un concept
                </button>

                <button
                    type="button"
                    class="ai-suggestion"
                    data-prompt="Aide-moi à préparer une séance de révision efficace."
                >
                    <i class="fa-solid fa-book-open"></i>
                    Aide-moi à réviser
                </button>

                <button
                    type="button"
                    class="ai-suggestion"
                    data-prompt="Propose-moi un petit quiz de 5 questions en informatique."
                >
                    <i class="fa-solid fa-circle-question"></i>
                    Fais-moi un quiz
                </button>

            </div>

        </div>


        <!-- FORMULAIRE DE MESSAGE -->
        <form class="ai-chat-form" id="aiChatForm">

            <input
                type="hidden"
                name="_csrf"
                id="aiCsrfToken"
                value="<?= e($csrfToken) ?>"
            >

            <div class="ai-input-wrapper">

                <textarea
                    id="aiMessageInput"
                    name="message"
                    rows="1"
                    maxlength="2000"
                    placeholder="Écris ta question ici..."
                    aria-label="Ton message"
                    required
                ></textarea>

                <button
                    type="submit"
                    class="ai-send-button"
                    id="aiSendButton"
                    aria-label="Envoyer le message"
                >
                    <i class="fa-solid fa-paper-plane"></i>
                </button>

            </div>

            <div class="ai-input-footer">

                <span>
                    <i class="fa-solid fa-lock"></i>
                    Conversation privée
                </span>

                <span>
                    Entrée pour envoyer · Maj + Entrée pour une nouvelle ligne
                </span>

            </div>

        </form>

    </section>


    <!-- NOTE -->
    <div class="ai-disclaimer">
        <i class="fa-solid fa-circle-info"></i>

        <p>
            EDUVENTA AI peut parfois fournir des informations inexactes.
            Vérifie les informations importantes avec tes cours et tes enseignants.
            Évite de partager des informations personnelles.
        </p>
    </div>

</div>


<script>
    window.EDUVENTA_AI = {
        endpoint: <?= json_encode(url('student/ai/chat.php')) ?>,
        csrfToken: <?= json_encode($csrfToken) ?>
    };
</script>

<script src="<?= e(url('assets/js/ai.js')) ?>"></script>

<?php require_once dirname(__DIR__) . '/_footer.php'; ?>
