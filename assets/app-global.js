/**
 * تأكيد تسجيل الخروج — نافذة Bootstrap عند توفرها، وإلا window.confirm
 */
(function () {
    'use strict';

    function isLogoutLink(anchor) {
        if (!anchor || anchor.tagName !== 'A') return false;
        var href = anchor.getAttribute('href');
        if (!href || href === '#' || href.indexOf('javascript:') === 0) return false;
        return /(^|\/)logout\.php(\?|$|#)/i.test(href);
    }

    function ensureModal() {
        var existing = document.getElementById('logoutConfirmModal');
        if (existing) return existing;

        var wrap = document.createElement('div');
        wrap.id = 'logoutConfirmModal';
        wrap.className = 'modal fade';
        wrap.setAttribute('tabindex', '-1');
        wrap.setAttribute('aria-labelledby', 'logoutConfirmModalLabel');
        wrap.setAttribute('aria-hidden', 'true');
        wrap.setAttribute('dir', 'rtl');
        wrap.classList.add('app-logout-modal');
        wrap.innerHTML =
            '<div class="modal-dialog modal-dialog-centered app-logout-modal__dialog" role="document">' +
            '<div class="modal-content app-logout-modal__content">' +
            '<div class="modal-header app-logout-modal__header">' +
            '<button type="button" class="btn-close app-logout-modal__close" data-bs-dismiss="modal" aria-label="إغلاق"></button>' +
            '<h5 class="modal-title app-logout-modal__title" id="logoutConfirmModalLabel">تأكيد تسجيل الخروج</h5>' +
            '</div>' +
            '<div class="modal-body app-logout-modal__body">هل أنت متأكد أنك تريد تسجيل الخروج من النظام؟</div>' +
            '<div class="modal-footer app-logout-modal__footer">' +
            '<button type="button" class="btn btn-outline-dark app-logout-modal__btn-cancel" data-bs-dismiss="modal">إلغاء</button>' +
            '<button type="button" class="btn btn-danger app-logout-modal__btn-logout" id="logoutConfirmProceed"><i class="bx bx-log-out" aria-hidden="true"></i> تسجيل الخروج</button>' +
            '</div>' +
            '</div></div>';
        document.body.appendChild(wrap);
        return wrap;
    }

    function init() {
        var pendingHref = '';
        var modalEl = ensureModal();
        var proceedBtn = document.getElementById('logoutConfirmProceed');

        document.addEventListener('click', function (e) {
            var a = e.target.closest('a');
            if (!isLogoutLink(a)) return;
            e.preventDefault();
            pendingHref = a.getAttribute('href') || '';

            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                modal.show();
            } else {
                if (window.confirm('هل أنت متأكد أنك تريد تسجيل الخروج من النظام؟')) {
                    window.location.href = pendingHref;
                }
            }
        });

        if (proceedBtn) {
            proceedBtn.addEventListener('click', function () {
                if (pendingHref) {
                    window.location.href = pendingHref;
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
