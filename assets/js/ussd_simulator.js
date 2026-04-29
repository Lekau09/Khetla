/**
 * Khetla — USSD Simulator (ussd_simulator.js)
 * Simulates a *123# session-based menu without a real aggregator.
 */

const USSD_MENUS = {
  main: {
    header: 'CON Khetla *123#',
    body:
`Welcome to Khetla
Supply Chain Platform

1. Check Stock
2. Record a Sale
3. View Orders
4. Alerts & Reorders
0. Exit`,
    options: {
      '1': 'stock_menu',
      '2': 'sale_start',
      '3': 'orders_menu',
      '4': 'alerts_menu',
      '0': 'exit',
    }
  },

  stock_menu: {
    header: 'CON Stock Check',
    body:
`Enter product number:
1. Maize Meal 5kg
2. Sunflower Oil 2L
3. Mageu 500ml
4. Washing Powder 1kg
5. Cooking Oil 5L
0. Back`,
    options: {
      '1': 'stock_1',
      '2': 'stock_3',
      '3': 'stock_5',
      '4': 'stock_7',
      '5': 'stock_4',
      '0': 'main',
    }
  },

  stock_1: {
    header: 'END Khetla Stock',
    body: `Maize Meal 5kg
Current stock: 48 bags
Reorder threshold: 20
Status: OK ✓

Reply SALE 001 {qty} to sell`,
    options: {},
    terminal: true,
  },

  stock_3: {
    header: 'END Khetla Stock',
    body: `Sunflower Oil 2L
Current stock: 30 bottles
Reorder threshold: 12
Status: OK ✓`,
    options: {},
    terminal: true,
  },

  stock_4: {
    header: 'END ⚠ LOW STOCK',
    body: `Cooking Oil 5L
Current stock: 8 bottles
Reorder threshold: 10
Status: BELOW THRESHOLD!

Send order? Reply YES to confirm
order of 20 units from Maseru
Wholesale Co.`,
    options: {},
    terminal: true,
  },

  stock_5: {
    header: 'END Khetla Stock',
    body: `Mageu 500ml
Current stock: 120 bottles
Reorder threshold: 40
Status: OK ✓`,
    options: {},
    terminal: true,
  },

  stock_7: {
    header: 'END Khetla Stock',
    body: `Washing Powder 1kg
Current stock: 40 bags
Reorder threshold: 15
Status: OK ✓`,
    options: {},
    terminal: true,
  },

  sale_start: {
    header: 'CON Record Sale',
    body:
`Select product:
1. Maize Meal 5kg - LSL 55
2. Sunflower Oil 2L - LSL 48
3. Mageu 500ml - LSL 9.00
4. Other (use SMS)
0. Back`,
    options: {
      '1': 'sale_qty_1',
      '2': 'sale_qty_2',
      '3': 'sale_qty_3',
      '4': 'main',
      '0': 'main',
    }
  },

  sale_qty_1: {
    header: 'CON Maize Meal 5kg',
    body:
`Price: LSL 55.00/bag
Enter quantity:
1. 1 bag  → LSL 55
2. 2 bags → LSL 110
3. 5 bags → LSL 275
4. Other qty (use SMS)
0. Back`,
    options: {
      '1': 'sale_confirm_1_1',
      '2': 'sale_confirm_1_2',
      '3': 'sale_confirm_1_5',
      '0': 'sale_start',
    }
  },

  sale_confirm_1_1: {
    header: 'CON Confirm Sale',
    body:
`Maize Meal 5kg × 1
Total: LSL 55.00

Payment:
1. Cash
2. M-Pesa
3. EcoCash
0. Cancel`,
    options: {
      '1': 'sale_done',
      '2': 'sale_done_mpesa',
      '3': 'sale_done',
      '0': 'main',
    }
  },

  sale_confirm_1_2: {
    header: 'CON Confirm Sale',
    body:
`Maize Meal 5kg × 2
Total: LSL 110.00

Payment:
1. Cash
2. M-Pesa
3. EcoCash
0. Cancel`,
    options: {
      '1': 'sale_done',
      '2': 'sale_done_mpesa',
      '3': 'sale_done',
      '0': 'main',
    }
  },

  sale_confirm_1_5: {
    header: 'CON Confirm Sale',
    body:
`Maize Meal 5kg × 5
Total: LSL 275.00

Payment:
1. Cash
2. M-Pesa
3. EcoCash
0. Cancel`,
    options: {
      '1': 'sale_done',
      '2': 'sale_done_mpesa',
      '3': 'sale_done',
      '0': 'main',
    }
  },

  sale_qty_2: {
    header: 'CON Sunflower Oil 2L',
    body: `Price: LSL 48.00
Enter qty:\n1. 1 bottle → LSL 48\n2. 3 bottles → LSL 144\n0. Back`,
    options: { '1': 'sale_done', '2': 'sale_done', '0': 'sale_start' }
  },

  sale_qty_3: {
    header: 'CON Mageu 500ml',
    body: `Price: LSL 9.00
Enter qty:\n1. 5 → LSL 45\n2. 10 → LSL 90\n3. 20 → LSL 180\n0. Back`,
    options: { '1': 'sale_done', '2': 'sale_done', '3': 'sale_done', '0': 'sale_start' }
  },

  sale_done: {
    header: 'END ✓ Sale Recorded',
    body: `Sale recorded successfully.
Stock updated automatically.

Khetla will send you an SMS
confirmation shortly.

Thank you!`,
    options: {},
    terminal: true,
  },

  sale_done_mpesa: {
    header: 'END ✓ Sale Recorded',
    body: `Sale recorded successfully.

Send M-Pesa payment to:
Khetla Business: 7654321
Then reply MPESA {ref} to confirm.

Thank you!`,
    options: {},
    terminal: true,
  },

  orders_menu: {
    header: 'CON Purchase Orders',
    body: `Active Orders:
#3 - Maseru Wholesale - SENT
#2 - Lesotho Millers - DISPATCHED
#1 - Maseru Wholesale - DELIVERED

1. View order #3
2. View order #2
0. Back`,
    options: {
      '1': 'order_3',
      '2': 'order_2',
      '0': 'main',
    }
  },

  order_3: {
    header: 'END Order #3',
    body: `Supplier: Maseru Wholesale
Status: SENT
Expected: 03 May 2026

Items:
- Maize Meal 5kg × 40
- Cooking Oil 5L × 15

Total: ~LSL 2,760`,
    options: {},
    terminal: true,
  },

  order_2: {
    header: 'END Order #2',
    body: `Supplier: Lesotho Millers
Status: DISPATCHED
Expected: 30 Apr 2026

Items:
- Sorghum Flour 2kg × 20
- Maize Meal 5kg × 30

Total: ~LSL 1,820`,
    options: {},
    terminal: true,
  },

  alerts_menu: {
    header: 'CON Alerts (3 active)',
    body: `1. ⚠ LOW: Cooking Oil 5L (8u)
2. ⚠ LOW: Milk 1L (6u)
3. 📊 Bullwhip alert: Maize Meal

1. Order Cooking Oil now
2. Order Milk now
0. Back`,
    options: {
      '1': 'order_confirm_oil',
      '2': 'order_confirm_milk',
      '0': 'main',
    }
  },

  order_confirm_oil: {
    header: 'END ✓ Order Created',
    body: `Draft order created:
Cooking Oil 5L × 20 units
Supplier: Maseru Wholesale Co.

Open Khetla app to review
and send the order.`,
    options: {},
    terminal: true,
  },

  order_confirm_milk: {
    header: 'END ✓ Order Created',
    body: `Draft order created:
Full Cream Milk 1L × 30 units
Supplier: Maseru Wholesale Co.

Open Khetla app to review
and send the order.`,
    options: {},
    terminal: true,
  },

  exit: {
    header: 'END Goodbye',
    body: 'Thank you for using Khetla.\nHa re sale hantle! 🇱🇸',
    options: {},
    terminal: true,
  }
};

// ── USSD Engine ──────────────────────────────────────────────────────────────

class USSDSimulator {
  constructor() {
    this.screen   = document.getElementById('ussd-screen-body');
    this.header   = document.getElementById('ussd-screen-header');
    this.input    = document.getElementById('ussd-input');
    this.dialBtn  = document.getElementById('ussd-dial-btn');
    this.dialCode = document.getElementById('ussd-dialcode');
    this.current  = null;
    this.log      = [];

    if (!this.screen) return;
    this.dialBtn?.addEventListener('click', () => this.dialUSSD());
    this.input?.addEventListener('keydown', e => {
      if (e.key === 'Enter') this.handleInput();
    });
    document.getElementById('ussd-submit')?.addEventListener('click', () => this.handleInput());
    document.getElementById('ussd-reset')?.addEventListener('click', () => this.reset());
  }

  dialUSSD() {
    const code = this.dialCode?.value?.trim() || '*123#';
    if (code === '*123#' || code === '') {
      this.goto('main');
      this.input.placeholder = 'Enter option…';
    } else {
      this.showText('CON Error', `Unknown shortcode: ${code}\nValid codes: *123#`);
    }
  }

  goto(menuKey) {
    const menu = USSD_MENUS[menuKey];
    if (!menu) { this.showText('END Error', 'Unknown menu.'); return; }
    this.current = menuKey;
    this.render(menu);
  }

  render(menu) {
    if (this.header) this.header.textContent = menu.header || 'Khetla';
    if (this.screen) this.screen.textContent = menu.body || '';

    const submitBtn = document.getElementById('ussd-submit');
    const row = document.getElementById('ussd-input-row');
    if (menu.terminal) {
      if (row) row.style.display = 'none';
      if (submitBtn) submitBtn.style.display = 'none';
    } else {
      if (row) row.style.display = 'flex';
      if (submitBtn) submitBtn.style.display = '';
    }
  }

  handleInput() {
    const val = this.input?.value?.trim();
    if (!val) return;
    const menu = USSD_MENUS[this.current];
    if (!menu) return;
    this.input.value = '';

    const next = menu.options[val];
    if (next) {
      this.goto(next);
    } else {
      this.showText('CON Invalid option', `"${val}" is not a valid option.\n\nPress Back or re-enter.`);
    }
  }

  showText(header, text) {
    if (this.header) this.header.textContent = header;
    if (this.screen) this.screen.textContent = text;
  }

  reset() {
    this.current = null;
    if (this.header) this.header.textContent = 'Dial *123# to begin';
    if (this.screen) this.screen.textContent = 'Enter shortcode above and press DIAL.';
    const row = document.getElementById('ussd-input-row');
    if (row) row.style.display = 'none';
  }
}

// ── SMS Simulator ────────────────────────────────────────────────────────────

class SMSSimulator {
  constructor() {
    this.input   = document.getElementById('sms-input');
    this.sendBtn = document.getElementById('sms-send-btn');
    this.msgArea = document.getElementById('sms-messages');
    if (!this.input) return;

    this.sendBtn?.addEventListener('click', () => this.sendSMS());
    this.input.addEventListener('keydown', e => { if (e.key === 'Enter') this.sendSMS(); });
  }

  sendSMS() {
    const text = this.input?.value?.trim();
    if (!text) return;
    this.input.value = '';

    // Show outgoing bubble
    this.appendBubble('out', text);

    // Send to server
    fetch('/khetla/api/simulate_sms.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'message=' + encodeURIComponent(text)
    })
    .then(r => r.json())
    .then(data => {
      setTimeout(() => {
        this.appendBubble('in', data.reply || 'Message received.');
      }, 600);
    })
    .catch(() => {
      setTimeout(() => {
        this.appendBubble('in', `Khetla: Command processed (offline demo).`);
      }, 600);
    });
  }

  appendBubble(dir, text) {
    const bubble = document.createElement('div');
    bubble.className = `sms-bubble ${dir}`;
    const now = new Date().toLocaleTimeString('en-LS', { hour: '2-digit', minute: '2-digit' });
    bubble.innerHTML = `${this.escapeHTML(text)}<div class="time">${now}</div>`;
    this.msgArea?.appendChild(bubble);
    this.msgArea.scrollTop = this.msgArea.scrollHeight;
  }

  escapeHTML(str) {
    return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  }
}

// ── Init ─────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  window.ussdSim = new USSDSimulator();
  window.smsSim  = new SMSSimulator();

  // Pre-load a welcome SMS
  setTimeout(() => {
    const msgArea = document.getElementById('sms-messages');
    if (msgArea && msgArea.children.length === 0) {
      const bubble = document.createElement('div');
      bubble.className = 'sms-bubble in';
      bubble.innerHTML = `Khetla: Welcome! Try: <strong>SALE 001 2 55.00</strong> or <strong>STOCK 001</strong> or <strong>HELP</strong><div class="time">System</div>`;
      msgArea.appendChild(bubble);
    }

    // Init USSD idle state
    const ussdSim = window.ussdSim;
    if (ussdSim) ussdSim.reset();
  }, 100);
});
