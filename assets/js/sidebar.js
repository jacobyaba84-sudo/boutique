/**
 * ====================================================================
 * FICHIER : assets/js/sidebar.js
 * RÔLE : Gestion interactive, fluide et persistante du menu latéral.
 * ====================================================================
 * Pourquoi un fichier JS dédié avec localStorage ?
 * 1. Mémorise si la barre latérale est repliée ou dépliée sur ordinateur.
 * 2. Mémorise l'état ouvert/fermé de chaque sous-menu (groupe).
 * 3. Mémorise et restaure la position de défilement (scrollTop) du menu
 *    afin qu'un clic sur un lien situé en bas (ex: Corbeille, Journal)
 *    ne fasse pas remonter brutalement la barre latérale en haut de page.
 * 4. Gère le menu burger responsive sur smartphone/tablette.
 */

document.addEventListener("DOMContentLoaded", function () {
    const root       = document.documentElement;
    const btnToggle  = document.getElementById("btn-toggle-sidebar");
    const btnFermer  = document.getElementById("btn-fermer-sidebar");
    const btnReplier = document.getElementById("btn-replier-sidebar");
    const sidebar    = document.getElementById("barre-laterale");
    const overlay    = document.getElementById("sidebar-overlay");

    const CLE_REPLIEE = "boutique_sidebar_repliee";
    const CLE_GROUPES = "boutique_sidebar_groupes_fermes";
    const CLE_SCROLL  = "boutique_sidebar_scroll";

    // ================================================================
    // 1. GESTION RESPONSIVE MOBILE (OUVERTURE / FERMETURE BURGER)
    // ================================================================
    function ouvrirSidebarMobile() {
        if (sidebar) sidebar.classList.add("ouvert");
        if (overlay) overlay.classList.add("visible");
        document.body.style.overflow = "hidden";
    }

    function fermerSidebarMobile() {
        if (sidebar) sidebar.classList.remove("ouvert");
        if (overlay) overlay.classList.remove("visible");
        document.body.style.overflow = "";
    }

    if (btnToggle) btnToggle.addEventListener("click", ouvrirSidebarMobile);
    if (btnFermer) btnFermer.addEventListener("click", fermerSidebarMobile);
    if (overlay) overlay.addEventListener("click", fermerSidebarMobile);

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && sidebar && sidebar.classList.contains("ouvert")) {
            fermerSidebarMobile();
        }
    });

    // ================================================================
    // 2. MODE COMPACT DESKTOP (REPLIÉ / DÉPLIÉ) PERSISTANT
    // ================================================================
    function majIconeReplier() {
        if (!btnReplier) return;
        const estRepliee = root.classList.contains("sidebar-repliee");
        btnReplier.textContent = estRepliee ? "▶" : "◀";
    }
    majIconeReplier();

    if (btnReplier) {
        btnReplier.addEventListener("click", function () {
            root.classList.toggle("sidebar-repliee");
            const estRepliee = root.classList.contains("sidebar-repliee");
            try {
                localStorage.setItem(CLE_REPLIEE, estRepliee ? "1" : "0");
            } catch (e) {}
            majIconeReplier();
        });
    }

    // ================================================================
    // 3. SOUS-MENUS REPLIABLES PERSISTANTS
    // ================================================================
    let groupesFermes = [];
    try {
        groupesFermes = JSON.parse(localStorage.getItem(CLE_GROUPES) || "[]");
        if (!Array.isArray(groupesFermes)) groupesFermes = [];
    } catch (e) {
        groupesFermes = [];
    }

    document.querySelectorAll(".sidebar-groupe[data-groupe]").forEach(function (groupe) {
        const nom = groupe.getAttribute("data-groupe");
        const aLienActif = groupe.querySelector(".sidebar-lien.actif") !== null;

        if (groupesFermes.includes(nom) && !aLienActif) {
            groupe.classList.add("ferme");
        } else if (aLienActif && groupesFermes.includes(nom)) {
            groupesFermes = groupesFermes.filter(function (g) { return g !== nom; });
            try {
                localStorage.setItem(CLE_GROUPES, JSON.stringify(groupesFermes));
            } catch (e) {}
        }

        const btnGroupe = groupe.querySelector(".sidebar-groupe-btn");
        if (btnGroupe) {
            btnGroupe.addEventListener("click", function () {
                groupe.classList.toggle("ferme");
                const estFerme = groupe.classList.contains("ferme");
                if (estFerme && !groupesFermes.includes(nom)) {
                    groupesFermes.push(nom);
                } else if (!estFerme) {
                    groupesFermes = groupesFermes.filter(function (g) { return g !== nom; });
                }
                try {
                    localStorage.setItem(CLE_GROUPES, JSON.stringify(groupesFermes));
                } catch (e) {}
            });
        }
    });

    // ================================================================
    // 4. RESTAURATION DU SCROLL DE LA SIDEBAR (ÉVITE LE SAUT EN HAUT)
    // ================================================================
    if (sidebar) {
        try {
            const savedScroll = parseInt(localStorage.getItem(CLE_SCROLL) || "0", 10);
            if (!isNaN(savedScroll) && savedScroll > 0) {
                sidebar.scrollTop = savedScroll;
            }
        } catch (e) {}

        // S'assure que le lien actif reste visible à l'écran si hors champ
        const lienActif = sidebar.querySelector(".sidebar-lien.actif");
        if (lienActif) {
            const rectSidebar = sidebar.getBoundingClientRect();
            const rectLien    = lienActif.getBoundingClientRect();
            if (rectLien.top < rectSidebar.top || rectLien.bottom > rectSidebar.bottom) {
                lienActif.scrollIntoView({ block: "nearest" });
            }
        }

        // Sauvegarde du scroll avant de quitter la page ou lors du défilement
        sidebar.addEventListener("scroll", function () {
            try {
                localStorage.setItem(CLE_SCROLL, String(sidebar.scrollTop));
            } catch (e) {}
        });

        sidebar.querySelectorAll("a.sidebar-lien").forEach(function (lien) {
            lien.addEventListener("click", function () {
                try {
                    localStorage.setItem(CLE_SCROLL, String(sidebar.scrollTop));
                } catch (e) {}
            });
        });
    }

    // Retire la feuille temporaire d'init et réactive les transitions CSS
    const styleInit = document.getElementById("style-sidebar-init");
    if (styleInit) styleInit.remove();

    requestAnimationFrame(function () {
        root.classList.remove("sans-transition");
    });
});
