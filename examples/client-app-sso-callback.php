<?php
declare(strict_types=1);

/**
 * Exemple d'intégration côté application destinataire (ex. : ALPHA ERP - login.php).
 *
 * Flux :
 * 1. L'utilisateur arrive sur https://alpha.entreprise.dz/login.php?ticket=XXXX
 * 2. L'application appelle MBSSO en HTTPS serveur-à-serveur (POST /api/sso/validate).
 * 3. Si le ticket est valide, elle crée sa session locale puis redirige vers une URL propre (sans ?ticket=).
 * 4. En mode déconnecté, aucun ticket n'est transmis : l'application affiche son formulaire de login local.
 */

session_start();

const MBSSO_VALIDATE_URL = 'https://sso.entreprise.dz/mbsso/api/sso/validate';
const APP_ID             = 'alpha';
const CLIENT_ID          = 'cli_alpha_erp';
const CLIENT_SECRET      = 'SECRET_ATTRIBUE_LORS_DE_LA_CREATION_DANS_MBSSO';
const CA_BUNDLE_PATH     = '/etc/ssl/certs/entreprise-ca-chain.crt';

if (isset($_GET['ticket']) && is_string($_GET['ticket']) && $_GET['ticket'] !== '') {
    $ticket = trim($_GET['ticket']);

    $payload = json_encode([
        'ticket'         => $ticket,
        'application_id' => APP_ID,
        'client_id'      => CLIENT_ID,
        'client_secret'  => CLIENT_SECRET,
    ], JSON_THROW_ON_ERROR);

    $ch = curl_init(MBSSO_VALIDATE_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CAINFO         => CA_BUNDLE_PATH,
    ]);

    $responseBody = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && is_string($responseBody)) {
        $data = json_decode($responseBody, true);
        if (is_array($data) && !empty($data['valid']) && isset($data['user']['username'])) {
            session_regenerate_id(true);
            $_SESSION['local_user'] = $data['user']['username'];
            $_SESSION['display_name'] = $data['user']['display_name'] ?? $data['user']['username'];
            $_SESSION['sso_authenticated'] = true;

            // Injection automatique des variables de session paramétrées dans applications.json (session_mapping)
            if (isset($data['session_vars']) && is_array($data['session_vars'])) {
                foreach ($data['session_vars'] as $sessionKey => $sessionValue) {
                    $_SESSION[(string) $sessionKey] = $sessionValue;
                }
            }

            // Redirection immédiate vers une URL propre (suppression du ticket de la barre d'adresse)
            header('Location: https://alpha.entreprise.dz/dashboard.php', true, 302);
            exit;
        }
    }

    $ssoError = 'Échec de validation du ticket SSO. Veuillez saisir vos identifiants locaux.';
}
?>
<!-- Ici : formulaire de login local classique de l'application (utilisé en mode offline ou si SSO échoue) -->

