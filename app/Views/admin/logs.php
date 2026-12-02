<?php
/** @var array<int, string> $availableDates */
/** @var string $selectedDate */
/** @var string $selectedLevel */
/** @var string $search */
/** @var array<int, array<string, mixed>> $entries */
/** @var \App\Core\Router $router */
?>
<h1 class="h3 fw-bold mb-4">Journaux d'activité</h1>

<div class="card border-0 shadow-sm p-3 mb-4">
    <form method="get" action="<?= e($router->url('admin.logs')) ?>" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-semibold" for="logDate">Date</label>
            <select id="logDate" name="date" class="form-select form-select-sm">
                <?php if (empty($availableDates)): ?>
                    <option value="<?= e($selectedDate) ?>"><?= e($selectedDate) ?></option>
                <?php else: ?>
                    <?php foreach ($availableDates as $d): ?>
                        <option value="<?= e($d) ?>" <?= $d === $selectedDate ? 'selected' : '' ?>><?= e($d) ?></option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold" for="logLevel">Niveau</label>
            <select id="logLevel" name="level" class="form-select form-select-sm">
                <option value="">Tous les niveaux</option>
                <?php foreach (['INFO', 'WARNING', 'ERROR', 'SECURITY'] as $lvl): ?>
                    <option value="<?= e($lvl) ?>" <?= $selectedLevel === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-semibold" for="logSearch">Recherche</label>
            <input type="text" id="logSearch" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Utilisateur, IP, événement...">
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-portal btn-sm w-100">Filtrer</button>
        </div>
    </form>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Heure</th>
                    <th>Niveau</th>
                    <th>Événement</th>
                    <th>Utilisateur</th>
                    <th>IP</th>
                    <th>Message</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entries)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Aucune entrée pour ces critères.</td></tr>
                <?php else: ?>
                    <?php foreach ($entries as $entry): ?>
                        <?php
                            $lvl = (string) ($entry['level'] ?? 'INFO');
                            $badgeClass = $lvl === 'SECURITY' ? 'bg-danger' : ($lvl === 'ERROR' ? 'bg-danger-subtle text-danger' : ($lvl === 'WARNING' ? 'bg-warning text-dark' : 'bg-secondary'));
                        ?>
                        <tr>
                            <td class="text-nowrap"><?= e((string) ($entry['local_time'] ?? '')) ?></td>
                            <td><span class="badge <?= e($badgeClass) ?>"><?= e($lvl) ?></span></td>
                            <td><code><?= e((string) ($entry['event'] ?? '')) ?></code></td>
                            <td><?= e((string) ($entry['username'] ?? '-')) ?></td>
                            <td><code><?= e((string) ($entry['ip'] ?? '-')) ?></code></td>
                            <td class="log-table-cell-msg"><?= e((string) ($entry['message'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

