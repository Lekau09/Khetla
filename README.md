# Khetla — Supply Chain Management System

A comprehensive supply chain management platform built for Lesotho SMEs. Khetla helps businesses track inventory, manage sales, forecast demand, and optimize supplier relationships.

## Features

- 📦 **Inventory Management** — Track stock levels, manage adjustments, and receive real-time alerts
- 📊 **Sales Analytics** — Record sales, view trends, and generate profitability reports
- 📈 **Demand Forecasting** — Predict future demand using historical data
- 🏪 **Multi-tenant Support** — Manage multiple business locations
- 💰 **Mobile Money Integration** — Record M-Pesa and other mobile money transactions
- 📲 **SMS Notifications** — Receive alerts and updates via SMS
- 👥 **Role-based Access** — Owner, Assistant, Supplier, and Admin roles
- 📱 **Progressive Web App** — Works offline with service worker support
- 🌍 **Multi-language** — English and Sesotho support

## Tech Stack

- **Backend:** PHP 7.4+
- **Database:** MySQL 5.7+
- **Frontend:** Vanilla JavaScript, HTML5, CSS3
- **Charts:** Chart.js
- **Barcodes:** JsBarcode
- **Server:** Apache (XAMPP)

## Requirements

- XAMPP (Apache + MySQL + PHP)
- PHP 7.4 or higher
- MySQL 5.7 or higher
- Modern web browser (Chrome, Firefox, Safari, Edge)

## Installation

### 1. Clone the Repository

```bash
git clone https://github.com/Lekau09/Khetla.git
cd Khetla
```

### 2. Place in XAMPP

Move the project folder to your XAMPP htdocs directory:

```
C:\xampp\htdocs\khetla
```

### 3. Start XAMPP Services

- Open XAMPP Control Panel
- Click **Start** for both **Apache** and **MySQL**

### 4. Run Database Setup

Visit the setup script in your browser:

```
http://localhost/khetla/setup.php
```

This will:
- Create the `khetla_db` database
- Build all required tables
- Seed demo data and users

### 5. Access the Application

```
http://localhost/khetla
```

## Demo Credentials

After setup, log in with one of these accounts:

| Role | Email | Password |
|------|-------|----------|
| **Owner** | mateboho@khetla.co.ls | owner123 |
| **Assistant** | lerato@khetla.co.ls | assist123 |
| **Supplier** | supplier@maseru-wholesale.co.ls | supply123 |
| **Admin** | admin@khetla.co.ls | admin123 |

## Project Structure

```
khetla/
├── admin/              # Admin panel (audit, users)
├── alerts/             # Alert management
├── api/                # REST API endpoints
├── assets/             # CSS, JavaScript, icons
├── auth/               # Login, register, password reset
├── forecast/           # Demand forecasting
├── includes/           # Core includes (db, auth, functions)
├── inventory/          # Stock management
├── mobile_money/       # Payment transaction logging
├── onboarding/         # Setup and thresholds
├── orders/             # Purchase order management
├── reports/            # Analytics and exports
├── sales/              # Sales recording and imports
├── settings/           # User settings
├── supplier/           # Supplier dashboard
├── index.php           # Dashboard
├── setup.php           # Database initialization
├── manifest.json       # PWA manifest
└── sw.js               # Service worker
```

## Key Features in Detail

### Inventory Management
- Real-time stock tracking
- Automated low-stock alerts
- Stock movement history
- Product categorization

### Sales & Orders
- Quick sales recording
- Bulk import from CSV
- Purchase order management
- Supplier order tracking

### Analytics
- Daily sales dashboard
- Weekly trends
- Profitability reports
- Staff performance tracking

### Forecasting
- Demand prediction using historical data
- Seasonal trend analysis
- Bullwhip effect tracking

## Database Connection

Connection settings are in `includes/db.php`:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'khetla_db');
```

For custom MySQL credentials, edit these values.

## API Endpoints

Key API endpoints (in `api/` directory):

- `POST /api/sales.php` — Record sales
- `POST /api/stock.php` — Update inventory
- `POST /api/ack_alert.php` — Acknowledge alerts
- `POST /api/set_lang.php` — Set language preference
- `GET /api/bullwhip.php` — Get bullwhip metrics

## Mobile Money Integration

Currently supports:
- M-Pesa transactions
- SMS-based simulators for testing
- Mobile money transaction history

## SMS Notifications

The system can send SMS alerts for:
- Low stock warnings
- High-value sales
- Order confirmations
- Custom alerts

## Troubleshooting

### "Too many redirects" error
- Clear browser cookies for localhost
- Try logging in from an incognito window

### Database connection failed
- Ensure MySQL is running in XAMPP
- Check database credentials in `includes/db.php`
- Verify `khetla_db` database exists

### Setup script not working
- Run directly from CLI: `php setup.php`
- Check XAMPP MySQL is running
- Verify file permissions

## Development

To add new features:

1. Create files in appropriate module folder
2. Include required files at the top:
   ```php
   require_once __DIR__ . '/includes/db.php';
   require_once __DIR__ . '/includes/auth.php';
   ```
3. Use `auth_required()` for protected pages
4. Test thoroughly before committing

## Contributing

Contributions are welcome! Please:

1. Fork the repository
2. Create a feature branch: `git checkout -b feature/my-feature`
3. Commit changes: `git commit -m "Add new feature"`
4. Push to branch: `git push origin feature/my-feature`
5. Open a pull request

## License

This project is proprietary software built for Lesotho SMEs. All rights reserved.

## Support

For issues, questions, or feature requests, please open an issue on GitHub.

---

**Built with ❤️ for Lesotho businesses**
