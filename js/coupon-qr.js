(function () {
    'use strict';

    document.querySelectorAll('.puzzlepath-coupon-qr').forEach(function (control) {
        var button = control.querySelector('button');
        var output = control.querySelector('.puzzlepath-qr-output');

        button.addEventListener('click', function () {
            var qr = window.qrcode(0, 'M');
            qr.addData(button.dataset.qrUrl);
            qr.make();
            var svg = qr.createSvgTag(5);
            var image = document.createElement('img');
            var download = document.createElement('a');
            image.alt = 'QR code for this coupon';
            image.style.cssText = 'display:block;max-width:100%;height:auto;margin:8px 0;';
            image.src = URL.createObjectURL(new Blob([svg], {type: 'image/svg+xml'}));
            download.href = image.src;
            download.download = 'puzzlepath-coupon-qr.svg';
            download.textContent = 'Download QR code (SVG)';
            output.append(image, download);
            button.hidden = true;
        });
    });
})();
