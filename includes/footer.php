<?php
/**
 * ====================================================================
 * FICHIER : includes/footer.php
 * RÔLE : Pied de page commun et chargement du script sidebar.js.
 * ====================================================================
 */
?>
            </main> <!-- Fin du conteneur principal -->

            <footer class="pied-page">
                <div class="conteneur">
                    <p>&copy; <?= date('Y') ?> Boutique de Quartier - Système de Gestion Commerciale (FCFA)</p>
                    <p><small>Application de gestion pour boutique locale - Côte d'Ivoire</small></p>
                </div>
            </footer>
        </div> <!-- Fin de conteneur-corps-app -->
    </div> <!-- Fin de app-disposition -->

    <?php $js_sidebar_ver = @filemtime(__DIR__ . '/../assets/js/sidebar.js') ?: time(); ?>
    <script src="<?= BASE_URL ?>assets/js/sidebar.js?v=<?= $js_sidebar_ver ?>"></script>
</body>
</html>
