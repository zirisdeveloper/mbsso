//**************************************************************************************************************************
// =========================================================================
// Validation SSO MBSSO (après App::initialize pour utiliser la session OAM)
// =========================================================================
if (isset($_GET['ticket']) && is_string($_GET['ticket']) && $_GET['ticket'] !== '') {
    $ticket = trim($_GET['ticket']);

    $payload = json_encode([
        'ticket'         => $ticket,
        'application_id' => 'oam',
        'client_id'      => 'cli_oam',
        'client_secret'  => '40078c9cd7268106d332417d638ccce147ce328c9eabc6cf',
    ], JSON_THROW_ON_ERROR);

    $ch = curl_init('https://algdbawebs.corp.sonatrach.dz/mbsso/api/sso/validate');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_PROXY          => '',
        CURLOPT_RESOLVE        => ['algdbawebs.corp.sonatrach.dz:443:10.118.3.100'],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CAINFO         => '/etc/ssl/certs/algdbawebs.crt',
    ]);
    $responseBody = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && is_string($responseBody)) {
        $data = json_decode($responseBody, true);
        if (is_array($data) && !empty($data['valid']) && isset($data['user']['username'])) {
            $session = $app->getSession();
            $session->regenerate(true);

            // Injection automatique de toutes les variables paramétrées dans applications.json
            $sessionVars = (isset($data['session_vars']) && is_array($data['session_vars']))
                ? $data['session_vars']
                : ['admin_user' => $data['user']['username']];

            foreach ($sessionVars as $key => $value) {
                $session->set((string) $key, $value);
            }

            $session->setFlash('success', 'Bienvenue ' . $data['user']['username'] . ' (authentifié via SSO).');
            header('Location: ' . zirioam_url('/servers'), true, 302);
            exit;
        }
    }

    $app->getSession()->setFlash('danger', 'Échec de validation du ticket SSO. Veuillez saisir vos identifiants locaux.');
    header('Location: ' . zirioam_url('/login'), true, 302);
    exit;
}

// =============================================================================
// Fin Validation SSO MBSSO (après App::initialize pour utiliser la session OAM)
// =============================================================================

//****************************************************************************************************************************************
