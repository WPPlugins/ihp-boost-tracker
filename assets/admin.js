(function () {
    'use strict';

    function initPackageSelector() {
        var pkgSel = document.getElementById('ihpb_pkg_sel');
        var monSel = document.getElementById('ihpb_mon_sel');
        var bdBtn  = document.getElementById('ihpb_pay_bd');
        var ppBtn  = document.getElementById('ihpb_pay_pp');
        var wrap   = document.getElementById('ihpb_billing_card');

        if (!pkgSel || !monSel || !bdBtn || !ppBtn || !wrap) {
            return;
        }

        var dashBase = wrap.getAttribute('data-dash-base') || 'https://boost.ihp.bd/dashboard.php';

        function updateLinks() {
            var p = encodeURIComponent(pkgSel.value);
            var m = encodeURIComponent(monSel.value);
            bdBtn.href = dashBase + '?tab=billing&lang=bn&plan=' + p + '&months=' + m;
            ppBtn.href = dashBase + '?tab=billing&lang=en&plan=' + p + '&months=' + m;
        }

        pkgSel.addEventListener('change', updateLinks);
        monSel.addEventListener('change', updateLinks);
        updateLinks();
    }

    function initDisconnectConfirm() {
        var form = document.getElementById('ihpb_disconnect_form');
        if (!form) {
            return;
        }
        form.addEventListener('submit', function (e) {
            var msg = form.getAttribute('data-confirm') || 'Disconnect IHP Boost account from this site?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initPackageSelector();
        initDisconnectConfirm();
    });
})();
