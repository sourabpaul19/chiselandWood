<?php

/*
 * C&W OS - access control map.
 *
 *  modules : permission module => [label, actions, admin route-name segments that belong to it]
 *  actions : last route-name segment => permission action
 *  roles   : seeded access roles and their grants ("module.action", "*" wildcards allowed)
 *
 * Back-office users keep users.role = 'admin'; their access role decides what they can do.
 * Portal users (client / vendor / staff / inventory_vendor) are unaffected.
 */

$crud = ['view', 'create', 'edit', 'delete'];
$all = ['view', 'create', 'edit', 'delete', 'approve'];

return [
    'modules' => [
        'dashboard'         => ['label' => 'Dashboard',             'actions' => ['view'], 'routes' => ['dashboard']],
        'leads'             => ['label' => 'Leads',                 'actions' => $crud, 'routes' => ['leads', 'lead-sources', 'lead-statuses', 'lead-contacts']],
        'clients'           => ['label' => 'Clients',               'actions' => $crud, 'routes' => ['clients', 'client-contacts', 'client-sites']],
        'tenders'           => ['label' => 'Tenders',               'actions' => $all,  'routes' => ['tenders']],
        'rates'             => ['label' => 'Rate library',          'actions' => $crud, 'routes' => ['rates']],
        'estimates'         => ['label' => 'Estimates & BOQ',       'actions' => $all,  'routes' => ['estimates']],
        'quotations'        => ['label' => 'Quotations',            'actions' => $crud, 'routes' => ['quotations']],
        'contracts'         => ['label' => 'Contracts',             'actions' => $all,  'routes' => ['contracts', 'billing-milestones']],
        'variations'        => ['label' => 'Variations',            'actions' => $all,  'routes' => ['variations']],
        'indents'           => ['label' => 'Material indents',      'actions' => $all,  'routes' => ['indents']],
        'site'              => ['label' => 'Site: DPR, schedule, attendance', 'actions' => $all, 'routes' => ['dpr', 'schedule', 'attendance']],
        'subcontract'       => ['label' => 'Subcontract WOs & RA bills', 'actions' => $all, 'routes' => ['work-orders', 'ra-bills']],
        'quality'           => ['label' => 'QA/QC, snags & safety',  'actions' => $all, 'routes' => ['qa', 'snags', 'safety']],
        'design'            => ['label' => 'Drawings, RFIs & materials', 'actions' => $all, 'routes' => ['drawings', 'rfis', 'material-approvals']],
        'client_billing'    => ['label' => 'Client RA bills & collections', 'actions' => $all, 'routes' => ['client-ra-bills', 'collections']],
        'ledger'            => ['label' => 'Accounting: ledger, journals & bank', 'actions' => $all, 'routes' => ['chart-of-accounts', 'ledger', 'journals', 'financials', 'bank-book', 'books-lock']],
        'tax'               => ['label' => 'TDS, GST & e-invoice', 'actions' => $all, 'routes' => ['tds', 'gst-summary', 'e-invoice']],
        'controls'          => ['label' => 'Budget control, project P&L & cash flow', 'actions' => ['view'], 'routes' => ['project-pl', 'cash-flow']],
        'payables'          => ['label' => 'Supplier bills & payments', 'actions' => $all, 'routes' => ['vendor-bills', 'vendor-payments', 'payables']],
        'control_tower'     => ['label' => 'CEO morning screen & control tower', 'actions' => ['view'], 'routes' => ['control-tower']],
        'assets'            => ['label' => 'Asset register & depreciation', 'actions' => $all, 'routes' => ['assets']],
        'service'           => ['label' => 'After-sales: service, warranty & AMC', 'actions' => $all, 'routes' => ['service']],
        'manufacturing'     => ['label' => 'Manufacturing: BOM & production', 'actions' => $all, 'routes' => ['boms', 'production']],
        'hr'                => ['label' => 'HR: employees, leave, attendance & careers', 'actions' => $all, 'routes' => ['hr', 'careers']],
        'payroll'           => ['label' => 'Payroll, advances & claims', 'actions' => $all, 'routes' => ['payroll']],
        'incentives'        => ['label' => 'Incentive engine', 'actions' => ['view', 'create', 'edit', 'approve'], 'routes' => ['incentives']],
        'staff'             => ['label' => 'Staff',                 'actions' => $crud, 'routes' => ['staff', 'departments', 'employee-types']],
        'vendors'           => ['label' => 'Contractors', 'actions' => $crud, 'routes' => ['vendors', 'vendor-category']],
        'inventory_vendors' => ['label' => 'Suppliers',   'actions' => $crud, 'routes' => ['inventory-vendors']],
        'documents'         => ['label' => 'Documents',             'actions' => $crud, 'routes' => ['documents', 'client-documents', 'vendor-documents']],
        'projects'          => ['label' => 'Projects',              'actions' => $crud, 'routes' => ['projects', 'project-statuses', 'project-types', 'project-wbs']],
        'tasks'             => ['label' => 'Tasks',                 'actions' => $crud, 'routes' => ['tasks']],
        'inventory'         => ['label' => 'Inventory',             'actions' => $crud, 'routes' => ['inventory-items', 'inventory-categories', 'inventory-units', 'inventory-brands', 'inventory', 'get', 'stock', 'movements']],
        'sales_invoices'    => ['label' => 'Sales invoices',        'actions' => $all,  'routes' => ['invoices', 'credit-notes', 'payments']],
        'service_invoices'  => ['label' => 'Service invoices',      'actions' => $all,  'routes' => ['service-invoices', 'service-payments']],
        'purchase'          => ['label' => 'Purchase',              'actions' => $all,  'routes' => ['purchase-orders', 'purchase-receipts', 'rfqs']],
        'expenses'          => ['label' => 'Expenses',              'actions' => $all,  'routes' => ['expenses', 'expense-categories']],
        'reports'           => ['label' => 'Reports',               'actions' => ['view'], 'routes' => ['reports', 'analytics', 'financial-reports', 'gstr1']],
        'settings'          => ['label' => 'Settings',              'actions' => ['view', 'edit'], 'routes' => ['settings']],
        'organisation'      => ['label' => 'Organisation & costing', 'actions' => $crud, 'routes' => ['companies', 'branches', 'warehouses', 'cost-codes', 'wbs-templates']],
        'users'             => ['label' => 'Users & roles',         'actions' => $crud, 'routes' => ['users', 'roles']],
        'approvals'         => ['label' => 'Approval rules',        'actions' => ['view', 'edit'], 'routes' => ['approval-rules']],
        'audit'             => ['label' => 'Audit log',             'actions' => ['view'], 'routes' => ['audit-log']],
        'retail'            => ['label' => 'Experience centre: walk-ins, POS & retail orders', 'actions' => $all, 'routes' => ['retail']],
        'partners'          => ['label' => 'Dealers, architects, schemes & commission', 'actions' => $all, 'routes' => ['partners']],
        'website'           => ['label' => 'Website content', 'actions' => $crud, 'routes' => ['website']],
        'integrations'      => ['label' => 'API tokens & integrations', 'actions' => ['view', 'create', 'delete'], 'routes' => ['api-tokens']],
    ],

    // exact route => permission, for routes whose controller checks the real permission per stage
    // (an RA bill moves through engineer, PM and accounts; payment needs payables.create)
    'route_overrides' => [
        'ra-bills.advance' => 'subcontract.view',
        'ra-bills.reject' => 'subcontract.view',
        'ra-bills.pay' => 'subcontract.view',
        'work-orders.pay-advance' => 'subcontract.view',   // controller needs payables.create
        'client-ra-bills.certify' => 'client_billing.approve',
        'client-ra-bills.invoice' => 'client_billing.approve',
        'client-ra-bills.release-retention' => 'client_billing.approve',
        'collections.receive' => 'client_billing.create',
        'books-lock.update' => 'ledger.approve',
        'tds.challan' => 'tax.create',
        'payroll.pay' => 'payroll.approve',
        'payroll.advances.pay' => 'payroll.approve',
        'payroll.advances.decide' => 'payroll.approve',
        'payroll.claims.decide' => 'payroll.approve',
        'payroll.claims.receipt' => null,   // controller: own claim or payroll.view
        'incentives.calculate' => 'incentives.create',
        'assets.depreciation' => 'assets.approve',
        'assets.dispose' => 'assets.approve',
        'service.charge' => 'service.approve',
        'production.qc' => 'manufacturing.approve',
        'production.indent' => 'manufacturing.create',
        'production.job' => 'manufacturing.edit',
        'retail.orders.return' => 'retail.approve',     // refunds / credit notes
        'partners.payout' => 'partners.approve',
        'api-tokens.revoke' => 'integrations.delete',
    ],

    // last segment of the route name => action (anything not listed counts as "view")
    'actions' => [
        'index' => 'view', 'show' => 'view', 'report' => 'view', 'export' => 'view', 'pdf' => 'view', 'download' => 'view', 'print' => 'view',
        'create' => 'create', 'store' => 'create',
        'edit' => 'edit', 'update' => 'edit', 'toggle' => 'edit', 'restore' => 'edit', 'updateStatus' => 'edit', 'status' => 'edit',
        'destroy' => 'delete', 'force' => 'delete', 'forceDelete' => 'delete', 'trash' => 'view',
        'approve' => 'approve', 'decide' => 'approve', 'activate' => 'approve', 'finalize' => 'approve', 'cancel' => 'approve', 'reversal' => 'approve', 'reject' => 'approve',
    ],

    'roles' => [
        'super_admin' => ['name' => 'Super Admin', 'super' => true, 'description' => 'Full control of every company, module and setting.'],
        'director' => ['name' => 'Director', 'description' => 'Sees everything, approves high-value documents. Cannot change system setup.',
            'grants' => ['*.view', '*.approve', 'projects.*', 'tasks.*', 'leads.*', 'clients.*']],
        'project_manager' => ['name' => 'Project Manager', 'description' => 'Runs projects, WBS, tasks and site expenses.',
            'grants' => ['dashboard.view', 'projects.*', 'tasks.*', 'clients.view', 'vendors.view', 'documents.*', 'inventory.view',
                'purchase.view', 'purchase.create', 'purchase.edit', 'expenses.view', 'expenses.create', 'expenses.edit', 'reports.view']],
        'accounts' => ['name' => 'Accounts', 'description' => 'Invoices, payments, expenses and financial reports.',
            'grants' => ['dashboard.view', 'sales_invoices.*', 'service_invoices.*', 'expenses.*', 'purchase.view', 'clients.view',
                'vendors.view', 'inventory_vendors.view', 'projects.view', 'reports.view', 'tasks.view']],
        'purchase_manager' => ['name' => 'Purchase', 'description' => 'Purchase orders, receipts and suppliers.',
            'grants' => ['dashboard.view', 'purchase.*', 'inventory_vendors.*', 'inventory.*', 'vendors.view', 'projects.view', 'reports.view', 'tasks.view']],
        'sales' => ['name' => 'Sales / BD', 'description' => 'Leads, clients and quotations.',
            'grants' => ['dashboard.view', 'leads.*', 'clients.view', 'clients.create', 'clients.edit', 'projects.view', 'tasks.view', 'tasks.create', 'tasks.edit', 'reports.view']],
        'designer' => ['name' => 'Designer', 'description' => 'Project drawings, documents and design tasks.',
            'grants' => ['dashboard.view', 'projects.view', 'tasks.*', 'documents.*', 'clients.view', 'leads.view']],
        'store_keeper' => ['name' => 'Store Keeper', 'description' => 'Stock, goods receipts and issues.',
            'grants' => ['dashboard.view', 'inventory.*', 'purchase.view', 'inventory_vendors.view', 'projects.view', 'tasks.view']],
        'hr' => ['name' => 'HR', 'description' => 'Staff records, departments and documents.',
            'grants' => ['dashboard.view', 'staff.*', 'documents.view', 'tasks.view', 'hr.*', 'payroll.view', 'payroll.create', 'payroll.edit', 'incentives.view', 'incentives.create', 'incentives.edit']],
    ],
];
