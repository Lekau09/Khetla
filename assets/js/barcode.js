/**
 * Khetla — Barcode / QR Scanner
 * Uses Quagga2 (browser-native EAN-13, Code128, QR via mediaDevices).
 * API: openBarcodeScanner(onResult) / closeBarcodeScanner()
 */

(function() {
  let quaggaRunning = false;
  let _onResult     = null;

  // Create scanner modal once
  function getModal() {
    let modal = document.getElementById('barcode-modal');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.id = 'barcode-modal';
    modal.className = 'modal-overlay';
    modal.innerHTML = `
      <div class="modal" style="max-width:480px;">
        <div class="modal-header">
          <span class="modal-title"><i class="ti ti-scan"></i> Scan Barcode</span>
          <button class="modal-close" onclick="closeBarcodeScanner()">
            <i class="ti ti-x"></i>
          </button>
        </div>
        <div class="modal-body" style="padding:16px;">
          <div class="scanner-viewport" id="barcode-viewport">
            <div id="interactive" class="viewport" style="width:100%;height:100%;"></div>
            <div class="scanner-overlay">
              <div class="scanner-crosshair"></div>
            </div>
          </div>
          <div id="barcode-result" style="margin-top:12px;text-align:center;min-height:36px;">
            <span style="color:var(--text-muted);font-size:13px;">
              <i class="ti ti-camera"></i> Point camera at a barcode
            </span>
          </div>
          <div id="barcode-manual" style="margin-top:12px;">
            <div class="input-group">
              <span class="input-addon"><i class="ti ti-barcode"></i></span>
              <input type="text" id="barcode-manual-input" class="form-control"
                     placeholder="Or type barcode manually…" autocomplete="off">
              <button class="btn btn-primary" onclick="barcodeManualSubmit()" style="border-radius:0 var(--radius-sm) var(--radius-sm) 0;white-space:nowrap;">
                <i class="ti ti-search"></i> Lookup
              </button>
            </div>
          </div>
          <p style="font-size:11.5px;color:var(--text-muted);text-align:center;margin-top:8px;">
            Supports EAN-13, Code128, QR codes
          </p>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    // Manual input enter key
    modal.querySelector('#barcode-manual-input').addEventListener('keydown', e => {
      if (e.key === 'Enter') barcodeManualSubmit();
    });

    return modal;
  }

  window.openBarcodeScanner = function(onResult) {
    _onResult = onResult;
    const modal = getModal();
    modal.classList.add('open');
    document.body.style.overflow = 'hidden';

    // Load Quagga2 dynamically
    if (typeof Quagga === 'undefined') {
      const script = document.createElement('script');
      script.src = 'https://cdn.jsdelivr.net/npm/@ericblade/quagga2@1.2.6/dist/quagga.min.js';
      script.onload = startQuagga;
      script.onerror = () => {
        document.getElementById('barcode-result').innerHTML =
          '<span style="color:var(--danger)"><i class="ti ti-wifi-off"></i> Scanner unavailable offline — use manual entry below</span>';
      };
      document.head.appendChild(script);
    } else {
      startQuagga();
    }
  };

  window.closeBarcodeScanner = function() {
    stopQuagga();
    const modal = document.getElementById('barcode-modal');
    if (modal) {
      modal.classList.remove('open');
      document.body.style.overflow = '';
    }
    const result = document.getElementById('barcode-result');
    if (result) result.innerHTML = '<span style="color:var(--text-muted);font-size:13px;"><i class="ti ti-camera"></i> Point camera at a barcode</span>';
  };

  window.barcodeManualSubmit = function() {
    const input = document.getElementById('barcode-manual-input');
    if (!input || !input.value.trim()) return;
    handleBarcode(input.value.trim());
    input.value = '';
  };

  function startQuagga() {
    if (quaggaRunning) return;
    const viewport = document.getElementById('interactive');
    if (!viewport) return;

    Quagga.init({
      inputStream: {
        name: 'Live',
        type: 'LiveStream',
        target: viewport,
        constraints: {
          facingMode: 'environment',
          width:  { min: 320, ideal: 640, max: 1280 },
          height: { min: 240, ideal: 480, max: 960  },
        },
      },
      locator: { patchSize: 'medium', halfSample: true },
      numOfWorkers: navigator.hardwareConcurrency > 2 ? 2 : 1,
      frequency: 10,
      decoder: {
        readers: ['ean_reader', 'ean_8_reader', 'code_128_reader', 'code_39_reader', 'upc_reader'],
      },
      locate: true,
    }, err => {
      if (err) {
        const r = document.getElementById('barcode-result');
        if (r) r.innerHTML = '<span style="color:var(--warning)"><i class="ti ti-camera-off"></i> Camera unavailable — use manual entry below</span>';
        return;
      }
      Quagga.start();
      quaggaRunning = true;
    });

    // Debounce consecutive identical reads
    let lastCode = '';
    let lastTime = 0;
    Quagga.onDetected(result => {
      const code = result?.codeResult?.code;
      if (!code) return;
      const now = Date.now();
      if (code === lastCode && now - lastTime < 1500) return;
      lastCode = code;
      lastTime = now;
      handleBarcode(code);
    });
  }

  function stopQuagga() {
    if (typeof Quagga !== 'undefined' && quaggaRunning) {
      try { Quagga.stop(); } catch(e) {}
      quaggaRunning = false;
    }
  }

  function handleBarcode(code) {
    const resultEl = document.getElementById('barcode-result');
    if (resultEl) {
      resultEl.innerHTML = `
        <div style="display:flex;align-items:center;gap:8px;justify-content:center;">
          <i class="ti ti-check" style="color:var(--success);font-size:18px;"></i>
          <span style="font-family:var(--font-mono);font-weight:600;">${code}</span>
        </div>`;
    }

    // Look up product by barcode via API
    fetch(`/khetla/api/stock.php?barcode=${encodeURIComponent(code)}`, { credentials: 'same-origin' })
      .then(r => r.json())
      .then(data => {
        if (data && data.id) {
          if (typeof _onResult === 'function') {
            _onResult({ code, product: data });
          }
          closeBarcodeScanner();
        } else {
          if (resultEl) {
            resultEl.innerHTML += `<div style="color:var(--text-muted);font-size:12px;margin-top:4px;">No product found — try manual lookup</div>`;
          }
          if (typeof _onResult === 'function') {
            _onResult({ code, product: null });
          }
        }
      })
      .catch(() => {
        if (typeof _onResult === 'function') {
          _onResult({ code, product: null });
        }
      });
  }

})();

/**
 * Convenience: open scanner and fill a product select + price input.
 * Usage: openScannerForRow(selectEl, priceEl)
 */
function openScannerForSale(selectEl, priceEl) {
  openBarcodeScanner(({ code, product }) => {
    if (product && selectEl) {
      // Find matching option
      const opt = Array.from(selectEl.options).find(o => parseInt(o.value) === product.id);
      if (opt) {
        selectEl.value = product.id;
        selectEl.dispatchEvent(new Event('change'));
      }
    } else if (!product) {
      // Just fill barcode text for manual lookup
      const manual = document.getElementById('barcode-manual-input');
      if (manual) manual.value = code;
    }
  });
}
