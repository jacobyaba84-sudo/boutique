<?php
/**
 * ====================================================================
 * FICHIER : includes/footer.php
 * RÔLE : Pied de page commun fermant les balises HTML principales
 *        (fin de la balise <main>, pied de page et fin du document).
 * ====================================================================
 * Pourquoi ce fichier existe-t-il ?
 * Il complète le fichier header.php. Chaque page qui inclut header.php
 * doit impérativement inclure footer.php à la fin pour fermer proprement
 * les balises HTML et garantir un code valide.
 */
?>
    </main> <!-- Fin du conteneur principal -->

    <footer class="pied-page">
        <div class="conteneur">
            <p>&copy; <?= date('Y') ?> Boutique de Quartier - Système de Gestion Commerciale (FCFA)</p>
            <p><small>Application développée pour le projet L2 - PHP procédural &amp; MySQL</small></p>
        </div>
    </footer>
</body>
</html>
