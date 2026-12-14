document.addEventListener('DOMContentLoaded', function () {
    var toggle = document.querySelector('[data-menu-toggle]');
    var sidebar = document.getElementById('appSidebar');

    if (toggle && sidebar) {
        toggle.addEventListener('click', function () {
            sidebar.classList.toggle('open');
        });
    }

    document.querySelectorAll('[data-confirm]').forEach(function (element) {
        element.addEventListener('click', function (event) {
            var message = element.getAttribute('data-confirm') || 'Confirmer cette action ?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
});

/* =========================================
   ADMIN SIDEBAR - CONSERVATION DU SCROLL
========================================= */

document.addEventListener('DOMContentLoaded', function () {

    var sidebarNavigation = document.querySelector('.admin-navigation');

    if (!sidebarNavigation) {
        return;
    }

    var scrollKey = 'adminSidebarScrollPosition';

    // Restaurer la dernière position du Sidebar
    var savedPosition = sessionStorage.getItem(scrollKey);

    if (savedPosition !== null) {
        requestAnimationFrame(function () {
            sidebarNavigation.scrollTop = parseInt(savedPosition, 10);
        });
    }

    // Enregistrer la position pendant le scroll
    sidebarNavigation.addEventListener('scroll', function () {
        sessionStorage.setItem(scrollKey, sidebarNavigation.scrollTop);
    });

    // Enregistrer la position avant de changer de page
    var sidebarLinks = sidebarNavigation.querySelectorAll('a');

    sidebarLinks.forEach(function (link) {
        link.addEventListener('click', function () {
            sessionStorage.setItem(
                scrollKey,
                sidebarNavigation.scrollTop
            );
        });
    });

});
