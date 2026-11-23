<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Group structure: companies (legal entities) -> branches (one GSTIN each) -> warehouses / sites.
 * One page with three tabs; add / edit happen in modals.
 */
class OrganisationController extends Controller
{
    private const GSTIN = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    /** State -> first two digits of a GSTIN registered there. */
    private const GST_STATE_CODES = ['JK' => '01', 'HP' => '02', 'PB' => '03', 'CH' => '04', 'UK' => '05', 'HR' => '06', 'DL' => '07',
        'RJ' => '08', 'UP' => '09', 'BR' => '10', 'SK' => '11', 'AR' => '12', 'NL' => '13', 'MN' => '14', 'MZ' => '15', 'TR' => '16',
        'ML' => '17', 'AS' => '18', 'WB' => '19', 'JH' => '20', 'OD' => '21', 'CG' => '22', 'MP' => '23', 'GJ' => '24', 'DN' => '26',
        'MH' => '27', 'KA' => '29', 'GA' => '30', 'LD' => '31', 'KL' => '32', 'TN' => '33', 'PY' => '34', 'AN' => '35', 'TS' => '36',
        'AP' => '37', 'LA' => '38'];

    public function index(Request $request)
    {
        $tab = in_array($request->tab, ['companies', 'branches', 'warehouses'], true) ? $request->tab : 'companies';

        $companies = Company::withCount(['branches', 'warehouses'])->orderByDesc('is_default')->orderBy('code')->get();
        $companyIds = $companies->pluck('id');
        $usage = [];
        foreach (['projects', 'invoices', 'purchase_orders', 'expenses'] as $t) {
            foreach (DB::table($t)->selectRaw('company_id, COUNT(*) n')->whereIn('company_id', $companyIds)->groupBy('company_id')->pluck('n', 'company_id') as $cid => $n) {
                $usage[$cid][$t] = $n;
            }
        }

        return view('admin.organisation.index', [
            'tab' => $tab,
            'companies' => $companies,
            'usage' => $usage,
            'branches' => Branch::with('company')->withCount('warehouses')->orderBy('company_id')->orderByDesc('is_head_office')->orderBy('name')->get(),
            'warehouses' => Warehouse::with(['company', 'branch', 'project', 'manager'])->orderBy('company_id')->orderByDesc('is_default')->orderBy('name')->get(),
            'projects' => Project::withoutGlobalScope('company')->orderBy('name')->get(['id', 'name', 'project_id']),
            'managers' => User::where('status', 'active')->whereIn('role', ['admin', 'staff'])->orderBy('name')->get(['id', 'name']),
            'states' => $this->states(),
        ]);
    }

    /* ------------------------------ Companies ------------------------------ */

    public function storeCompany(Request $request)
    {
        $data = $this->validateCompany($request);
        DB::transaction(function () use ($data) {
            if (!empty($data['is_default'])) {
                Company::query()->update(['is_default' => false]);
            }
            Company::create($data);
        });

        return back()->with('success', 'Company ' . $data['legal_name'] . ' added.');
    }

    public function updateCompany(Request $request, Company $company)
    {
        $data = $this->validateCompany($request, $company);
        DB::transaction(function () use ($data, $company) {
            if (!empty($data['is_default'])) {
                Company::where('id', '!=', $company->id)->update(['is_default' => false]);
            } elseif ($company->is_default) {
                $data['is_default'] = true; // there must always be a default company
            }
            $company->update($data);
        });

        return back()->with('success', 'Company ' . $company->legal_name . ' updated.');
    }

    public function destroyCompany(Company $company)
    {
        $used = collect(['projects', 'leads', 'invoices', 'service_invoices', 'purchase_orders', 'expenses'])
            ->sum(fn ($t) => DB::table($t)->where('company_id', $company->id)->count());
        if ($company->is_default || $used) {
            return back()->with('error', $company->is_default ? 'The default company cannot be removed.'
                : 'This company has ' . $used . ' transactions. Mark it inactive instead.');
        }
        $company->delete();

        return back()->with('success', 'Company removed.');
    }

    private function validateCompany(Request $request, ?Company $company = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->code)), 'pan' => strtoupper(trim((string) $request->pan)) ?: null]);

        $data = $request->validate([
            'code' => ['required', 'alpha_num', 'max:10', Rule::unique('companies', 'code')->ignore($company?->id)],
            'legal_name' => 'required|string|max:255',
            'trade_name' => 'nullable|string|max:255',
            'entity_type' => 'nullable|string|max:40',
            'business_line' => 'nullable|string|max:120',
            'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'cin' => 'nullable|string|max:21',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:500',
            'state' => 'nullable|string|max:50',
            'pincode' => 'nullable|digits:6',
            'invoice_prefix' => 'nullable|string|max:20',
            'status' => 'required|in:active,inactive',
        ], ['pan.regex' => 'PAN must look like AAAAA9999A.']);
        $data['is_default'] = $request->boolean('is_default');

        return $data;
    }

    /* ------------------------------ Branches ------------------------------ */

    public function storeBranch(Request $request)
    {
        $data = $this->validateBranch($request);
        $this->onlyOneHeadOffice($data);
        Branch::create($data);

        return redirect()->route('admin.companies.index', ['tab' => 'branches'])->with('success', 'Branch ' . $data['name'] . ' added.');
    }

    public function updateBranch(Request $request, Branch $branch)
    {
        $data = $this->validateBranch($request, $branch);
        $this->onlyOneHeadOffice($data, $branch);
        $branch->update($data);

        return redirect()->route('admin.companies.index', ['tab' => 'branches'])->with('success', 'Branch ' . $branch->name . ' updated.');
    }

    public function destroyBranch(Branch $branch)
    {
        if ($branch->warehouses()->exists()) {
            return redirect()->route('admin.companies.index', ['tab' => 'branches'])->with('error', 'Move or remove this branch\'s warehouses first.');
        }
        $branch->delete();

        return redirect()->route('admin.companies.index', ['tab' => 'branches'])->with('success', 'Branch removed.');
    }

    private function validateBranch(Request $request, ?Branch $branch = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->code)), 'gstin' => strtoupper(trim((string) $request->gstin)) ?: null]);
        $data = $request->validate([
            'company_id' => 'required|exists:companies,id',
            'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('branches', 'code')->where('company_id', $request->company_id)->ignore($branch?->id)],
            'name' => 'required|string|max:255',
            'gstin' => ['nullable', 'regex:' . self::GSTIN, Rule::unique('branches', 'gstin')->ignore($branch?->id)],
            'state' => 'required|string|max:50',
            'address' => 'nullable|string|max:500',
            'pincode' => 'nullable|digits:6',
            'phone' => 'nullable|string|max:20',
            'status' => 'required|in:active,inactive',
        ], ['gstin.regex' => 'That is not a valid 15-character GSTIN.', 'gstin.unique' => 'Another branch already uses this GSTIN.']);
        $data['is_head_office'] = $request->boolean('is_head_office');

        // The GSTIN's first two digits are the state code - they must match the branch state.
        $code = self::GST_STATE_CODES[state_code($data['state'])] ?? null;
        if ($data['gstin'] && $code && substr($data['gstin'], 0, 2) !== $code) {
            throw \Illuminate\Validation\ValidationException::withMessages(['gstin' => 'This GSTIN belongs to state code ' . substr($data['gstin'], 0, 2) . ', not ' . $data['state'] . '.']);
        }

        return $data;
    }

    private function onlyOneHeadOffice(array $data, ?Branch $branch = null): void
    {
        if ($data['is_head_office']) {
            Branch::where('company_id', $data['company_id'])->when($branch, fn ($q) => $q->where('id', '!=', $branch->id))->update(['is_head_office' => false]);
        }
    }

    /* ------------------------------ Warehouses ------------------------------ */

    public function storeWarehouse(Request $request)
    {
        $data = $this->validateWarehouse($request);
        $this->onlyOneDefaultWarehouse($data);
        Warehouse::create($data);

        return redirect()->route('admin.companies.index', ['tab' => 'warehouses'])->with('success', $data['name'] . ' added.');
    }

    public function updateWarehouse(Request $request, Warehouse $warehouse)
    {
        $data = $this->validateWarehouse($request, $warehouse);
        $this->onlyOneDefaultWarehouse($data, $warehouse);
        $warehouse->update($data);

        return redirect()->route('admin.companies.index', ['tab' => 'warehouses'])->with('success', $warehouse->name . ' updated.');
    }

    public function destroyWarehouse(Warehouse $warehouse)
    {
        if ($warehouse->is_default) {
            return redirect()->route('admin.companies.index', ['tab' => 'warehouses'])->with('error', 'Make another warehouse the default first.');
        }
        $warehouse->delete();

        return redirect()->route('admin.companies.index', ['tab' => 'warehouses'])->with('success', 'Warehouse removed.');
    }

    private function validateWarehouse(Request $request, ?Warehouse $warehouse = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->code))]);
        $data = $request->validate([
            'company_id' => 'required|exists:companies,id',
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('company_id', $request->company_id)],
            'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('warehouses', 'code')->ignore($warehouse?->id)],
            'name' => 'required|string|max:255',
            'type' => ['required', Rule::in(array_keys(Warehouse::TYPES))],
            'project_id' => 'nullable|required_if:type,site|exists:projects,id',
            'address' => 'nullable|string|max:500',
            'manager_user_id' => 'nullable|exists:users,id',
            'status' => 'required|in:active,inactive',
        ], ['branch_id.exists' => 'That branch belongs to a different company.', 'project_id.required_if' => 'A site store must be linked to its project.']);
        $data['is_default'] = $request->boolean('is_default');
        if ($data['type'] !== 'site') {
            $data['project_id'] = null;
        }

        return $data;
    }

    private function onlyOneDefaultWarehouse(array $data, ?Warehouse $warehouse = null): void
    {
        if ($data['is_default']) {
            Warehouse::where('company_id', $data['company_id'])->when($warehouse, fn ($q) => $q->where('id', '!=', $warehouse->id))->update(['is_default' => false]);
        }
    }

    private function states(): array
    {
        return ['AN' => 'Andaman & Nicobar', 'AP' => 'Andhra Pradesh', 'AR' => 'Arunachal Pradesh', 'AS' => 'Assam', 'BR' => 'Bihar',
            'CH' => 'Chandigarh', 'CG' => 'Chhattisgarh', 'DN' => 'Dadra & Nagar Haveli and Daman & Diu', 'DL' => 'Delhi', 'GA' => 'Goa',
            'GJ' => 'Gujarat', 'HR' => 'Haryana', 'HP' => 'Himachal Pradesh', 'JK' => 'Jammu & Kashmir', 'JH' => 'Jharkhand',
            'KA' => 'Karnataka', 'KL' => 'Kerala', 'LA' => 'Ladakh', 'LD' => 'Lakshadweep', 'MP' => 'Madhya Pradesh', 'MH' => 'Maharashtra',
            'MN' => 'Manipur', 'ML' => 'Meghalaya', 'MZ' => 'Mizoram', 'NL' => 'Nagaland', 'OD' => 'Odisha', 'PY' => 'Puducherry',
            'PB' => 'Punjab', 'RJ' => 'Rajasthan', 'SK' => 'Sikkim', 'TN' => 'Tamil Nadu', 'TS' => 'Telangana', 'TR' => 'Tripura',
            'UP' => 'Uttar Pradesh', 'UK' => 'Uttarakhand', 'WB' => 'West Bengal'];
    }
}
