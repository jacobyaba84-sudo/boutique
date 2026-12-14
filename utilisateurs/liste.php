<?php
/**
 * ====================================================================
 * FICHIER : utilisateurs/liste.php
 * RÔLE : Affichage de la liste complète des utilisateurs du système.
 * ACCÈS : Réservé exclusivement au gérant (RG8).
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * Conformément à la règle RG8, seul le gérant a le droit de gérer
 * les utilisateurs de la boutique. Cette page lui permet de consulter
 * les comptes existants, de voir qui est actif ou désactivé, et d'accéder
 * à la création ou modification.
 */

// RÈGLE 7 & RG8 : Contrôle d'accès strict en première ligne
require_once __DIR__ . '/../includes/auth.php';
exiger_role('gerant');

// Inclusion de la connexion et des fonctions
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/fonctions.php';

$titre_page = "Gestion des utilisateurs - Boutique";

// RÈGLE 2 : Requête préparée — le gérant connecté ne voit que son propre compte et ses vendeurs rattachés
$mon_id = (int) $_SESSION['user_id'];
$sql = "SELECT u.id, u.nom, u.login, u.role, u.actif, g.nom AS gerant_nom 
        FROM utilisateurs u
        LEFT JOIN utilisateurs g ON g.id = u.gerant_id
        WHERE u.id = :mon_id_self OR u.gerant_id = :mon_id_vendeur
        ORDER BY u.role ASC, u.nom ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute([
    ':mon_id_self'    => $mon_id,
    ':mon_id_vendeur' => $mon_id
]);
$utilisateurs = $stmt->fetchAll();

// Inclusion du gabarit d'en-tête
require_once __DIR__ . '/../includes/header.php';
?>

<div class="carte">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <h2 class="carte-titre" style="margin-bottom: 0;">👥 Gestion des utilisateurs</h2>
        <a href="<?= BASE_URL ?>utilisateurs/ajouter.php" class="btn btn-primaire">
            ➕ Ajouter un utilisateur
        </a>
    </div>

    <p style="color: var(--couleur-texte-secondaire); margin-bottom: 16px;">
        Seul le gérant a accès à cette section. Les comptes désactivés ne peuvent plus se connecter à l'application.
    </p>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Nom complet</th>
                    <th>Identifiant (login)</th>
                    <th>Rôle</th>
                    <th>État du compte</th>
                    <th class="text-centre">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($utilisateurs)): ?>
                    <tr>
                        <td colspan="5" class="text-centre">Aucun utilisateur enregistré.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($utilisateurs as $u): ?>
                        <tr>
                            <td>
                                <!-- RÈGLE 3 : Protection XSS systématique avec htmlspecialchars -->
                                <strong><?= htmlspecialchars($u['nom']) ?></strong>
                                <?php if ((int)$u['id'] === (int)$_SESSION['user_id']): ?>
                                    <small style="color: var(--couleur-primaire); font-weight: bold;">(Vous)</small>
                                <?php endif; ?>
                            </td>
                            <td><code><?= htmlspecialchars($u['login']) ?></code></td>
                            <td>
                                <?php if ($u['role'] === 'gerant'): ?>
                                    <span style="background: #fef3c7; color: #92400e; padding: 4px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">
                                        ⭐ Gérant
                                    </span>
                                <?php else: ?>
                                    <span style="background: #e0e7ff; color: #3730a3; padding: 4px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">
                                        🛒 Vendeur
                                    </span>
                                    <?php if (!empty($u['gerant_nom'])): ?>
                                        <br><small style="color: var(--couleur-texte-secondaire);">Rattaché à : <?= htmlspecialchars($u['gerant_nom']) ?></small>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int)$u['actif'] === 1): ?>
                                    <span style="background: var(--couleur-succes-fond); color: var(--couleur-succes); padding: 4px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">
                                        ● Actif
                                    </span>
                                <?php else: ?>
                                    <span style="background: var(--couleur-alerte-fond); color: var(--couleur-alerte); padding: 4px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: bold;">
                                        ○ Désactivé
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-centre" style="white-space: nowrap;">
                                <!-- Lien de modification -->
                                <a href="<?= BASE_URL ?>utilisateurs/modifier.php?id=<?= (int)$u['id'] ?>" class="btn btn-sm btn-secondaire">
                                    ✏️ Modifier
                                </a>

                                <!-- RÈGLE 6 : Action de désactivation/réactivation en POST uniquement avec confirmation -->
                                <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                    <form action="<?= BASE_URL ?>utilisateurs/statut.php" method="POST" style="display: inline-block; margin-left: 6px;"
                                          onsubmit="return confirm('Voulez-vous vraiment <?= (int)$u['actif'] === 1 ? 'désactiver' : 'réactiver' ?> cet utilisateur ?');">
                                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                        <input type="hidden" name="nouveau_statut" value="<?= (int)$u['actif'] === 1 ? 0 : 1 ?>">
                                        <button type="submit" class="btn btn-sm <?= (int)$u['actif'] === 1 ? 'btn-danger' : 'btn-succes' ?>">
                                            <?= (int)$u['actif'] === 1 ? 'Désactiver' : 'Réactiver' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
