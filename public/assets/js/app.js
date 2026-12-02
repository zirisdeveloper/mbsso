/**
 * Scripts Vanilla JS de l'interface MBSSO (aucun framework externe, compatible CSP strict).
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    // 1. Formulaire LOGIN : indicateur de traitement pendant la connexion
    var loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', function () {
            var submitBtn = document.getElementById('loginSubmitBtn');
            var btnText = document.getElementById('loginBtnText');
            var spinner = document.getElementById('loginSpinner');
            if (submitBtn) {
                submitBtn.disabled = true;
            }
            if (btnText && btnText.dataset.loadingText) {
                btnText.textContent = btnText.dataset.loadingText;
            }
            if (spinner) {
                spinner.classList.remove('d-none');
            }
        });
    }

    // 2. Affichage / masquage du mot de passe sur LOGIN
    var togglePwdBtn = document.getElementById('togglePasswordBtn');
    var pwdInput = document.getElementById('password');
    if (togglePwdBtn && pwdInput) {
        togglePwdBtn.addEventListener('click', function () {
            var isPassword = pwdInput.getAttribute('type') === 'password';
            pwdInput.setAttribute('type', isPassword ? 'text' : 'password');
            var icon = togglePwdBtn.querySelector('i');
            if (icon) {
                icon.classList.toggle('bi-eye', !isPassword);
                icon.classList.toggle('bi-eye-slash', isPassword);
            }
        });
    }

    // 3. Redirection automatique après affichage du message mode déconnecté
    var offlineRedirectBox = document.getElementById('offlineRedirectBox');
    if (offlineRedirectBox && offlineRedirectBox.dataset.redirectUrl) {
        var targetUrl = offlineRedirectBox.dataset.redirectUrl;
        var countdownEl = document.getElementById('offlineCountdown');
        var seconds = 2;
        var timer = window.setInterval(function () {
            seconds -= 1;
            if (countdownEl && seconds >= 0) {
                countdownEl.textContent = String(seconds);
            }
            if (seconds <= 0) {
                window.clearInterval(timer);
                window.location.assign(targetUrl);
            }
        }, 1000);
    }

    // 4. Recherche instantanée et filtrage par catégorie sur HOME
    var appSearchInput = document.getElementById('appSearchInput');
    var categoryFilterBtns = document.querySelectorAll('[data-category-filter]');
    var activeCategory = 'ALL';

    function filterApps() {
        var query = appSearchInput ? appSearchInput.value.trim().toLowerCase() : '';
        var sections = document.querySelectorAll('[data-category-section]');
        var visibleTotal = 0;

        sections.forEach(function (section) {
            var sectionCat = section.dataset.categorySection || '';
            var cards = section.querySelectorAll('[data-app-card]');
            var visibleInSection = 0;

            cards.forEach(function (card) {
                var text = (card.dataset.searchText || '').toLowerCase();
                var matchesCat = activeCategory === 'ALL' || sectionCat === activeCategory;
                var matchesQuery = query === '' || text.indexOf(query) !== -1;
                var show = matchesCat && matchesQuery;
                card.classList.toggle('d-none', !show);
                if (show) {
                    visibleInSection += 1;
                    visibleTotal += 1;
                }
            });

            section.classList.toggle('d-none', visibleInSection === 0);
        });

        var emptyNotice = document.getElementById('emptySearchNotice');
        if (emptyNotice) {
            emptyNotice.classList.toggle('d-none', visibleTotal > 0);
        }
    }

    if (appSearchInput) {
        appSearchInput.addEventListener('input', filterApps);
    }

    categoryFilterBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeCategory = btn.dataset.categoryFilter || 'ALL';
            categoryFilterBtns.forEach(function (b) {
                b.classList.remove('btn-portal');
                b.classList.add('btn-outline-secondary');
            });
            btn.classList.remove('btn-outline-secondary');
            btn.classList.add('btn-portal');
            filterApps();
        });
    });

    // 5. Confirmation sur actions sensibles dans l'administration
    document.querySelectorAll('[data-confirm]').forEach(function (formOrBtn) {
        var eventType = formOrBtn.tagName === 'FORM' ? 'submit' : 'click';
        formOrBtn.addEventListener(eventType, function (ev) {
            var msg = formOrBtn.dataset.confirm || 'Confirmer cette action ?';
            if (!window.confirm(msg)) {
                ev.preventDefault();
            }
        });
    });

    // 6. Copie du secret client dans le presse-papiers
    var copySecretBtn = document.getElementById('copySecretBtn');
    var secretCodeValue = document.getElementById('secretCodeValue');
    if (copySecretBtn && secretCodeValue && navigator.clipboard) {
        copySecretBtn.addEventListener('click', function () {
            navigator.clipboard.writeText(secretCodeValue.textContent.trim()).then(function () {
                copySecretBtn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copié';
            });
        });
    }
});

