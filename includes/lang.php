<?php
/**
 * Khetla — i18n Language Strings
 * Returns a translated string for the current language.
 */

function t(string $key): string {
    static $strings = [];
    if (empty($strings)) {
        $strings = lang_strings();
    }
    $lang = user_lang();
    return $strings[$lang][$key] ?? $strings['en'][$key] ?? $key;
}

function lang_strings(): array {
    return [
        'en' => [
            // Nav
            'nav.dashboard'      => 'Dashboard',
            'nav.sales'          => 'Sales',
            'nav.inventory'      => 'Inventory',
            'nav.forecast'       => 'Forecast',
            'nav.orders'         => 'Orders',
            'nav.supplier'       => 'Supplier Portal',
            'nav.mobile_money'   => 'Mobile Money',
            'nav.reports'        => 'Reports',
            'nav.alerts'         => 'Alerts',
            'nav.simulator'      => 'Feature Phone',
            'nav.admin'          => 'Admin',
            'nav.logout'         => 'Logout',

            // Dashboard
            'dash.title'         => 'Dashboard',
            'dash.today_sales'   => "Today's Sales",
            'dash.stock_items'   => 'Stock Items',
            'dash.pending_orders'=> 'Pending Orders',
            'dash.bullwhip'      => 'Bullwhip Index',
            'dash.recent_sales'  => 'Recent Sales',
            'dash.alerts'        => 'Active Alerts',
            'dash.trend'         => '28-Day Sales Trend',
            'dash.low_stock'     => 'Low Stock Items',

            // Sales
            'sales.title'        => 'Sales',
            'sales.new'          => 'New Sale',
            'sales.product'      => 'Product',
            'sales.qty'          => 'Quantity',
            'sales.price'        => 'Unit Price',
            'sales.method'       => 'Payment Method',
            'sales.total'        => 'Total',
            'sales.record'       => 'Record Sale',
            'sales.cash'         => 'Cash',
            'sales.mpesa'        => 'M-Pesa',
            'sales.ecocash'      => 'EcoCash',
            'sales.add_item'     => '+ Add Item',
            'sales.history'      => 'Sales History',

            // Inventory
            'inv.title'          => 'Inventory',
            'inv.add_product'    => 'Add Product',
            'inv.sku'            => 'SKU',
            'inv.name'           => 'Product Name',
            'inv.stock'          => 'Stock',
            'inv.cost'           => 'Unit Cost',
            'inv.price'          => 'Price',
            'inv.reorder'        => 'Reorder At',
            'inv.supplier'       => 'Supplier',
            'inv.category'       => 'Category',
            'inv.adjust'         => 'Adjust Stock',
            'inv.movements'      => 'Stock Movements',

            // Forecast
            'fc.title'           => 'Demand Forecast',
            'fc.horizon'         => 'Forecast Horizon',
            'fc.model'           => 'Model',
            'fc.sma'             => 'Simple Moving Average',
            'fc.hw'              => 'Holt-Winters',
            'fc.prediction'      => 'Predicted Demand',
            'fc.rop'             => 'Reorder Point',
            'fc.safety'          => 'Safety Stock',
            'fc.suggest'         => 'Create Order',
            'fc.days'            => 'days',

            // Orders
            'po.title'           => 'Purchase Orders',
            'po.new'             => 'New Order',
            'po.status.draft'    => 'Draft',
            'po.status.sent'     => 'Sent',
            'po.status.confirmed'=> 'Confirmed',
            'po.status.dispatched'=>'Dispatched',
            'po.status.delivered'=> 'Delivered',
            'po.status.cancelled'=> 'Cancelled',

            // Alerts
            'alert.type.stockout'  => 'Stockout Risk',
            'alert.type.overstock' => 'Overstock',
            'alert.type.bullwhip'  => 'Bullwhip Alert',
            'alert.type.reorder'   => 'Reorder Suggestion',
            'alert.type.anomaly'   => 'Demand Anomaly',
            'alert.type.info'      => 'Info',
            'alert.acknowledge'    => 'Acknowledge',

            // General
            'btn.save'           => 'Save',
            'btn.cancel'         => 'Cancel',
            'btn.delete'         => 'Delete',
            'btn.edit'           => 'Edit',
            'btn.view'           => 'View',
            'btn.export_csv'     => 'Export CSV',
            'btn.export_pdf'     => 'Export PDF',
            'lbl.date'           => 'Date',
            'lbl.actions'        => 'Actions',
            'lbl.search'         => 'Search…',
            'msg.no_records'     => 'No records found.',
        ],

        // ── Sesotho ─────────────────────────────────────────────────────────
        'st' => [
            'nav.dashboard'      => 'Leqephe la Boholo',
            'nav.sales'          => 'Thekiso',
            'nav.inventory'      => 'Thepa',
            'nav.forecast'       => 'Porofeto',
            'nav.orders'         => 'Liodara',
            'nav.supplier'       => 'Sebaka sa Morekisi',
            'nav.mobile_money'   => 'Chelete ea Mohala',
            'nav.reports'        => 'Lipehelo',
            'nav.alerts'         => 'Litsebiso',
            'nav.simulator'      => 'Mohala oa Feature',
            'nav.admin'          => 'Tsamaiso',
            'nav.logout'         => 'Tsoa',

            'dash.title'         => 'Leqephe la Boholo',
            'dash.today_sales'   => 'Thekiso ea Kajeno',
            'dash.stock_items'   => 'Lithepa tse Teng',
            'dash.pending_orders'=> 'Liodara tse Emetse',
            'dash.bullwhip'      => 'Sesupo sa Bullwhip',
            'dash.recent_sales'  => 'Thekiso ea Morao',
            'dash.alerts'        => 'Litsebiso tse Phethahang',
            'dash.trend'         => 'Ts\'ebetso ea Matsatsi a 28',
            'dash.low_stock'     => 'Thepa e Ncolang',

            'sales.title'        => 'Thekiso',
            'sales.new'          => 'Thekiso e Ncha',
            'sales.product'      => 'Sehlahisoa',
            'sales.qty'          => 'Palo',
            'sales.price'        => 'Theko',
            'sales.method'       => 'Mokhoa oa Tefo',
            'sales.total'        => 'Kakaretso',
            'sales.record'       => 'Rekhota Thekiso',
            'sales.cash'         => 'Chelete ea Nqa',
            'sales.mpesa'        => 'M-Pesa',
            'sales.ecocash'      => 'EcoCash',
            'sales.add_item'     => '+ Eketsa Sehlahisoa',
            'sales.history'      => 'Nalane ea Thekiso',

            'inv.title'          => 'Thepa',
            'inv.add_product'    => 'Kenya Sehlahisoa',
            'inv.sku'            => 'SKU',
            'inv.name'           => 'Lebitso la Sehlahisoa',
            'inv.stock'          => 'Thepa e Teng',
            'inv.cost'           => 'Theko ea Ntho',
            'inv.price'          => 'Theko ea Thekiso',
            'inv.reorder'        => 'Odara Hape Ha',
            'inv.supplier'       => 'Morekisi',
            'inv.category'       => 'Mokhahlelo',
            'inv.adjust'         => 'Lokisa Thepa',
            'inv.movements'      => 'Lishifo tsa Thepa',

            'fc.title'           => 'Porofeto ea Tlhoko',
            'fc.horizon'         => 'Nako ea Porofeto',
            'fc.model'           => 'Mothepa',
            'fc.sma'             => 'Pharelo e Bonolo',
            'fc.hw'              => 'Holt-Winters',
            'fc.prediction'      => 'Tlhoko e Bolelelitsoeng',
            'fc.rop'             => 'Ntlha ea Odara',
            'fc.safety'          => 'Thepa ea Ts\'ireletso',
            'fc.suggest'         => 'Theha Odara',
            'fc.days'            => 'mahlakore',

            'po.title'           => 'Liodara tsa Khoebo',
            'po.new'             => 'Odara e Ncha',
            'po.status.draft'    => 'Tefiso',
            'po.status.sent'     => 'Rometsoe',
            'po.status.confirmed'=> 'E Tiisitsoe',
            'po.status.dispatched'=>'E Romiloe',
            'po.status.delivered'=> 'E Fihlisitsoe',
            'po.status.cancelled'=> 'E Hlakolitsoe',

            'alert.type.stockout'  => 'Kotsi ea Thepa',
            'alert.type.overstock' => 'Thepa e Fetelang',
            'alert.type.bullwhip'  => 'Tsebiso ea Bullwhip',
            'alert.type.reorder'   => 'Khothaletso ea Odara',
            'alert.type.anomaly'   => 'Ho Fapana ha Tlhoko',
            'alert.type.info'      => 'Tlhaiso-leseling',
            'alert.acknowledge'    => 'Amohela',

            'btn.save'           => 'Boloka',
            'btn.cancel'         => 'Hlakola',
            'btn.delete'         => 'Tlosa',
            'btn.edit'           => 'Lokisa',
            'btn.view'           => 'Bona',
            'btn.export_csv'     => 'Ntsha CSV',
            'btn.export_pdf'     => 'Ntsha PDF',
            'lbl.date'           => 'Letsatsi',
            'lbl.actions'        => 'Liketso',
            'lbl.search'         => 'Batla…',
            'msg.no_records'     => 'Ha ho rekoto.',
        ],
    ];
}
