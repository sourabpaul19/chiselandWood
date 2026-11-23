@extends('layouts.admin')
@section('title', 'Settings')

@section('content')
@php
    $u = auth()->user();
    $canEdit = $u->hasPermission('settings.edit');
    $v = fn ($k, $d = null) => old($k, setting($k, $d));
    $img = fn ($k) => setting($k) ? asset('storage/' . setting($k)) : null;
    $sections = [
        'company' => ['fa-building', 'Company', 'Name, address and state'],
        'tax' => ['fa-percent', 'Tax & GST', 'GSTIN and default rates'],
        'documents' => ['fa-file-invoice', 'Invoices & documents', 'Numbering and footer'],
        'branding' => ['fa-palette', 'Branding', 'Logo, icon, signature'],
        'email' => ['fa-envelope', 'Email delivery', 'Outgoing mail server'],
    ];
    $err = fn ($k) => $errors->has($k) ? ' is-invalid' : '';
@endphp
<x-ins.page title="Settings" eyebrow="Setup" :printable="false"
            subtitle="Your company's details as they appear on invoices, quotations, emails and the portals.">

    @if(session('success'))<div class="alert alert-success d-flex align-items-center gap-2"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> Please fix the {{ $errors->count() === 1 ? 'field' : $errors->count() . ' fields' }} marked below - nothing was saved.</div>@endif

    <div class="st-layout">
        {{-- Section menu --}}
        <nav class="st-nav" aria-label="Settings sections">
            <div class="st-nav-list">
                @foreach($sections as $id => [$icon, $label, $hint])
                    <a href="#{{ $id }}" class="st-nav-item" data-target="{{ $id }}">
                        <span class="st-nav-ico"><i class="fa-solid {{ $icon }}"></i></span>
                        <span><b>{{ $label }}</b><small>{{ $hint }}</small></span>
                    </a>
                @endforeach
            </div>
            <div class="st-nav-more">
                <div class="st-nav-title">More setup</div>
                @foreach([['admin.companies.index', 'fa-sitemap', 'Companies, branches & stores', 'organisation.view'], ['admin.users.index', 'fa-users-gear', 'Users & roles', 'users.view'],
                          ['admin.approval-rules.index', 'fa-stamp', 'Approval rules', 'approvals.view'],
                          ['admin.api-tokens.index', 'fa-key', 'API tokens', 'integrations.view']] as [$r, $i, $l, $p])
                    @if(\Illuminate\Support\Facades\Route::has($r) && $u->hasPermission($p))<a href="{{ route($r) }}" class="st-more-link"><i class="fa-solid {{ $i }}"></i> {{ $l }}</a>@endif
                @endforeach
            </div>
        </nav>

        <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" id="settingsForm" class="st-main" novalidate>
            @csrf
            <input type="hidden" name="section" id="stSection" value="">
            <fieldset @disabled(!$canEdit) class="m-0 p-0 border-0">

            {{-- COMPANY --}}
            <section class="st-card" id="company">
                <div class="st-card-head"><span class="st-card-ico"><i class="fa-solid fa-building"></i></span>
                    <div><h2>Company</h2><p>Printed on every invoice, quotation and receipt, and shown on the client portal.</p></div></div>
                <div class="st-grid">
                    <div class="st-field st-span-2">
                        <label for="company_name">Registered company name <span class="st-req">*</span></label>
                        <input id="company_name" name="company_name" class="form-control{{ $err('company_name') }}" value="{{ $v('company_name') }}" required maxlength="255">
                        @error('company_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="st-field">
                        <label for="site_name">Portal name</label>
                        <input id="site_name" name="site_name" class="form-control{{ $err('site_name') }}" value="{{ $v('site_name') }}" maxlength="120" placeholder="e.g. ChiselWood Office Portal">
                        <small class="st-help">Stored for reference.</small>
                    </div>
                    <div class="st-field">
                        <label for="admin_email">Contact email <span class="st-req">*</span></label>
                        <input id="admin_email" type="email" name="admin_email" class="form-control{{ $err('admin_email') }}" value="{{ $v('admin_email') }}" required>
                        @error('admin_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <small class="st-help">Shown to clients and partners as "Need help?".</small>
                    </div>
                    <div class="st-field st-span-2">
                        <label for="company_address">Registered address</label>
                        <textarea id="company_address" name="company_address" rows="2" class="form-control{{ $err('company_address') }}" maxlength="500">{{ $v('company_address') }}</textarea>
                    </div>
                    <div class="st-field">
                        <label for="company_state">State <span class="st-req">*</span></label>
                        <select id="company_state" name="company_state" class="form-select{{ $err('company_state') }}" required>
                            <option value="">Select state</option>
                            @foreach($states as $code => $name)<option value="{{ $code }}" @selected($v('company_state') === $code)>{{ $name }}</option>@endforeach
                        </select>
                        @error('company_state')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <small class="st-help">Decides CGST + SGST (same state) or IGST (other states) on every bill.</small>
                    </div>
                    <div class="st-field">
                        <label for="pincode">Pincode</label>
                        <input id="pincode" name="pincode" class="form-control{{ $err('pincode') }}" value="{{ $v('pincode') }}" inputmode="numeric" maxlength="6" pattern="\d{6}">
                        @error('pincode')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </section>

            {{-- TAX --}}
            <section class="st-card" id="tax">
                <div class="st-card-head"><span class="st-card-ico"><i class="fa-solid fa-percent"></i></span>
                    <div><h2>Tax & GST</h2><p>Your GST registration. Item-level GST rates are set on each product and estimate line.</p></div></div>
                <div class="st-grid">
                    <div class="st-field st-span-2">
                        <label for="gstin">GSTIN</label>
                        <div class="input-group">
                            <input id="gstin" name="gstin" class="form-control text-uppercase font-monospace{{ $err('gstin') }}" value="{{ $v('gstin') }}" maxlength="15" placeholder="19AAHCC4821K1Z3" autocomplete="off">
                            <span class="input-group-text st-gstin-state" id="gstinState" aria-live="polite"></span>
                            @error('gstin')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <small class="st-help">Printed on tax invoices and used for e-invoicing. Its first two digits must match your state.</small>
                    </div>
                    <div class="st-field">
                        <label for="gst_rate">Default GST rate</label>
                        <div class="input-group"><input id="gst_rate" type="number" step="0.01" min="0" max="28" name="gst_rate" class="form-control{{ $err('gst_rate') }}" value="{{ $v('gst_rate', 18) }}"><span class="input-group-text">%</span>
                            @error('gst_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <small class="st-help">Stored for reference.</small>
                    </div>
                    <div class="st-field">
                        <label for="cess">Additional cess</label>
                        <div class="input-group"><input id="cess" type="number" step="0.01" min="0" max="100" name="cess" class="form-control{{ $err('cess') }}" value="{{ $v('cess', 0) }}"><span class="input-group-text">%</span>
                            @error('cess')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <small class="st-help">Stored for reference.</small>
                    </div>
                </div>
            </section>

            {{-- DOCUMENTS --}}
            <section class="st-card" id="documents">
                <div class="st-card-head"><span class="st-card-ico"><i class="fa-solid fa-file-invoice"></i></span>
                    <div><h2>Invoices & documents</h2><p>How invoices are numbered and what they say at the bottom.</p></div></div>
                <div class="st-grid">
                    <div class="st-field">
                        <label for="invoice_prefix">Invoice prefix</label>
                        <input id="invoice_prefix" name="invoice_prefix" class="form-control font-monospace{{ $err('invoice_prefix') }}" value="{{ $v('invoice_prefix', 'INV') }}" maxlength="10">
                        @error('invoice_prefix')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <small class="st-help">Stored for reference. Tax invoices follow a GST series per financial year (e.g. SRV/26-27/0001).</small>
                    </div>
                    <div class="st-field">
                        <label>Next numbers</label>
                        <div class="st-chips">
                            @foreach(['SRV' => 'Project / service bill', 'INV' => 'Product invoice', 'RTL' => 'Retail'] as $p => $l)
                                <span class="st-chip" title="{{ $l }}"><b>{{ next_invoice_no($p) }}</b> {{ $l }}</span>
                            @endforeach
                        </div>
                    </div>
                    <div class="st-field st-span-2">
                        <label for="invoice_footer">Invoice footer</label>
                        <textarea id="invoice_footer" name="invoice_footer" rows="3" maxlength="1000" class="form-control{{ $err('invoice_footer') }}" placeholder="e.g. Thank you for your business. Payment within 15 days to HDFC A/c ...">{{ $v('invoice_footer') }}</textarea>
                        <small class="st-help">Printed at the bottom of product and service invoice PDFs - bank details and terms go well here.</small>
                    </div>
                </div>
            </section>

            {{-- BRANDING --}}
            <section class="st-card" id="branding">
                <div class="st-card-head"><span class="st-card-ico"><i class="fa-solid fa-palette"></i></span>
                    <div><h2>Branding</h2><p>PNG, JPG or WebP. Transparent PNGs look best on documents.</p></div></div>
                <div class="st-brand-grid">
                    @foreach([['logo', 'Logo', 'On invoices, quotations and receipts', '2 MB, ideally 600 × 200 px', '.png,.jpg,.jpeg,.webp'],
                              ['favicon', 'Browser icon', 'The small icon in browser tabs', '512 KB, square, 64 × 64 px or more', '.png,.ico,.jpg,.jpeg'],
                              ['signatory', 'Authorised signature', 'Signature of the authorised signatory', '1 MB, on a white or clear background', '.png,.jpg,.jpeg,.webp']] as [$key, $label, $where, $spec, $accept])
                        <div class="st-brand{{ $errors->has($key) ? ' has-error' : '' }}">
                            <div class="st-brand-preview" id="pv-{{ $key }}">
                                @if($img($key))<img src="{{ $img($key) }}" alt="{{ $label }}">@else<span class="st-brand-empty"><i class="fa-regular fa-image"></i>No {{ strtolower($label) }}</span>@endif
                            </div>
                            <div class="st-brand-body">
                                <b>{{ $label }}</b>
                                <small>{{ $where }}</small>
                                <small class="st-help mt-1">{{ $spec }}</small>
                                @error($key)<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                <div class="st-brand-actions">
                                    <label class="ins-btn ins-btn-sm mb-0"><i class="fa-solid fa-upload"></i> {{ $img($key) ? 'Replace' : 'Upload' }}
                                        <input type="file" name="{{ $key }}" accept="{{ $accept }}" class="visually-hidden" data-preview="pv-{{ $key }}"></label>
                                    @if($img($key))<label class="st-remove"><input type="checkbox" name="remove_{{ $key }}" value="1" class="form-check-input"> Remove</label>@endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- EMAIL --}}
            <section class="st-card" id="email">
                <div class="st-card-head"><span class="st-card-ico"><i class="fa-solid fa-envelope"></i></span>
                    <div><h2>Email delivery</h2><p>The mail server used for notifications and documents sent by email.</p></div>
                    <span class="os-pill {{ config('mail.default') === 'smtp' && setting('smtp_host') ? 'is-pos' : 'is-warn' }} ms-auto align-self-start">
                        {{ config('mail.default') === 'smtp' ? (setting('smtp_host') ? 'Sending via SMTP' : 'SMTP from .env') : 'Not sending - mail is set to "' . config('mail.default') . '"' }}</span>
                </div>
                @if(config('mail.default') !== 'smtp')
                    <div class="st-callout"><i class="fa-solid fa-circle-info mt-1"></i><div>Emails are currently written to the log, not sent. After filling these in, set <code>MAIL_MAILER=smtp</code> in the server's <code>.env</code> to start sending.</div></div>
                @endif
                <div class="st-grid">
                    <div class="st-field st-span-2">
                        <label for="smtp_host">SMTP server</label>
                        <input id="smtp_host" name="smtp_host" class="form-control{{ $err('smtp_host') }}" value="{{ $v('smtp_host') }}" placeholder="e.g. smtp.gmail.com" autocomplete="off">
                    </div>
                    <div class="st-field">
                        <label for="smtp_port">Port</label>
                        <input id="smtp_port" type="number" name="smtp_port" class="form-control{{ $err('smtp_port') }}" value="{{ $v('smtp_port') }}" placeholder="587">
                        @error('smtp_port')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="st-field">
                        <label for="smtp_encryption">Security</label>
                        <select id="smtp_encryption" name="smtp_encryption" class="form-select">
                            @foreach(['tls' => 'STARTTLS (port 587)', 'ssl' => 'SSL / TLS (port 465)', 'none' => 'None'] as $k => $l)<option value="{{ $k }}" @selected($v('smtp_encryption', 'tls') === $k)>{{ $l }}</option>@endforeach
                        </select>
                    </div>
                    <div class="st-field">
                        <label for="smtp_username">Username</label>
                        <input id="smtp_username" name="smtp_username" class="form-control" value="{{ $v('smtp_username') }}" autocomplete="off">
                    </div>
                    <div class="st-field">
                        <label for="smtp_password">Password</label>
                        <input id="smtp_password" type="password" name="smtp_password" class="form-control" value="" autocomplete="new-password"
                               placeholder="{{ $smtpPasswordSet ? '•••••••• saved - leave blank to keep' : 'Not set' }}">
                        <small class="st-help">Stored encrypted and never shown again.@if($smtpPasswordSet) <label class="st-remove d-inline-flex ms-1"><input type="checkbox" name="smtp_password_clear" value="1" class="form-check-input"> Clear it</label>@endif</small>
                    </div>
                    <div class="st-field">
                        <label for="mail_from_address">Send from (email)</label>
                        <input id="mail_from_address" type="email" name="mail_from_address" class="form-control{{ $err('mail_from_address') }}" value="{{ $v('mail_from_address') }}" placeholder="accounts@yourcompany.in">
                        @error('mail_from_address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="st-field">
                        <label for="mail_from_name">Send from (name)</label>
                        <input id="mail_from_name" name="mail_from_name" class="form-control" value="{{ $v('mail_from_name') }}" placeholder="{{ setting('company_name') }}">
                    </div>
                </div>
            </section>
            </fieldset>

            @if($canEdit)
                <div class="st-savebar" id="stSavebar">
                    <span class="st-savebar-msg" id="stDirty"><i class="fa-regular fa-circle-check"></i> All changes saved</span>
                    <div class="d-flex gap-2">
                        <button type="button" class="ins-btn" id="stReset" disabled>Discard</button>
                        <button type="submit" class="ins-btn ins-btn-primary" id="stSave"><i class="fa-solid fa-floppy-disk"></i> Save settings</button>
                    </div>
                </div>
            @else
                <div class="st-callout mt-3"><i class="fa-solid fa-lock mt-1"></i><div>You can view these settings; changing them needs the Settings edit permission.</div></div>
            @endif
        </form>
    </div>
</x-ins.page>
@endsection

@push('styles')
<style>
    .st-layout { display: grid; grid-template-columns: 250px minmax(0, 1fr); gap: 24px; align-items: start; }
    .st-nav { position: sticky; top: 84px; display: grid; gap: 18px; }
    .st-nav-list { background: #fff; border: 1px solid var(--cw-line); border-radius: var(--cw-radius); padding: 6px; box-shadow: var(--cw-shadow); }
    .st-nav-item { display: flex; gap: 10px; align-items: center; padding: 9px 10px; border-radius: 10px; color: var(--cw-ink-2); text-decoration: none; }
    .st-nav-item b { display: block; font-size: 13.5px; font-weight: 650; color: var(--cw-ink); }
    .st-nav-item small { display: block; font-size: 11.5px; color: var(--cw-muted); }
    .st-nav-item:hover { background: var(--cw-brand-50); }
    .st-nav-item.is-active { background: var(--cw-brand-50); box-shadow: inset 3px 0 0 var(--cw-brand); }
    .st-nav-item.is-active b { color: var(--cw-brand-700); }
    .st-nav-ico, .st-card-ico { width: 32px; height: 32px; flex: none; display: grid; place-items: center; border-radius: 9px; background: var(--cw-brand-50); color: var(--cw-brand); font-size: 14px; }
    .st-nav-title { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--cw-muted); padding: 0 10px 6px; }
    .st-more-link { display: flex; gap: 10px; align-items: center; padding: 7px 10px; font-size: 13px; color: var(--cw-ink-2); border-radius: 8px; text-decoration: none; }
    .st-more-link i { width: 16px; text-align: center; color: var(--cw-muted); }
    .st-more-link:hover { background: #fff; color: var(--cw-brand); }

    .st-main { display: grid; gap: 18px; min-width: 0; padding-bottom: 84px; }
    .st-main > fieldset { display: grid; gap: 18px; min-width: 0; }
    .st-card { background: #fff; border: 1px solid var(--cw-line); border-radius: var(--cw-radius); box-shadow: var(--cw-shadow); padding: 20px 22px 22px; scroll-margin-top: 90px; min-width: 0; }
    .st-card-head { display: flex; gap: 14px; align-items: flex-start; padding-bottom: 16px; margin-bottom: 18px; border-bottom: 1px solid var(--cw-line-2); flex-wrap: wrap; }
    .st-card-head > div { flex: 1 1 180px; min-width: 0; }
    .st-card-head h2 { font-size: 16px; font-weight: 700; margin: 2px 0 2px; color: var(--cw-ink); }
    .st-card-head p { font-size: 13px; color: var(--cw-muted); margin: 0; }
    .st-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 20px; }
    .st-span-2 { grid-column: 1 / -1; }
    .st-field label:not(.st-remove):not(.ins-btn) { display: block; font-size: 13px; font-weight: 650; color: var(--cw-ink); margin-bottom: 6px; }
    .st-field .form-control, .st-field .form-select { font-size: 14px; }
    .st-req { color: var(--cw-neg); }
    .st-help { display: block; font-size: 12px; color: var(--cw-muted); margin-top: 6px; line-height: 1.45; }
    .st-gstin-state { font-size: 12px; min-width: 120px; justify-content: center; }
    .st-gstin-state.is-ok { color: var(--cw-pos); }
    .st-gstin-state.is-bad { color: var(--cw-neg); }
    .st-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .st-chip { font-size: 12px; padding: 6px 10px; border-radius: 8px; background: #fcfaf8; border: 1px solid var(--cw-line-2); color: var(--cw-muted); }
    .st-chip b { color: var(--cw-ink); font-family: var(--bs-font-monospace); margin-right: 4px; }
    .st-callout { display: flex; gap: 10px; align-items: flex-start; font-size: 13px; background: #fff8ec; border: 1px solid #f3dfb8; color: #7a5410; border-radius: 10px; padding: 10px 12px; margin-bottom: 16px; }
    .st-callout code { background: rgba(0,0,0,.05); padding: 1px 5px; border-radius: 4px; color: inherit; }

    .st-brand-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
    .st-brand { border: 1px solid var(--cw-line); border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; min-width: 0; }
    .st-brand.has-error { border-color: var(--cw-neg); }
    .st-brand-preview { height: 120px; display: grid; place-items: center; padding: 12px;
        background-color: #faf8f6; background-image: linear-gradient(45deg, #f1ece7 25%, transparent 25%), linear-gradient(-45deg, #f1ece7 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #f1ece7 75%), linear-gradient(-45deg, transparent 75%, #f1ece7 75%);
        background-size: 16px 16px; background-position: 0 0, 0 8px, 8px -8px, -8px 0; border-bottom: 1px solid var(--cw-line-2); }
    .st-brand-preview img { max-width: 100%; max-height: 96px; object-fit: contain; }
    .st-brand-empty { display: grid; gap: 4px; justify-items: center; font-size: 12px; color: var(--cw-muted); background: rgba(255,255,255,.85); padding: 8px 12px; border-radius: 8px; }
    .st-brand-empty i { font-size: 22px; }
    .st-brand-body { padding: 12px 14px 14px; display: flex; flex-direction: column; gap: 2px; flex: 1; }
    .st-brand-body b { font-size: 13.5px; color: var(--cw-ink); }
    .st-brand-body > small:not(.st-help) { font-size: 12px; color: var(--cw-ink-2); }
    .st-brand-actions { display: flex; align-items: center; gap: 12px; margin-top: auto; padding-top: 10px; flex-wrap: wrap; }
    .st-remove { display: inline-flex; gap: 6px; align-items: center; font-size: 12.5px; color: var(--cw-neg); cursor: pointer; margin: 0; }
    .st-remove .form-check-input { margin: 0; }

    .st-savebar { position: sticky; bottom: 12px; z-index: 5; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;
        background: rgba(255,255,255,.96); backdrop-filter: blur(6px); border: 1px solid var(--cw-line); border-radius: 14px; padding: 10px 12px 10px 16px; box-shadow: 0 8px 24px rgba(43,38,34,.10); }
    .st-savebar-msg { font-size: 13px; color: var(--cw-muted); display: inline-flex; gap: 8px; align-items: center; }
    .st-savebar.is-dirty { border-color: var(--cw-brand-100, #e9cdb8); }
    .st-savebar.is-dirty .st-savebar-msg { color: var(--cw-brand-700); font-weight: 650; }

    @media (max-width: 1199px) { .st-brand-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 991px) {
        .st-layout { grid-template-columns: minmax(0, 1fr); gap: 14px; }
        .st-nav { position: static; }   /* the app header is not fixed on small screens - a sticky bar here would overlap content */
        .st-nav-list { display: flex; gap: 4px; overflow-x: auto; padding: 4px; }
        .st-nav-item { flex: none; padding: 7px 10px; }
        .st-nav-item small, .st-nav-more { display: none; }
        .st-nav-ico { width: 26px; height: 26px; font-size: 12px; }
        .st-nav-item.is-active { box-shadow: inset 0 -2px 0 var(--cw-brand); }
    }
    @media (max-width: 640px) {
        .st-grid, .st-brand-grid { grid-template-columns: minmax(0, 1fr); }
        .st-card { padding: 16px; }
    }
</style>
@endpush

@push('scripts')
<script>
(function () {
    const form = document.getElementById('settingsForm');
    if (!form) return;

    // Section menu: highlight the section in view; remember which one was saved
    const items = [...document.querySelectorAll('.st-nav-item')];
    const mark = id => items.forEach(a => a.classList.toggle('is-active', a.dataset.target === id));
    const io = new IntersectionObserver(es => { es.filter(e => e.isIntersecting).forEach(e => mark(e.target.id)); }, {rootMargin: '-30% 0px -60% 0px'});
    document.querySelectorAll('.st-card').forEach(s => io.observe(s));
    mark(location.hash.slice(1) || 'company');

    // GSTIN: live check of format and state code
    const codes = {JK:'01',HP:'02',PB:'03',CH:'04',UK:'05',HR:'06',DL:'07',RJ:'08',UP:'09',BR:'10',SK:'11',AR:'12',NL:'13',MN:'14',MZ:'15',TR:'16',ML:'17',AS:'18',WB:'19',JH:'20',OR:'21',CG:'22',MP:'23',GJ:'24',DN:'26',MH:'27',KA:'29',GA:'30',LD:'31',KL:'32',TN:'33',PY:'34',AN:'35',TS:'36',AP:'37',LA:'38'};
    const gstin = document.getElementById('gstin'), state = document.getElementById('company_state'), badge = document.getElementById('gstinState');
    const checkGstin = () => {
        const g = gstin.value.trim().toUpperCase();
        badge.className = 'input-group-text st-gstin-state';
        if (!g) { badge.textContent = 'Optional'; return; }
        if (!/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/.test(g)) { badge.textContent = g.length + ' / 15'; badge.classList.add('is-bad'); return; }
        const ok = codes[state.value] === g.slice(0, 2);
        badge.innerHTML = ok ? '<i class="fa-solid fa-check me-1"></i>Valid' : 'State code ' + g.slice(0, 2) + '?';
        badge.classList.add(ok ? 'is-ok' : 'is-bad');
    };
    gstin.addEventListener('input', checkGstin); state.addEventListener('change', checkGstin); checkGstin();

    // Image previews before saving
    document.querySelectorAll('input[type=file][data-preview]').forEach(inp => inp.addEventListener('change', () => {
        const f = inp.files[0], box = document.getElementById(inp.dataset.preview);
        if (!f || !f.type.startsWith('image/')) return;
        const url = URL.createObjectURL(f);
        box.innerHTML = '<img src="' + url + '" alt="">';
    }));

    // Unsaved-changes bar
    const bar = document.getElementById('stSavebar'), msg = document.getElementById('stDirty'), reset = document.getElementById('stReset');
    if (!bar) return;
    const snapshot = () => JSON.stringify([...new FormData(form)].filter(([k, v]) => !(v instanceof File) && k !== 'section' && k !== '_token'));
    const initial = snapshot();
    const refresh = () => {
        const files = [...form.querySelectorAll('input[type=file]')].some(i => i.files.length);
        const dirty = files || snapshot() !== initial;
        bar.classList.toggle('is-dirty', dirty); reset.disabled = !dirty;
        msg.innerHTML = dirty ? '<i class="fa-solid fa-pen"></i> You have unsaved changes' : '<i class="fa-regular fa-circle-check"></i> All changes saved';
    };
    form.addEventListener('input', refresh); form.addEventListener('change', refresh);
    reset.addEventListener('click', () => location.reload());
    form.addEventListener('submit', () => {
        const cur = items.find(a => a.classList.contains('is-active'));
        document.getElementById('stSection').value = cur ? cur.dataset.target : '';
        window.onbeforeunload = null;
        document.getElementById('stSave').disabled = true;
    });
    window.onbeforeunload = () => bar.classList.contains('is-dirty') ? true : undefined;
})();
</script>
@endpush
