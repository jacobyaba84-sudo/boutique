<?php
/**
 * ====================================================================
 * FICHIER : includes/footer.php
 * RÔLE : Pied de page commun fermant la disposition de l'application
 *        et intégrant le script interactif de la navigation latérale mobile.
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

    <!-- Script JavaScript pour le basculement responsive de la sidebar sur mobile -->
    <script>
    document.addEventListener("DOMContentLoaded", function () {
        const btnToggle = document.getElementById("btn-toggle-sidebar");
        const btnFermer = document.getElementById("btn-fermer-sidebar");
        const sidebar   = document.getElementById("barre-laterale");
        const overlay   = document.getElementById("sidebar-overlay");

        function ouvrirSidebar() {
            if (sidebar) sidebar.classList.add("ouvert");
            if (overlay) overlay.classList.add("visible");
            document.body.style.overflow = "hidden"; // Empêche le défilement arrière-plan
        }

        function fermerSidebar() {
            if (sidebar) sidebar.classList.remove("ouvert");
            if (overlay) overlay.classList.remove("visible");
            document.body.style.overflow = "";
        }

        if (btnToggle) btnToggle.addEventListener("click", ouvrirSidebar);
        if (btnFermer) btnFermer.addEventListener("click", fermerSidebar);
        if (overlay) overlay.addEventListener("click", fermerSidebar);

        // Fermeture automatique lors de l'appui sur la touche Echap
        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape" && sidebar && sidebar.classList.contains("ouvert")) {
                fermerSidebar();
            }
        });
    });
    </script>
</body>
</html>
