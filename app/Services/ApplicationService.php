<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Application;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service de lecture, validation et gestion CRUD des applications et catégories depuis applications.json.
 */
class ApplicationService
{
    private ConfigService $config;
    private UrlService $urlService;
    private LoggerService $logger;

    public function __construct(ConfigService $config, UrlService $urlService, LoggerService $logger)
    {
        $this->config = $config;
        $this->urlService = $urlService;
        $this->logger = $logger;
    }

    /**
     * @return array<int, Application>
     */
    public function getAll(): array
    {
        $payload = $this->loadRaw();
        $apps = [];
        foreach ($payload['applications'] as $item) {
            if (is_array($item)) {
                $apps[] = new Application($item);
            }
        }
        return $apps;
    }

    /**
     * @return array<int, Application>
     */
    public function getActive(?string $username = null): array
    {
        return array_values(array_filter(
            $this->getAll(),
            static fn(Application $app): bool => $app->isActive() && ($username === null || $app->isAllowedForUser($username))
        ));
    }

    /**
     * Retourne les applications actives (filtrées par users_filter si un username est fourni)
     * regroupées selon l'ordre des catégories configurées.
     *
     * @return array<string, array<int, Application>>
     */
    public function getActiveGroupedByCategory(?string $username = null): array
    {
        $categories = $this->getCategories();
        $grouped = [];
        foreach ($categories as $category) {
            $grouped[$category] = [];
        }

        foreach ($this->getActive($username) as $app) {
            $cat = $app->getCategory() !== '' ? $app->getCategory() : 'AUTRES APPLICATIONS';
            if (!isset($grouped[$cat])) {
                $grouped[$cat] = [];
            }
            $grouped[$cat][] = $app;
        }

        return array_filter($grouped, static fn(array $apps): bool => count($apps) > 0);
    }

    public function findById(string $applicationId): ?Application
    {
        $needle = trim($applicationId);
        if ($needle === '') {
            return null;
        }

        foreach ($this->getAll() as $app) {
            if ($app->getApplicationId() === $needle) {
                return $app;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    public function getCategories(): array
    {
        $payload = $this->loadRaw();
        $cats = [];
        foreach ($payload['categories'] as $cat) {
            $clean = trim((string) $cat);
            if ($clean !== '' && !in_array($clean, $cats, true)) {
                $cats[] = $clean;
            }
        }
        foreach ($payload['applications'] as $app) {
            if (is_array($app) && !empty($app['category'])) {
                $clean = trim((string) $app['category']);
                if ($clean !== '' && !in_array($clean, $cats, true)) {
                    $cats[] = $clean;
                }
            }
        }
        return $cats;
    }

    /**
     * Crée une nouvelle application et retourne le secret client en clair (affiché une seule fois).
     *
     * @return array{application: Application, plain_secret: string}
     */
    public function create(array $input): array
    {
        $payload = $this->loadRaw();
        $validated = $this->validateInput($input, true);

        foreach ($payload['applications'] as $existing) {
            if (($existing['application_id'] ?? '') === $validated['application_id']) {
                throw new InvalidArgumentException("Une application avec l'identifiant '{$validated['application_id']}' existe déjà.");
            }
        }

        $plainSecret = bin2hex(random_bytes(24));
        $validated['client_id'] = $validated['client_id'] !== ''
            ? $validated['client_id']
            : 'cli_' . $validated['application_id'] . '_' . bin2hex(random_bytes(4));
        $validated['client_secret_hash'] = password_hash($plainSecret, PASSWORD_DEFAULT);

        $app = new Application($validated);
        $payload['applications'][] = $app->toStorageArray();
        if (!in_array($app->getCategory(), $payload['categories'], true)) {
            $payload['categories'][] = $app->getCategory();
        }

        $this->saveRaw($payload);
        $this->logger->info('admin.app.created', "Application '{$app->getApplicationId()}' ajoutée.", [
            'application_id' => $app->getApplicationId(),
        ]);

        return ['application' => $app, 'plain_secret' => $plainSecret];
    }

    /**
     * Met à jour une application existante et permet la rotation optionnelle du secret client.
     *
     * @return array{application: Application, plain_secret: ?string}
     */
    public function update(string $applicationId, array $input, bool $rotateSecret = false): array
    {
        $payload = $this->loadRaw();
        $index = null;
        foreach ($payload['applications'] as $i => $item) {
            if (($item['application_id'] ?? '') === $applicationId) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            throw new InvalidArgumentException("Application introuvable : {$applicationId}");
        }

        $existing = $payload['applications'][$index];
        $input['application_id'] = $applicationId;
        $validated = $this->validateInput($input, false);

        $plainSecret = null;
        if ($rotateSecret) {
            $plainSecret = bin2hex(random_bytes(24));
            $validated['client_secret_hash'] = password_hash($plainSecret, PASSWORD_DEFAULT);
        } else {
            $validated['client_secret_hash'] = $existing['client_secret_hash'] ?? '';
            if ($validated['client_secret_hash'] === '' && !empty($existing['client_secret'])) {
                $validated['client_secret_hash'] = password_hash((string) $existing['client_secret'], PASSWORD_DEFAULT);
            }
        }

        if ($validated['client_id'] === '') {
            $validated['client_id'] = (string) ($existing['client_id'] ?? ('cli_' . $applicationId));
        }

        $app = new Application($validated);
        $payload['applications'][$index] = $app->toStorageArray();
        if (!in_array($app->getCategory(), $payload['categories'], true)) {
            $payload['categories'][] = $app->getCategory();
        }

        $this->saveRaw($payload);
        $this->logger->info('admin.app.updated', "Application '{$applicationId}' mise à jour.", [
            'application_id' => $applicationId,
            'secret_rotated' => $rotateSecret,
        ]);

        return ['application' => $app, 'plain_secret' => $plainSecret];
    }

    public function toggleStatus(string $applicationId): Application
    {
        $payload = $this->loadRaw();
        foreach ($payload['applications'] as $i => $item) {
            if (($item['application_id'] ?? '') === $applicationId) {
                $newStatus = (($item['status'] ?? 'active') === 'active') ? 'inactive' : 'active';
                $payload['applications'][$i]['status'] = $newStatus;
                $app = new Application($payload['applications'][$i]);
                $this->saveRaw($payload);

                $this->logger->info('admin.app.status_toggled', "Statut de '{$applicationId}' modifié vers '{$newStatus}'.", [
                    'application_id' => $applicationId,
                    'status' => $newStatus,
                ]);
                return $app;
            }
        }

        throw new InvalidArgumentException("Application introuvable : {$applicationId}");
    }

    public function delete(string $applicationId): void
    {
        $payload = $this->loadRaw();
        $found = false;
        $filtered = [];
        foreach ($payload['applications'] as $item) {
            if (($item['application_id'] ?? '') === $applicationId) {
                $found = true;
                continue;
            }
            $filtered[] = $item;
        }

        if (!$found) {
            throw new InvalidArgumentException("Application introuvable : {$applicationId}");
        }

        $payload['applications'] = $filtered;
        $this->saveRaw($payload);
        $this->logger->warning('admin.app.deleted', "Application '{$applicationId}' supprimée.", [
            'application_id' => $applicationId,
        ]);
    }

    public function addCategory(string $name): void
    {
        $clean = trim($name);
        if ($clean === '' || strlen($clean) > 60) {
            throw new InvalidArgumentException('Nom de catégorie invalide (1 à 60 caractères).');
        }

        $payload = $this->loadRaw();
        if (in_array($clean, $payload['categories'], true)) {
            throw new InvalidArgumentException("La catégorie '{$clean}' existe déjà.");
        }

        $payload['categories'][] = $clean;
        $this->saveRaw($payload);
        $this->logger->info('admin.category.added', "Catégorie ajoutée : {$clean}");
    }

    public function renameCategory(string $oldName, string $newName): void
    {
        $oldClean = trim($oldName);
        $newClean = trim($newName);
        if ($newClean === '' || strlen($newClean) > 60) {
            throw new InvalidArgumentException('Nouveau nom de catégorie invalide.');
        }

        $payload = $this->loadRaw();
        $updated = false;
        foreach ($payload['categories'] as $i => $cat) {
            if ($cat === $oldClean) {
                $payload['categories'][$i] = $newClean;
                $updated = true;
            }
        }
        $payload['categories'] = array_values(array_unique($payload['categories']));

        foreach ($payload['applications'] as $i => $app) {
            if (($app['category'] ?? '') === $oldClean) {
                $payload['applications'][$i]['category'] = $newClean;
                $updated = true;
            }
        }

        if (!$updated) {
            throw new InvalidArgumentException("Catégorie introuvable : {$oldClean}");
        }

        $this->saveRaw($payload);
        $this->logger->info('admin.category.renamed', "Catégorie '{$oldClean}' renommée en '{$newClean}'.");
    }

    public function deleteCategory(string $name): void
    {
        $clean = trim($name);
        $payload = $this->loadRaw();

        foreach ($payload['applications'] as $app) {
            if (($app['category'] ?? '') === $clean) {
                throw new InvalidArgumentException("Impossible de supprimer la catégorie '{$clean}' : elle contient encore des applications.");
            }
        }

        $payload['categories'] = array_values(array_filter(
            $payload['categories'],
            static fn(string $cat): bool => $cat !== $clean
        ));

        $this->saveRaw($payload);
        $this->logger->info('admin.category.deleted', "Catégorie supprimée : {$clean}");
    }

    private function validateInput(array $input, bool $isNew): array
    {
        $appId = strtolower(trim((string) ($input['application_id'] ?? '')));
        if ($isNew && preg_match('/^[a-z0-9][a-z0-9_\-]{1,48}$/', $appId) !== 1) {
            throw new InvalidArgumentException("Identifiant d'application invalide (2-49 caractères alphanumériques, tirets ou underscores).");
        }

        $appName = trim((string) ($input['application_name'] ?? ''));
        if ($appName === '' || strlen($appName) > 80) {
            throw new InvalidArgumentException("Le nom de l'application est obligatoire (max 80 caractères).");
        }

        $baseUrl = rtrim(trim((string) ($input['base_url'] ?? '')), '/');
        $loginUrl = trim((string) ($input['login_url'] ?? ''));
        $validateUrl = trim((string) ($input['sso_validate_url'] ?? ''));

        $ssoEnabled = !empty($input['sso_enabled']);
        $allowHttp = !$this->config->isHttpsRequired() || !$ssoEnabled;
        if (!$this->urlService->isSafeApplicationRedirect($baseUrl, $baseUrl, $allowHttp)) {
            throw new InvalidArgumentException(
                $ssoEnabled
                    ? "L'URL de base (base_url) doit être une URL HTTPS valide lorsque le SSO est activé."
                    : "L'URL de base (base_url) doit être une URL HTTP/HTTPS valide."
            );
        }

        if (!$this->urlService->isSafeApplicationRedirect($loginUrl, $baseUrl, $allowHttp)) {
            throw new InvalidArgumentException("L'URL de connexion (login_url) doit correspondre au domaine, protocole et port de base_url.");
        }

        if ($validateUrl !== '' && !$this->urlService->isSafeApplicationRedirect($validateUrl, $this->config->getBaseUrl(), !$this->config->isHttpsRequired())) {
            throw new InvalidArgumentException("L'URL de validation SSO est invalide.");
        }

        $category = trim((string) ($input['category'] ?? 'AUTRES APPLICATIONS'));
        if ($category === '') {
            $category = 'AUTRES APPLICATIONS';
        }

        $status = strtolower(trim((string) ($input['status'] ?? 'active')));
        if (!in_array($status, ['active', 'inactive'], true)) {
            $status = 'active';
        }

        $logo = trim((string) ($input['logo'] ?? ''));
        if ($logo !== '' && preg_match('/^[a-zA-Z0-9_\-\.\/]+$/', $logo) !== 1) {
            $logo = '';
        }

        $rawMapping = $input['session_mapping'] ?? [];
        if (is_string($rawMapping) && trim($rawMapping) !== '') {
            $decodedMap = json_decode(trim($rawMapping), true);
            if (!is_array($decodedMap)) {
                throw new InvalidArgumentException("Le champ session_mapping doit contenir un objet JSON valide (ex: {\"admin_user\": \"{username}\"}).");
            }
            $rawMapping = $decodedMap;
        }

        return [
            'application_id' => $appId,
            'application_name' => $appName,
            'description' => trim((string) ($input['description'] ?? '')),
            'base_url' => $baseUrl,
            'login_url' => $loginUrl,
            'sso_enabled' => !empty($input['sso_enabled']),
            'sso_validate_url' => $validateUrl !== '' ? $validateUrl : $this->urlService->full('/api/sso/validate'),
            'client_id' => trim((string) ($input['client_id'] ?? '')),
            'logo' => $logo,
            'category' => $category,
            'status' => $status,
            'users_filter' => Application::normalizeUsersFilter($input['users_filter'] ?? ''),
            'session_mapping' => Application::normalizeSessionMapping($rawMapping),
        ];
    }

    private function loadRaw(): array
    {
        $path = $this->config->getApplicationsConfigPath();
        $data = $this->config->readJsonFile($path, 'applications');

        if (!isset($data['applications']) || !is_array($data['applications'])) {
            throw new RuntimeException("Section 'applications' manquante ou invalide dans {$path}");
        }

        if (!isset($data['categories']) || !is_array($data['categories'])) {
            $data['categories'] = [];
        }

        return $data;
    }

    private function saveRaw(array $payload): void
    {
        $path = $this->config->getApplicationsConfigPath();
        $this->config->writeJsonFile($path, $payload, 0640);
    }
}

