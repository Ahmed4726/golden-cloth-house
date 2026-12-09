import 'bootstrap/dist/css/bootstrap.min.css';
import '@fortawesome/fontawesome-free/css/all.min.css';
import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

if (document.getElementById('barcode-scanner')) {
    import('./barcode-scanner.js')
        .then(({ initializeBarcodeScanner }) => initializeBarcodeScanner())
        .catch((error) => {
            const message = document.getElementById('barcode-scanner-message');

            if (message) {
                message.className = 'alert alert-danger mb-0';
                message.textContent = 'The barcode scanner could not load. Refresh the page or enter the SKU manually.';
            }

            console.error(error);
        });
}


