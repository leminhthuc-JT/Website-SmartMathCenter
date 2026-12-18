/* Modal thanh toán QR học phí: dùng qrcode-generator ở /js/qrcode.min.js (không gọi dịch vụ ngoài). */
(function () {
    'use strict';
    var dialog = document.getElementById('qr-dialog');
    if (!dialog) {
        return;
    }
    var figure = document.getElementById('qr-figure');
    var amountEl = document.getElementById('qr-amount');
    var contentEl = document.getElementById('qr-content');
    var dkInput = document.getElementById('qr-dk');
    var phieuInput = document.getElementById('qr-phieu');

    function qrType(length) {
        if (length <= 213) { return 10; }
        if (length <= 251) { return 11; }
        if (length <= 287) { return 12; }
        if (length <= 331) { return 13; }
        if (length <= 362) { return 14; }
        return 15;
    }

    function openModal(button) {
        var payload = button.getAttribute('data-qr') || '';
        amountEl.textContent = button.getAttribute('data-amount') || '';
        contentEl.textContent = button.getAttribute('data-content') || '';
        figure.innerHTML = '';
        if (payload && typeof qrcode === 'function') {
            try {
                var qr = qrcode(qrType(payload.length), 'M');
                qr.addData(payload);
                qr.make();
                figure.innerHTML = qr.createSvgTag(6, 4);
            } catch (error) {
                figure.textContent = 'Không tạo được mã QR.';
            }
        }
        if (dkInput) {
            dkInput.value = button.getAttribute('data-dk') || '';
        }
        if (phieuInput) {
            phieuInput.value = button.getAttribute('data-phieu') || '';
        }
        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) {
                dialog.showModal();
            }
        } else {
            dialog.setAttribute('open', 'open');
        }
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.qr-open');
        if (button) openModal(button);
    });

    dialog.addEventListener('click', function (event) {
        if (event.target === dialog || event.target.hasAttribute('data-qr-close')) {
            if (typeof dialog.close === 'function') {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
        }
    });
})();
