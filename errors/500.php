<?php
/**
 * Page d'erreur 500 - Erreur interne du serveur.
 * Elle est volontairement autonome : elle ne charge pas la base de données
 * ni les includes habituels afin de rester affichable en cas de panne.
 */
http_response_code(500);

$baseUrl = defined('BASE_URL') ? BASE_URL : '/eduventa';
$homeUrl = rtrim($baseUrl, '/') . '/public/index.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#6757d9">
    <title>Erreur du serveur | EDUVENTA</title>
    <style>
        :root {
            --primary: #6757d9;
            --primary-dark: #5142bd;
            --ink: #20213a;
            --muted: #777b91;
            --background: #f7f8fc;
            --line: #e9eaf1;
        }
        * { box-sizing: border-box; }
        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            place-items: center;
            padding: 24px;
            color: var(--ink);
            background: var(--background);
            font-family: "DM Sans", Arial, sans-serif;
        }
        .error-card {
            width: min(100%, 620px);
            padding: 52px 38px;
            text-align: center;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 24px;
            box-shadow: 0 18px 55px rgba(36, 35, 75, .08);
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 38px;
            color: var(--ink);
            font-size: 20px;
            font-weight: 800;
            letter-spacing: -.7px;
            text-decoration: none;
        }
        .brand-mark {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            color: #fff;
            background: linear-gradient(135deg, #8072f2, #5748c7);
            border-radius: 11px;
        }
        .error-code {
            margin: 0;
            color: var(--primary);
            font-size: clamp(76px, 17vw, 112px);
            font-weight: 800;
            line-height: 1;
            letter-spacing: -7px;
        }
        h1 { margin: 20px 0 10px; font-size: clamp(24px, 5vw, 31px); }
        p { max-width: 440px; margin: 0 auto; color: var(--muted); line-height: 1.7; }
        .note { margin-top: 12px; font-size: 13px; }
        .actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; margin-top: 30px; }
        .btn {
            display: inline-flex;
            min-height: 45px;
            align-items: center;
            justify-content: center;
            padding: 11px 18px;
            border: 1px solid transparent;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            transition: .2s ease;
        }
        .btn-primary { color: #fff; background: var(--primary); }
        .btn-primary:hover { background: var(--primary-dark); transform: translateY(-1px); }
        .btn-light { color: var(--ink); background: #f0f1f7; border-color: var(--line); }
        .btn-light:hover { background: #e8e9f2; }
        @media (max-width: 480px) {
            .error-card { padding: 38px 22px; }
            .actions { flex-direction: column; }
            .btn { width: 100%; }
        }
    </style>
</head>
<body>
    <main class="error-card">
        <a class="brand" href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>" aria-label="EDUVENTA - Accueil">
            <span class="brand-mark">E</span>
            <span>EDUVENTA</span>
        </a>

        <p class="error-code">500</p>
        <h1>Une erreur est survenue</h1>
        <p>Le serveur rencontre actuellement un problème et ne peut pas traiter ta demande.</p>
        <p class="note">Réessaie dans quelques instants. Si le problème persiste, contacte l'administrateur.</p>

        <div class="actions">
            <a class="btn btn-primary" href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>">Retour à l'accueil</a>
            <a class="btn btn-light" href="javascript:window.location.reload()">Réessayer</a>
        </div>
    </main>
</body>
</html>
