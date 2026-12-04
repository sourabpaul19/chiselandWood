<aside class="">
    <div class="side_header">
        <img src="{{ asset('build/assets/images/favicon.png') }}" class="thumb">
        <a href="#" class="sidebar_toggle">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M15 1.25H9C8.7 1.25 8.406 1.26 8.121 1.274C8.08134 1.26294 8.04088 1.25491 8 1.25C7.91049 1.25156 7.82203 1.26952 7.739 1.303C3.213 1.655 1.25 4.011 1.25 9V15C1.25 19.989 3.213 22.345 7.739 22.7C7.82222 22.7325 7.91068 22.7494 8 22.75C8.04088 22.7451 8.08134 22.7371 8.121 22.726C8.406 22.74 8.696 22.75 9 22.75H15C20.432 22.75 22.75 20.433 22.75 15V9C22.75 3.567 20.432 1.25 15 1.25ZM7.25 21.15C3.968 20.736 2.75 18.975 2.75 15.002V9C2.75 5.027 3.968 3.266 7.25 2.852V21.15ZM21.25 15C21.25 19.614 19.614 21.25 15 21.25H9C8.913 21.25 8.835 21.25 8.75 21.244V2.756C8.835 2.756 8.913 2.75 9 2.75H15C19.614 2.75 21.25 4.386 21.25 9V15ZM15.53 9.971L13.5 12L15.529 14.029C15.6007 14.0982 15.6578 14.1809 15.6972 14.2724C15.7365 14.3639 15.7573 14.4623 15.7582 14.5618C15.7591 14.6614 15.7402 14.7602 15.7025 14.8524C15.6648 14.9446 15.6092 15.0283 15.5388 15.0988C15.4684 15.1692 15.3847 15.225 15.2925 15.2627C15.2004 15.3005 15.1016 15.3195 15.0021 15.3187C14.9025 15.3179 14.804 15.2972 14.7125 15.258C14.621 15.2187 14.5382 15.1616 14.469 15.09L11.909 12.53C11.8393 12.4604 11.7841 12.3778 11.7464 12.2869C11.7087 12.1959 11.6892 12.0984 11.6892 12C11.6892 11.9015 11.7087 11.8041 11.7464 11.7131C11.7841 11.6222 11.8393 11.5396 11.909 11.47L14.469 8.91C14.6105 8.77345 14.8 8.69794 14.9967 8.69974C15.1933 8.70154 15.3814 8.78051 15.5204 8.91963C15.6594 9.05875 15.7381 9.2469 15.7398 9.44355C15.7414 9.6402 15.6667 9.82961 15.53 9.971Z" fill="black"/>
            </svg>                            
        </a>
    </div>

    <div class="side_content">
        {{-- Menu grouped into sections (C&W OS). A heading shows only when the person can see something under it. --}}
        @php ob_start(); @endphp
            @if(auth()->user()->hasPermission('dashboard.view'))
            <li>
                <a href="{{ route('admin.dashboard') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-gauge-high side-ico" aria-hidden="true"></i></figure>
                    <span>Dashboard</span>
                </a>
            </li>
            @endif
            @if(auth()->user()->hasPermission('control_tower.view'))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-tower-observation side-ico" aria-hidden="true"></i></figure>
                    <span>Control Tower</span>
                    <i><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right"><polyline points="9 18 15 12 9 6"></polyline></svg></i>
                </a>
                <ul class="sub_menu">
                    <li><a href="{{ route('admin.control-tower.morning') }}">Morning Screen</a></li>
                    <li><a href="{{ route('admin.control-tower.index') }}">Control Tower</a></li>
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('reports.view'))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-chart-line side-ico" aria-hidden="true"></i></figure>
                    <span>Reports</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.reports') }}"><strong>All reports</strong></a></li>
                    <li><a href="{{ route('admin.reports.monthly_profit') }}">Monthly Profit</a></li>
                    <li><a href="{{ route('admin.reports.year_comparison') }}">Year Comparison</a></li>
                    <li><a href="{{ route('admin.reports.sales_register') }}">Sales Register</a></li>
                    <li><a href="{{ route('admin.reports.purchase_register') }}">Purchase Register</a></li>
                    <li><a href="{{ route('admin.reports.gstr1') }}">GSTR-1</a></li>
                    <li><a href="{{ route('admin.reports.supplier_performance') }}">Supplier Performance</a></li>
                    <li><a href="{{ route('admin.reports.contractor_statement') }}">Contractor Statement</a></li>
                    <li><a href="{{ route('admin.reports.inventory.valuation') }}">Inventory Valuation</a></li>
                    {{-- Statements (P&L, balance sheet), collections, GST summary and TDS sit under Finance & Accounts; the full list is on All reports. --}}
                </ul>
            </li>
            @endif
        @php $__menuSection = trim(ob_get_clean()); @endphp
        @if($__menuSection !== '')
        <div class="menu_title">Overview</div>
        <ul class="side_menu">
            {!! $__menuSection !!}
        </ul>
        @endif
        @php ob_start(); @endphp
            @if(auth()->user()->hasPermission('leads.view'))
            <li>
                <a href="{{ route('admin.leads.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-bullseye side-ico" aria-hidden="true"></i></figure>
                    <span>Leads Management</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.leads.index') }}">All Leads</a></li>
                    @if(auth()->user()->hasPermission('leads.create'))<li><a href="{{ route('admin.leads.create') }}">Add New Lead</a></li>@endif
                    <li><a href="{{ route('admin.lead-sources.index') }}">Lead Source</a></li>
                    <li><a href="{{ route('admin.lead-statuses.index') }}">Lead Status</a></li>
                </ul>
            </li>
            @endif
            @if(auth()->user()->canModule('tenders', 'estimates', 'quotations', 'rates'))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-calculator side-ico" aria-hidden="true"></i></figure>
                    <span>Pre-sales</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    @if(auth()->user()->hasPermission('tenders.view'))<li><a href="{{ route('admin.tenders.index') }}">Tenders</a></li>@endif
                    @if(auth()->user()->hasPermission('estimates.view'))<li><a href="{{ route('admin.estimates.index') }}">Estimates &amp; BOQ</a></li>@endif
                    @if(auth()->user()->hasPermission('quotations.view'))<li><a href="{{ route('admin.quotations.index') }}">Quotations</a></li>@endif
                    @if(auth()->user()->hasPermission('rates.view'))<li><a href="{{ route('admin.rates.index') }}">Rate Library</a></li>@endif
                    @if(auth()->user()->hasPermission('reports.view'))<li><a href="{{ route('admin.reports.lead_sources') }}">Lead Source Analytics</a></li>@endif
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('clients.view'))
            <li>
                <a href="{{ route('admin.clients.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-handshake side-ico" aria-hidden="true"></i></figure>
                    <span>Clients Management</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.clients.index') }}">All Clients</a></li>
                    @if(auth()->user()->hasPermission('clients.create'))<li><a href="{{ route('admin.clients.create') }}">Add Client</a></li>@endif
                </ul>
            </li>
            @endif
            @if(auth()->user()->canModule('retail', 'partners'))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-store side-ico" aria-hidden="true"></i></figure>
                    <span>Retail &amp; Partners</span>
                    <i><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right"><polyline points="9 18 15 12 9 6"></polyline></svg></i>
                </a>
                <ul class="sub_menu">
                    @if(auth()->user()->hasPermission('retail.view'))
                        <li><a href="{{ route('admin.retail.index') }}">Experience Centre</a></li>
                        <li><a href="{{ route('admin.retail.walk-ins') }}">Walk-ins</a></li>
                        @if(auth()->user()->hasPermission('retail.create'))<li><a href="{{ route('admin.retail.pos') }}">POS · New Sale</a></li>@endif
                        <li><a href="{{ route('admin.retail.orders') }}">Retail Orders</a></li>
                    @endif
                    @if(auth()->user()->hasPermission('partners.view'))<li><a href="{{ route('admin.partners.index') }}">Dealers &amp; Architects</a></li>@endif
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('website.view'))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-globe side-ico" aria-hidden="true"></i></figure>
                    <span>Website</span>
                    <i><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right"><polyline points="9 18 15 12 9 6"></polyline></svg></i>
                </a>
                <ul class="sub_menu">
                    <li><a href="{{ route('webadmin.dashboard') }}" target="_blank" rel="noopener">Website Admin <i class="fa-solid fa-arrow-up-right-from-square" style="font-size:10px"></i></a></li>
                    <li><a href="{{ route('home') }}" target="_blank" rel="noopener">View Website <i class="fa-solid fa-arrow-up-right-from-square" style="font-size:10px"></i></a></li>
                </ul>
            </li>
            @endif
        @php $__menuSection = trim(ob_get_clean()); @endphp
        @if($__menuSection !== '')
        <div class="menu_title">Sales</div>
        <ul class="side_menu">
            {!! $__menuSection !!}
        </ul>
        @endif
        @php ob_start(); @endphp
            @if(auth()->user()->hasPermission('projects.view'))
            <li>
                <a href="{{ route('admin.projects.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-compass-drafting side-ico" aria-hidden="true"></i></figure>
                    <span>Project Management</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.projects.index') }}">All Projects</a></li>
                    @if(auth()->user()->hasPermission('projects.create'))<li><a href="{{ route('admin.projects.create') }}">Add New Project</a></li>@endif
                    <li><a href="{{ route('admin.project-statuses.index') }}">Project Status</a></li>
                    <li><a href="{{ route('admin.project-types.index') }}">Project Type</a></li>
                    @if(auth()->user()->hasPermission('contracts.view'))<li><a href="{{ route('admin.contracts.index') }}">Contracts</a></li>@endif
                    @if(auth()->user()->hasPermission('variations.view'))<li><a href="{{ route('admin.variations.index') }}">Variations</a></li>@endif
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('tasks.view'))
            <li>
                <a href="{{ route('admin.tasks.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-list-check side-ico" aria-hidden="true"></i></figure>
                    <span>Task Management</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.tasks.index') }}">All Tasks</a></li>
                    @if(auth()->user()->hasPermission('tasks.create'))<li><a href="{{ route('admin.tasks.create') }}">Add New Task</a></li>@endif
                    <li><a href="{{ route('admin.task-priorities.index') }}">Task Priority</a></li>
                    <li><a href="{{ route('admin.task-statuses.index') }}">Task Status</a></li>
                </ul>
            </li>
            @endif
            @if(auth()->user()->canModule('site', 'subcontract', 'quality', 'design'))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-helmet-safety side-ico" aria-hidden="true"></i></figure>
                    <span>Site Execution</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    @if(auth()->user()->canModule('site', 'quality'))<li><a href="{{ route('site.index') }}">Sites, DPR &amp; Schedule</a></li>@endif
                    @if(auth()->user()->hasPermission('subcontract.view'))<li><a href="{{ route('admin.work-orders.index') }}">Work Orders &amp; RA Bills</a></li>@endif
                    @if(auth()->user()->hasPermission('design.view'))
                        <li><a href="{{ route('admin.drawings.index') }}">Drawing Register</a></li>
                        <li><a href="{{ route('admin.rfis.index') }}">RFIs</a></li>
                        <li><a href="{{ route('admin.material-approvals.index') }}">Material Approvals</a></li>
                    @endif
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('documents.view'))
            <li>
                <a href="{{ route('admin.documents.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-file-signature side-ico" aria-hidden="true"></i></figure>
                    <span>Documents Management</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.documents.index') }}">All Documents</a></li>
                    <li><a href="{{ route('admin.documents.index', ['role' => 'client']) }}">Client Documents</a></li>
                    <li><a href="{{ route('admin.documents.index', ['role' => 'vendor']) }}">Contractor Documents</a></li>
                    @if(auth()->user()->hasPermission('documents.create'))<li><a href="{{ route('admin.documents.create') }}">Add New Documents</a></li>@endif
                    <li><a href="{{ route('admin.documents.signed') }}">Signed Documents</a></li>
                </ul>
            </li>
            @endif
        @php $__menuSection = trim(ob_get_clean()); @endphp
        @if($__menuSection !== '')
        <div class="menu_title">Projects</div>
        <ul class="side_menu">
            {!! $__menuSection !!}
        </ul>
        @endif
        @php ob_start(); @endphp
            @if(auth()->user()->canModule("indents", "purchase", "payables"))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-cart-flatbed side-ico" aria-hidden="true"></i></figure>
                    <span>Procurement</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    @if(auth()->user()->hasPermission("indents.view"))<li><a href="{{ route('admin.indents.index') }}">Material Indents</a></li>@endif
                    @if(auth()->user()->hasPermission("purchase.view"))
                        <li><a href="{{ route('admin.rfqs.index') }}">RFQs &amp; Comparison</a></li>
                        <li><a href="{{ route('admin.purchase-orders.index') }}">Purchase Orders</a></li>
                        <li><a href="{{ route('admin.purchase-receipts.index') }}">Goods Receipts (GRN)</a></li>
                    @endif
                    @if(auth()->user()->hasPermission("payables.view"))
                        <li><a href="{{ route('admin.vendor-bills.index') }}">Supplier Bills</a></li>
                        <li><a href="{{ route('admin.vendor-payments.index') }}">Supplier Payments</a></li>
                    @endif
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('inventory_vendors.view'))
            <li>
                <a href="{{ route('admin.inventory-vendors.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-truck-ramp-box side-ico" aria-hidden="true"></i></figure>
                    <span>Suppliers</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.inventory-vendors.index') }}">All Suppliers</a></li>
                    @if(auth()->user()->hasPermission('inventory_vendors.create'))<li><a href="{{ route('admin.inventory-vendors.create') }}">Add Supplier</a></li>@endif
                    <li><a href="{{ route('admin.inventory-vendor-category.index') }}">Supplier Categories</a></li>
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('vendors.view'))
            <li>
                <a href="{{ route('admin.vendors.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-truck side-ico" aria-hidden="true"></i></figure>
                    <span>Contractors</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.vendors.index') }}">All Contractors</a></li>
                    @if(auth()->user()->hasPermission('vendors.create'))<li><a href="{{ route('admin.vendors.create') }}">Add Contractor</a></li>@endif
                    <li><a href="{{ route('admin.vendor-category.index') }}">Contractor Categories</a></li>
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('inventory.view'))
            <li>
                <a href="{{ route('admin.inventory-items.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-boxes-stacked side-ico" aria-hidden="true"></i></figure>
                    <span>Inventory Management</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.inventory-items.index') }}">All Items</a></li>
                    @if(auth()->user()->hasPermission('inventory.create'))<li><a href="{{ route('admin.inventory-items.create') }}">Add New Item</a></li>@endif
                    <li><a href="{{ route('admin.inventory-categories.index') }}">Inventory Categories</a></li>
                    <li><a href="{{ route('admin.inventory-units.index') }}">Inventory Units</a></li>
                    <li><a href="{{ route('admin.inventory-brands.index') }}">Inventory Brands</a></li>
                    <li><a href="{{ route('admin.stock.index') }}">Stock by Location</a></li>
                    <li><a href="{{ route('admin.stock.movements') }}">Issue / Return / Transfer</a></li>
                </ul>
            </li>
            @endif
            @if(auth()->user()->canModule('assets', 'service', 'manufacturing'))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-gears side-ico" aria-hidden="true"></i></figure>
                    <span>Operations</span>
                    <i><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right"><polyline points="9 18 15 12 9 6"></polyline></svg></i>
                </a>
                <ul class="sub_menu">
                    @if(auth()->user()->hasPermission('service.view'))
                        <li><a href="{{ route('admin.service.index') }}">After-sales Service</a></li>
                        <li><a href="{{ route('admin.service.warranties') }}">Warranties &amp; AMC</a></li>
                    @endif
                    @if(auth()->user()->hasPermission('manufacturing.view'))
                        <li><a href="{{ route('admin.production.index') }}">Factory Production</a></li>
                        <li><a href="{{ route('admin.boms.index') }}">Bills of Materials</a></li>
                    @endif
                    @if(auth()->user()->hasPermission('assets.view'))<li><a href="{{ route('admin.assets.index') }}">Asset Register</a></li>@endif
                </ul>
            </li>
            @endif
        @php $__menuSection = trim(ob_get_clean()); @endphp
        @if($__menuSection !== '')
        <div class="menu_title">Supply chain</div>
        <ul class="side_menu">
            {!! $__menuSection !!}
        </ul>
        @endif
        @php ob_start(); @endphp
            @if(auth()->user()->hasPermission('sales_invoices.view'))
            <li>
                <a href="{{ route('admin.invoices.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-file-invoice side-ico" aria-hidden="true"></i></figure>
                    <span>Invoice Management</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.invoices.index') }}">All Invoices</a></li>
                    @if(auth()->user()->hasPermission('sales_invoices.create'))<li><a href="{{ route('admin.invoices.create') }}">Add New Invoice</a></li>@endif
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('service_invoices.view'))
            <li>
                <a href="{{ route('admin.service-invoices.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-file-invoice-dollar side-ico" aria-hidden="true"></i></figure>
                    <span>Service Invoice Management</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.service-invoices.index') }}">All Service Invoices</a></li>
                    @if(auth()->user()->hasPermission('service_invoices.create'))<li><a href="{{ route('admin.service-invoices.create') }}">Add New Service Invoice</a></li>@endif
                </ul>
            </li>
            @endif
            @if(auth()->user()->canModule('client_billing', 'ledger', 'tax', 'controls'))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-scale-balanced side-ico" aria-hidden="true"></i></figure>
                    <span>Finance &amp; Accounts</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    @if(auth()->user()->hasPermission('client_billing.view'))
                        <li><a href="{{ route('admin.collections.index') }}">Collections</a></li>
                        <li><a href="{{ route('admin.client-ra-bills.index') }}">Client RA Bills</a></li>
                    @endif
                    @if(auth()->user()->hasPermission('controls.view'))
                        <li><a href="{{ route('admin.cash-flow.index') }}">Cash-flow Forecast</a></li>
                        <li><a href="{{ route('admin.project-pl.index') }}">Project P&amp;L &amp; Cost Control</a></li>
                    @endif
                    @if(auth()->user()->hasPermission('ledger.view'))
                        <li><a href="{{ route('admin.journals.index') }}">Day Book &amp; Ledgers</a></li>
                        <li><a href="{{ route('admin.financials.profit-loss') }}">Profit &amp; Loss</a></li>
                        <li><a href="{{ route('admin.financials.balance-sheet') }}">Balance Sheet</a></li>
                        <li><a href="{{ route('admin.financials.trial-balance') }}">Trial Balance</a></li>
                        <li><a href="{{ route('admin.bank-book.index') }}">Bank &amp; Cash</a></li>
                    @endif
                    @if(auth()->user()->hasPermission('tax.view'))
                        <li><a href="{{ route('admin.tds.index') }}">TDS</a></li>
                        <li><a href="{{ route('admin.gst-summary.index') }}">GST Summary</a></li>
                        <li><a href="{{ route('admin.e-invoice.index') }}">E-invoice (IRN)</a></li>
                    @endif
                </ul>
            </li>
            @endif
            @if(auth()->user()->hasPermission('expenses.view'))
            <li>
                <a href="{{ route('admin.expenses.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-wallet side-ico" aria-hidden="true"></i></figure>
                    <span>Expenses</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.expenses.index') }}">All Expenses</a></li>
                    <li><a href="{{ route('admin.expense-categories.index') }}">Expense Categories</a></li>
                </ul>
            </li>
            @endif
        @php $__menuSection = trim(ob_get_clean()); @endphp
        @if($__menuSection !== '')
        <div class="menu_title">Finance</div>
        <ul class="side_menu">
            {!! $__menuSection !!}
        </ul>
        @endif
        @php ob_start(); @endphp
            @if(auth()->user()->hasPermission('staff.view'))
            <li>
                <a href="{{ route('admin.staff.index') }}" class="menu_toggle">
                    <figure><i class="fa-solid fa-id-badge side-ico" aria-hidden="true"></i></figure>
                    <span>Staff Management</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    <li class="parent_menu"><a href="{{ route('admin.staff.index') }}">All Staffs</a></li>
                    @if(auth()->user()->hasPermission('staff.create'))<li><a href="{{ route('admin.staff.create') }}">Add Staff</a></li>@endif
                    <li><a href="{{ route('admin.departments.index') }}">Departments</a></li>
                    <li><a href="{{ route('admin.employee-types.index') }}">Employee Type</a></li>
                </ul>
            </li>
            @endif
            @if(auth()->user()->canModule('hr', 'payroll', 'incentives') || \App\Models\Staff::forUser(auth()->user()))
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-people-group side-ico" aria-hidden="true"></i></figure>
                    <span>People &amp; Payroll</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    @if(\App\Models\Staff::forUser(auth()->user()))<li><a href="{{ route('me.index') }}">My Pay &amp; Leave</a></li>@endif
                    @if(auth()->user()->hasPermission('hr.view'))
                        <li><a href="{{ route('admin.hr.dashboard') }}">People Dashboard</a></li>
                        <li><a href="{{ route('admin.hr.employees') }}">Employees</a></li>
                        <li><a href="{{ route('admin.hr.leave') }}">Leave &amp; Holidays</a></li>
                        <li><a href="{{ route('admin.hr.attendance') }}">Attendance Register</a></li>
                        <li><a href="{{ route('admin.careers.index') }}">Careers &amp; Applications</a></li>
                    @endif
                    @if(auth()->user()->hasPermission('payroll.view'))
                        <li><a href="{{ route('admin.payroll.index') }}">Payroll</a></li>
                        <li><a href="{{ route('admin.payroll.claims') }}">Advances &amp; Claims</a></li>
                        <li><a href="{{ route('admin.payroll.statutory') }}">PF · ESI · PT</a></li>
                    @endif
                    @if(auth()->user()->hasPermission('incentives.view'))<li><a href="{{ route('admin.incentives.index') }}">Incentives</a></li>@endif
                </ul>
            </li>
            @endif
        @php $__menuSection = trim(ob_get_clean()); @endphp
        @if($__menuSection !== '')
        <div class="menu_title">People</div>
        <ul class="side_menu">
            {!! $__menuSection !!}
        </ul>
        @endif

        @php
            $u = auth()->user();
            $showSetup = $u->canModule('organisation', 'users', 'approvals', 'settings', 'integrations');
        @endphp
        <div class="menu_title">Control</div>
        <ul class="side_menu">
            <li>
                <a href="{{ route('admin.approvals.index') }}">
                    <figure><i class="fa-solid fa-stamp side-ico" aria-hidden="true"></i></figure>
                    <span>Approvals</span>
                    @if(($hdrApprovals ?? 0) > 0)<b class="ms-auto badge rounded-pill" style="background:var(--ins-warn)">{{ $hdrApprovals }}</b>@endif
                </a>
            </li>
            @if($u->hasPermission('audit.view'))
            <li>
                <a href="{{ route('admin.audit-log.index') }}">
                    <figure><i class="fa-solid fa-clock-rotate-left side-ico" aria-hidden="true"></i></figure>
                    <span>Audit Log</span>
                </a>
            </li>
            @endif
            @if($showSetup)
            <li>
                <a href="#" class="menu_toggle">
                    <figure><i class="fa-solid fa-gear side-ico" aria-hidden="true"></i></figure>
                    <span>Setup</span>
                    <i>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2a2a2a" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right">
                            <polyline points="9 18 15 12 9 6"></polyline>
                        </svg>
                    </i>
                </a>
                <ul class="sub_menu">
                    @if($u->hasPermission('organisation.view'))
                        <li><a href="{{ route('admin.companies.index') }}">Companies, Branches &amp; Sites</a></li>
                        <li><a href="{{ route('admin.cost-codes.index') }}">Cost Codes &amp; WBS</a></li>
                    @endif
                    @if($u->hasPermission('users.view'))
                        <li><a href="{{ route('admin.users.index') }}">Users</a></li>
                        <li><a href="{{ route('admin.roles.index') }}">Roles &amp; Permissions</a></li>
                    @endif
                    @if($u->hasPermission('approvals.view'))
                        <li><a href="{{ route('admin.approval-rules.index') }}">Approval Rules</a></li>
                    @endif
                    @if($u->hasPermission('settings.view'))
                        <li><a href="{{ route('admin.settings.index') }}">Company Settings</a></li>
                    @endif
                    @if($u->hasPermission('integrations.view'))
                        <li><a href="{{ route('admin.api-tokens.index') }}">API Tokens</a></li>
                    @endif
                </ul>
            </li>
            @endif
        </ul>
    </div>
    <div class="side_footer">
        <a href="{{ auth()->user()->hasPermission('settings.view') ? route('admin.settings.index') : route('account.password') }}" class="profile_btn" title="{{ auth()->user()->accessRole?->name }}">
            <figure>
                <img src="https://ui-avatars.com/api/?background=ffffff&color=000" />
            </figure>
            <figcaption>
                <h5>{{ auth()->user()->name }}</h5>
                <h6>{{ auth()->user()->email }}</h6>
            </figcaption>
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right"><polyline points="9 18 15 12 9 6"></polyline></svg>
        </a>
    </div>
</aside>