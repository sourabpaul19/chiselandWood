<?php

namespace Database\Seeders;

use App\Http\Controllers\Admin\SubcontractController;
use App\Models\DailyReport;
use App\Models\Drawing;
use App\Models\MaterialApproval;
use App\Models\Project;
use App\Models\QaChecklist;
use App\Models\QaInspection;
use App\Models\RaBill;
use App\Models\Rfi;
use App\Models\SafetyRecord;
use App\Models\ScheduleActivity;
use App\Models\SiteAttendance;
use App\Models\Snag;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Services\ApprovalService;
use App\Services\ScheduleService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Demo site execution (Phase 4), coherent with the existing projects:
 *  - Mukherjee 3BHK (in progress): CPM schedule with a late furniture activity, 10 days of DPRs, GPS attendance,
 *    carpentry WO (RA-01 paid, RA-02 ready to pay) and electrical WO (RA-02 waiting PM approval), QC inspections,
 *    snags at every stage, safety log, drawing register with superseded revisions, RFIs, material approvals (one with the client)
 *  - Agarwal office: schedule, DPRs, false-ceiling WO with a fresh claim, painting WO waiting for approval, snags, RFI
 *  - Mitra residence (starts soon): schedule built from the WBS, a material waiting for the client
 * Run: php artisan db:seed --class=DemoSiteSeeder (skips if work orders exist)
 */
class DemoSiteSeeder extends Seeder
{
    private int $company;

    public function run(): void
    {
        if (WorkOrder::withTrashed()->withoutGlobalScope('company')->exists() || DailyReport::exists()) {
            $this->command?->info('Site demo data already present.');

            return;
        }
        Model::unguard();
        $this->company = (int) (DB::table('companies')->where('is_default', true)->value('id') ?? 1);
        $u = fn ($email) => User::where('email', $email)->firstOrFail();
        $admin = $u('admin@test.com');
        $pm = $u('pm@test.com');
        $director = $u('director@test.com');
        $accounts = $u('accounts@test.com');
        $ananya = $u('ananya.sen@example.com');   // site engineer
        $rahul = $u('rahul.dutta@example.com');
        $vikram = $u('vikram.das@example.com');
        Auth::setUser($pm);

        $muk = Project::find(1);
        $agr = Project::find(2);
        $mitra = Project::where('name', 'like', '%Mitra residence%')->first();
        $v = Vendor::with('user')->orderBy('id')->get()->keyBy('id');
        foreach ([1 => ['AAKFK4521M', 2, 'A'], 2 => ['AEPPR7810K', 1, 'A'], 3 => ['ACXPD3321L', 1, 'B'], 4 => ['AAJFC9087Q', 2, 'B'], 5 => ['AASFS6612H', 2, 'A'], 6 => ['AAGFB1209R', 2, 'C']] as $id => [$pan, $tds, $g]) {
            $v[$id]?->update(['pan' => $pan, 'tds_rate' => $tds, 'grade' => $g]);
        }

        DB::transaction(function () use ($muk, $agr, $mitra, $v, $admin, $pm, $director, $accounts, $ananya, $rahul, $vikram) {
            /* ================= Schedules ================= */
            $mukActs = $this->schedule($muk, [
                // code, name, wbs code, start, end, done %, predecessors, responsible
                ['A01', 'Site preparation & protection', 'WBS-01', '2026-08-06', '2026-08-12', 100, [], $ananya],
                ['A02', 'Civil: wall chasing, partitions, plaster', 'WBS-02', '2026-08-13', '2026-09-05', 100, ['A01'], $ananya],
                ['A03', 'Electrical conduiting & wiring', 'WBS-03', '2026-08-25', '2026-09-30', 100, ['A01'], $rahul],
                ['A04', 'Plumbing - bathrooms & kitchen', 'WBS-04', '2026-08-25', '2026-09-25', 100, ['A01'], $rahul],
                ['A05', 'False ceiling & cove lights', 'WBS-06', '2026-10-01', '2026-10-31', 90, ['A03'], $ananya],
                ['A06', 'Flooring - vitrified & wooden', 'WBS-05', '2026-09-26', '2026-10-30', 100, ['A02', 'A04'], $ananya],
                ['A07', 'Furniture - wardrobes, kitchen, TV unit', 'WBS-09', '2026-10-01', '2026-12-10', 45, ['A02'], $vikram],
                ['A08', 'Painting - putty, primer, two coats', 'WBS-07', '2026-11-01', '2026-12-05', 35, ['A05'], $ananya],
                ['A09', 'UPVC windows', 'WBS-08', '2026-11-05', '2026-11-25', 40, ['A02'], $rahul],
                ['A10', 'MEP fixtures & testing', 'WBS-11', '2026-11-25', '2026-12-15', 0, ['A03', 'A04'], $rahul],
                ['A11', 'Furnishing - curtains, loose furniture', 'WBS-10', '2026-12-11', '2026-12-26', 0, ['A07', 'A08'], $vikram],
                ['A12', 'Deep clean, snag close-out & handover', 'WBS-12', '2026-12-27', '2027-01-03', 0, ['A10', 'A11'], $pm],
            ]);
            $agrActs = $this->schedule($agr, [
                ['A01', 'Site preparation & hoarding', 'WBS-01', '2026-09-05', '2026-09-10', 100, [], $rahul],
                ['A02', 'Civil: partitions & ducts', 'WBS-02', '2026-09-11', '2026-10-05', 100, ['A01'], $rahul],
                ['A03', 'Electrical & data cabling', 'WBS-03', '2026-09-25', '2026-10-30', 80, ['A01'], $rahul],
                ['A04', 'Pantry plumbing', 'WBS-04', '2026-10-01', '2026-10-20', 100, ['A02'], $vikram],
                ['A05', 'Grid false ceiling', 'WBS-06', '2026-10-31', '2026-11-25', 30, ['A03'], $vikram],
                ['A06', 'Carpet tile & vinyl flooring', 'WBS-05', '2026-11-20', '2026-12-10', 0, ['A05'], $vikram],
                ['A07', 'Workstations & cabins', 'WBS-09', '2026-11-01', '2026-12-25', 15, ['A02'], $vikram],
                ['A08', 'Painting', 'WBS-07', '2026-11-26', '2026-12-20', 0, ['A05'], $rahul],
                ['A09', 'Handover', 'WBS-12', '2026-12-26', '2027-01-10', 0, ['A06', 'A07', 'A08'], $pm],
            ]);
            if ($mitra && $mitra->wbs()->exists()) {
                $lines = $mitra->wbs()->get();
                $start = $mitra->start_date;
                $end = $mitra->dueDate();
                $each = max(1, intdiv((int) $start->diffInDays($end) + 1, $lines->count()));
                $prev = null;
                foreach ($lines as $i => $w) {
                    $s = $start->copy()->addDays($i * $each);
                    $prev = ScheduleActivity::create(['project_id' => $mitra->id, 'code' => 'A' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 'name' => $w->name, 'wbs_id' => $w->id,
                        'uom' => '%', 'planned_qty' => 100, 'start_date' => $s, 'end_date' => $i === $lines->count() - 1 ? $end : $s->copy()->addDays($each - 1),
                        'predecessors' => $prev ? [$prev->id] : [], 'responsible_user_id' => $mitra->project_manager_id, 'sort' => $i + 1]);
                }
            }

            /* ================= DPRs ================= */
            $this->dprs($muk, $mukActs, $ananya, $pm, [
                ['A07' => 1.5, 'A08' => 2, 'A09' => 4, 'A05' => 1], [['Carpentry', 1, 6], ['Painting', 4, 3], ['Electrical', 2, 1], ['Helpers', null, 3]],
                'Wardrobe carcass fixing in master bedroom; putty second coat in living room; UPVC frames fixed in kids room.',
                ['Laminate shade for kitchen shutters still awaited from client.', 'Painting contractor short of two painters on Monday.', null, null, 'Cove light driver for living room found faulty - replaced.'],
            ]);
            $this->dprs($agr, $agrActs, $rahul, $pm, [
                ['A03' => 2, 'A05' => 3, 'A07' => 1.5], [['False ceiling', 5, 5], ['Electrical', 2, 3], ['Carpentry', 1, 4], ['Helpers', null, 2]],
                'GI grid for open office ceiling; data cabling to workstation cluster B; cabin partition framing.',
                ['Building society allows material lift only 10 am - 1 pm.', null, 'Gypsum board delivery delayed by a day.', null, null],
            ], 6);

            /* ================= Attendance ================= */
            foreach ([[$muk, [$ananya, $vikram]], [$agr, [$rahul]]] as [$p, $people]) {
                foreach ($people as $k => $person) {
                    for ($d = today()->copy()->startOfMonth(); $d->lt(today()); $d->addDay()) {
                        if ($d->isSunday() || ($k === 1 && $d->day === 7)) {
                            continue;
                        }
                        $manual = $person->is($vikram) && $d->day === 11;
                        $in = $d->copy()->setTime(3, 45 + ($d->day % 4) * 5);  // ~9:15-9:45 IST, stored UTC
                        SiteAttendance::create(['project_id' => $p->id, 'user_id' => $person->id, 'work_date' => $d->toDateString(),
                            'check_in_at' => $in, 'check_out_at' => $in->copy()->addHours(8)->addMinutes($d->day % 3 * 20),
                            'lat' => $manual ? null : ($p->id === 1 ? 22.5186 : 22.5726) + ($d->day % 5) / 20000, 'lng' => $manual ? null : ($p->id === 1 ? 88.3639 : 88.4312) + ($d->day % 3) / 20000,
                            'accuracy_m' => $manual ? null : 8 + $d->day % 12, 'method' => $manual ? 'manual' : 'app',
                            'note' => $manual ? 'Phone battery dead - confirmed by site supervisor' : null, 'marked_by' => $manual ? $pm->id : null]);
                    }
                }
            }

            /* ================= Work orders & RA bills ================= */
            $approvals = app(ApprovalService::class);
            $woCarp = $this->workOrder($muk, $v[1], 'WBS-09', 'Carpentry - wardrobes, kitchen and TV unit', '2026-10-01', '2026-12-10', [
                ['Wardrobe carcass & shutters (BWP ply, laminate finish)', 'sq.ft', 260, 1350],
                ['Modular kitchen base & wall units', 'r.ft', 34, 6200],
                ['TV unit with back panel', 'nos', 1, 48000],
                ['Study table with overhead storage', 'nos', 2, 26500],
            ], 10, 5, 18, 2, '7 days after accounts verification', $admin, $approvals, $pm, $director);
            $woElec = $this->workOrder($muk, $v[2], 'WBS-03', 'Electrical wiring, DB and points', '2026-08-25', '2026-09-30', [
                ['Concealed conduiting & wiring (points)', 'pts', 145, 650],
                ['Distribution board with MCB/RCCB', 'nos', 2, 14500],
                ['Data & TV points', 'pts', 12, 900],
                ['Cove light wiring', 'r.ft', 180, 85],
            ], 0, 5, 18, 1, '50% on certification, balance on handover', $admin, $approvals, $pm, $director);
            $woCeil = $this->workOrder($agr, $v[5], 'WBS-06', 'Grid & gypsum false ceiling', '2026-10-31', '2026-11-25', [
                ['Grid ceiling 600x600 mineral fibre', 'sq.ft', 2400, 78],
                ['Gypsum ceiling with cove (cabins)', 'sq.ft', 650, 115],
                ['Cut-outs for lights & diffusers', 'nos', 96, 120],
            ], 10, 5, 18, 2, '7 days after certification', $admin, $approvals, $pm, $director);
            // Painting WO: sent for approval, waiting for the PM
            $woPaint = $this->workOrder($agr, $v[4], 'WBS-07', 'Painting - office & cabins', '2026-11-26', '2026-12-20', [
                ['Putty, primer and two coats emulsion', 'sq.ft', 6200, 24],
                ['Enamel on doors & frames', 'sq.ft', 420, 42],
            ], 0, 5, 18, 2, 'On completion', $admin, $approvals, null, null);

            Auth::setUser($admin);
            // Carpentry: RA-01 paid, RA-02 verified by accounts (ready to pay)
            $b1 = $this->ra($woCarp, '2026-10-01', '2026-10-31', [90, 10, 0, 0], 'paid', [$ananya, $admin, $pm, $accounts], '2026-11-04');
            $this->ra($woCarp, '2026-11-01', '2026-11-12', [45, 8, 0.6, 1], 'accounts_verified', [$ananya, $admin, $pm, $accounts], null, ['other' => 4500, 'note' => 'Plywood issued from our store (3 sheets)']);
            // Electrical: RA-01 paid, RA-02 certified - waiting PM approval
            $this->ra($woElec, '2026-08-25', '2026-09-20', [110, 1, 8, 140], 'paid', [$rahul, $admin, $pm, $accounts], '2026-09-28');
            $this->ra($woElec, '2026-09-21', '2026-10-05', [35, 1, 4, 40], 'certified', [$rahul, $admin, null, null], null, [], [0 => 33]);
            // Ceiling: fresh claim from the contractor, waiting site verification
            Auth::setUser($v[5]->user);
            SubcontractController::raiseRa($woCeil->load('items'), ['period_from' => '2026-10-31', 'period_to' => today()->subDay()->toDateString(), 'qty' => $woCeil->items->mapWithKeys(fn ($i, $k) => [$i->id => [900, 120, 30][$k] ?? 0])->all()]);
            Auth::setUser($pm);

            /* ================= QA/QC & snags ================= */
            $cl = QaChecklist::pluck('id', 'discipline');
            $this->inspection($muk, $cl['Electrical'], 'WBS-03', 'Whole flat - before ceiling closure', '2026-09-30', $ananya, [], 'pass', true);
            $this->inspection($muk, $cl['Civil'], 'WBS-02', 'All rooms', '2026-09-05', $ananya, [], 'pass', true);
            $fc = $this->inspection($muk, $cl['False ceiling'], 'WBS-06', 'Living & dining', '2026-11-02', $ananya, [3 => 'Joint visible near AC duct'], 'conditional', false, 'Re-tape and finish the joint near the AC duct.');
            $fu = $this->inspection($muk, $cl['Furniture'], 'WBS-09', 'Master bedroom wardrobe', today()->subDays(2)->toDateString(), $ananya, [1 => 'Right shutter out of alignment by 3 mm', 3 => 'Edge band peeling at bottom'], 'fail', false, 'Re-align shutter hinges; redo edge banding on the bottom panel.');
            $snag = fn (array $a) => Snag::create($a + ['project_id' => $muk->id, 'raised_by' => $ananya->id]);
            $snag(['qa_inspection_id' => $fc->id, 'location' => 'Living room ceiling near AC duct', 'issue' => 'Gypsum joint visible after primer', 'trade' => 'False ceiling', 'vendor_id' => null, 'assigned_user_id' => $ananya->id, 'due_date' => today()->subDays(4), 'priority' => 'medium', 'status' => 'rectified', 'rectified_at' => now()->subDay(), 'rectified_by' => $ananya->id, 'notes' => 'Re-taped and sanded.']);
            $snag(['qa_inspection_id' => $fu->id, 'location' => 'Master bedroom wardrobe', 'issue' => 'Right shutter out of alignment by 3 mm', 'trade' => 'Carpentry', 'vendor_id' => 1, 'assigned_user_id' => $vikram->id, 'due_date' => today()->addDay(), 'priority' => 'high', 'status' => 'open']);
            $snag(['qa_inspection_id' => $fu->id, 'location' => 'Master bedroom wardrobe', 'issue' => 'Edge band peeling at bottom panel', 'trade' => 'Carpentry', 'vendor_id' => 1, 'assigned_user_id' => $vikram->id, 'due_date' => today()->subDay(), 'priority' => 'medium', 'status' => 'open']);
            $snag(['location' => 'Kids bedroom', 'issue' => 'Switch plate cracked', 'trade' => 'Electrical', 'vendor_id' => 2, 'assigned_user_id' => $ananya->id, 'due_date' => today()->subDays(6), 'priority' => 'low', 'status' => 'verified', 'rectified_at' => now()->subDays(5), 'rectified_by' => $ananya->id, 'verified_at' => now()->subDays(4), 'verified_by' => $pm->id]);
            $snag(['location' => 'Common bathroom', 'issue' => 'Slow drainage in shower area', 'trade' => 'Plumbing', 'vendor_id' => 3, 'assigned_user_id' => $ananya->id, 'due_date' => today()->subDays(12), 'priority' => 'high', 'status' => 'closed', 'rectified_at' => now()->subDays(14), 'rectified_by' => $ananya->id, 'verified_at' => now()->subDays(13), 'verified_by' => $pm->id, 'closed_at' => now()->subDays(13)]);
            $snag(['location' => 'Living room east wall', 'issue' => 'Paint patch / roller marks visible in daylight', 'trade' => 'Painting', 'vendor_id' => 4, 'assigned_user_id' => $ananya->id, 'due_date' => today()->addDays(4), 'priority' => 'low', 'status' => 'open']);
            Snag::create(['project_id' => $agr->id, 'raised_by' => $rahul->id, 'location' => 'Cabin 2', 'issue' => 'Grid ceiling tile sagging near diffuser', 'trade' => 'False ceiling', 'vendor_id' => 5, 'assigned_user_id' => $vikram->id, 'due_date' => today()->addDays(2), 'priority' => 'medium', 'status' => 'open']);
            Snag::create(['project_id' => $agr->id, 'raised_by' => $rahul->id, 'location' => 'Pantry', 'issue' => 'Sink trap leaking', 'trade' => 'Plumbing', 'vendor_id' => 3, 'assigned_user_id' => $vikram->id, 'due_date' => today()->subDays(3), 'priority' => 'high', 'status' => 'rectified', 'rectified_at' => now()->subDay(), 'rectified_by' => $vikram->id]);

            /* ================= Safety ================= */
            foreach ([[$muk, $ananya], [$agr, $rahul]] as [$p, $by]) {
                for ($w = 6; $w >= 0; $w--) {
                    $d = today()->copy()->subWeeks($w)->startOfWeek();
                    $topics = ['Ladder & scaffold safety', 'Power tool handling', 'Electrical isolation (LOTO)', 'Housekeeping & dust control', 'Fire extinguisher use', 'Working at height', 'PPE refresher'];
                    SafetyRecord::create(['project_id' => $p->id, 'type' => 'toolbox_talk', 'record_date' => $d, 'title' => 'Toolbox: ' . $topics[$w], 'people_count' => 8 + $w % 4, 'status' => 'closed', 'recorded_by' => $by->id]);
                    SafetyRecord::create(['project_id' => $p->id, 'type' => 'ppe_check', 'record_date' => $d->copy()->addDays(3), 'title' => 'Weekly PPE check', 'compliant' => $w !== 2, 'status' => 'closed', 'recorded_by' => $by->id,
                        'corrective_action' => $w === 2 ? 'Two helpers without safety shoes - sent back, contractor warned.' : null]);
                }
            }
            SafetyRecord::create(['project_id' => $muk->id, 'type' => 'incident', 'record_date' => today()->subDays(38), 'title' => 'Minor cut while handling laminate sheet', 'description' => 'Helper cut his palm on a laminate edge. First aid given on site.', 'severity' => 'low', 'injury' => true, 'lost_hours' => 2, 'corrective_action' => 'Cut-resistant gloves issued for laminate handling.', 'status' => 'closed', 'recorded_by' => $ananya->id]);
            SafetyRecord::create(['project_id' => $muk->id, 'type' => 'near_miss', 'record_date' => today()->subDays(3), 'title' => 'Drill left plugged in on ladder top', 'description' => 'Noticed during rounds; could have fallen on the painter below.', 'severity' => 'medium', 'corrective_action' => 'Tools to be unplugged and kept on the floor when not in use; covered in next toolbox talk.', 'status' => 'open', 'recorded_by' => $ananya->id]);
            SafetyRecord::create(['project_id' => $agr->id, 'type' => 'work_at_height', 'record_date' => today()->subDays(5), 'title' => 'Permit - ceiling grid at 3.6 m', 'compliant' => true, 'status' => 'closed', 'recorded_by' => $rahul->id]);
            SafetyRecord::create(['project_id' => $agr->id, 'type' => 'electrical', 'record_date' => today()->subDays(1), 'title' => 'Temporary DB check', 'compliant' => false, 'corrective_action' => 'ELCB not tripping on test - electrician to replace before Monday.', 'status' => 'open', 'recorded_by' => $rahul->id]);

            /* ================= Drawings ================= */
            Auth::setUser($admin);
            $dwg = function (Project $p, string $no, string $title, string $disc, array $revs) use ($admin, $pm) {
                $d = Drawing::create(['project_id' => $p->id, 'drawing_no' => $no, 'title' => $title, 'discipline' => $disc]);
                $current = null;
                foreach ($revs as [$rev, $date, $status, $note]) {
                    $path = 'drawings/' . $p->id . '/' . $no . '-' . $rev . '.pdf';
                    Storage::disk('local')->put($path, $this->pdf($p, $no, $title, $rev, $date, $note));
                    $r = $d->revisions()->create(['revision' => $rev, 'revision_date' => $date, 'designer_id' => $admin->id, 'path' => $path, 'original_name' => $no . '-' . $rev . '.pdf',
                        'change_note' => $note, 'status' => $status, 'reviewed_by' => $status === 'submitted' ? null : $pm->id, 'reviewed_at' => $status === 'submitted' ? null : Carbon::parse($date)->addDay(),
                        'review_comment' => $status === 'rejected' ? 'Wardrobe depth must be 600 mm, not 550.' : null]);
                    if ($status === 'approved') {
                        $current = $r;
                    }
                }
                $d->update(['current_revision_id' => $current?->id]);

                return $d;
            };
            $liv = $dwg($muk, 'CW-MUK-ID-101', 'Living & dining furniture layout', 'Interior layout', [['R0', '2026-08-01', 'superseded', 'First issue'], ['R1', '2026-09-10', 'approved', 'TV wall moved 300 mm; crockery unit added'], ['R2', today()->subDays(1)->toDateString(), 'submitted', 'Client asked for a bar counter near dining']]);
            $dwg($muk, 'CW-MUK-FU-201', 'Master bedroom wardrobe - elevations', 'Furniture', [['R0', '2026-09-15', 'superseded', 'First issue'], ['R1', '2026-09-22', 'rejected', 'Loft added'], ['R2', '2026-09-26', 'approved', 'Loft added; depth 600 mm']]);
            $dwg($muk, 'CW-MUK-EL-301', 'Electrical point layout', 'Electrical', [['R0', '2026-08-05', 'superseded', 'First issue'], ['R1', '2026-08-22', 'approved', 'Extra points at study and bedside']]);
            $dwg($muk, 'CW-MUK-RCP-401', 'Reflected ceiling plan with cove', 'False ceiling (RCP)', [['R0', '2026-09-25', 'approved', 'First issue']]);
            $dwg($muk, 'CW-MUK-KT-202', 'Kitchen elevations', 'Furniture', [['R0', '2026-09-28', 'approved', 'First issue']]);
            $dwg($agr, 'CW-AGR-ID-101', 'Office layout - workstations & cabins', 'Interior layout', [['R0', '2026-09-01', 'superseded', 'First issue'], ['R1', '2026-09-20', 'approved', '4 more workstations']]);
            $dwg($agr, 'CW-AGR-RCP-401', 'Ceiling plan - grid & gypsum', 'False ceiling (RCP)', [['R0', '2026-10-20', 'approved', 'First issue']]);

            /* ================= RFIs ================= */
            Rfi::create(['project_id' => $muk->id, 'drawing_id' => $liv->id, 'subject' => 'Height of crockery unit top', 'question' => 'Drawing R1 shows 900 mm but the window sill is at 850 mm. Please confirm the top height.', 'raised_by' => $vikram->id, 'raised_on' => today()->subDays(4), 'responsible_user_id' => $admin->id, 'due_date' => today()->subDays(1), 'status' => 'open']);
            Rfi::create(['project_id' => $muk->id, 'subject' => 'Cove light colour temperature', 'question' => 'Warm white 3000K or neutral 4000K for the living room cove?', 'raised_by' => $ananya->id, 'raised_on' => today()->subDays(9), 'responsible_user_id' => $admin->id, 'due_date' => today()->subDays(7), 'response' => '3000K warm white in living and bedrooms; 4000K in kitchen.', 'responded_by' => $admin->id, 'responded_at' => now()->subDays(7), 'status' => 'answered']);
            Rfi::create(['project_id' => $muk->id, 'subject' => 'Bathroom tile layout start point', 'question' => 'Start tiles from the door or the shower wall?', 'raised_by' => $ananya->id, 'raised_on' => '2026-09-20', 'responsible_user_id' => $admin->id, 'due_date' => '2026-09-22', 'response' => 'Start full tile at the shower wall; cut tiles at the door side.', 'responded_by' => $admin->id, 'responded_at' => '2026-09-21 06:30:00', 'status' => 'closed']);
            Rfi::create(['project_id' => $agr->id, 'subject' => 'Diffuser positions in cabin 3', 'question' => 'HVAC diffusers clash with the light layout in cabin 3. Which one shifts?', 'raised_by' => $rahul->id, 'raised_on' => today()->subDays(2), 'responsible_user_id' => $pm->id, 'due_date' => today()->addDays(1), 'status' => 'under_review']);

            /* ================= Material approvals ================= */
            $ma = function (Project $p, string $mat, ?string $brand, ?int $item, string $where, string $status, ?string $spec = null, array $extra = []) use ($admin, $pm) {
                $m = MaterialApproval::create(['project_id' => $p->id, 'inventory_item_id' => $item, 'material' => $mat, 'brand' => $brand, 'specification' => $spec, 'location_use' => $where,
                    'proposed_by' => $admin->id, 'status' => $status,
                    'sample_submitted_on' => $status === 'proposed' ? null : today()->subDays(6),
                    'designer_id' => in_array($status, ['designer_approved', 'client_approved', 'rejected'], true) ? $admin->id : null,
                    'designer_at' => in_array($status, ['designer_approved', 'client_approved', 'rejected'], true) ? now()->subDays(3) : null] + $extra);
                $color = ['Laminate' => [92, 64, 51], 'Tile' => [200, 196, 188], 'Paint' => [233, 221, 200], 'Veneer' => [150, 101, 61], 'Fabric' => [120, 130, 150]];
                $key = collect(array_keys($color))->first(fn ($k) => str_contains($mat, $k)) ?? 'Fabric';
                $path = 'materials/' . $p->id . '/' . $m->ma_no . '.png';
                Storage::disk('local')->put($path, $this->swatch($color[$key], $mat));
                $m->photos()->create(['path' => $path, 'caption' => 'Sample', 'uploaded_by' => $admin->id]);

                return $m;
            };
            $rohan = User::where('email', 'rohan.mukherjee@example.com')->first();
            $ma($muk, 'Matt Laminate - walnut (kitchen shutters)', 'Merino 21842 SF', 5, 'Kitchen shutters', 'designer_approved', '1 mm, suede finish, matching edge band', ['designer_comment' => 'Goes well with the white quartz counter.']);
            $ma($muk, 'Teak Veneer - TV back panel', 'Greenply natural teak', 4, 'Living room TV wall', 'client_approved', 'Matt PU polish', ['client_user_id' => $rohan?->id, 'client_at' => now()->subDays(2)]);
            $ma($muk, 'Vitrified Tile 600x600 - bathrooms', 'Kajaria matt', 13, 'Both bathrooms', 'client_approved', 'Anti-skid', ['client_user_id' => $rohan?->id, 'client_at' => now()->subDays(40), 'sample_submitted_on' => today()->subDays(45)]);
            $ma($muk, 'Paint - living room accent wall', 'Asian Paints Royale - Ivory Sand', 11, 'Living room east wall', 'rejected', null, ['client_user_id' => $rohan?->id, 'client_at' => now()->subDays(1), 'client_comment' => 'Too yellow in evening light - please show a cooler shade.']);
            $ma($muk, 'Fabric - bedroom curtains', 'D\'Decor blackout', null, 'Master bedroom', 'sample_submitted');
            $ma($muk, 'Laminate - wardrobe interiors', 'Merino frosty white', 5, 'All wardrobes (inside)', 'proposed');
            $ma($agr, 'Carpet tile - open office', 'Interface 500x500 graphite', null, 'Open office', 'sample_submitted');
            if ($mitra) {
                $ma($mitra, 'Veneer - main door', 'Greenply teak crown', 4, 'Main door (inside face)', 'designer_approved', 'Matt PU, 30% sheen', ['designer_comment' => 'Matches the moodboard we shared.']);
            }

            app(ScheduleService::class)->rollUp($muk);
            app(ScheduleService::class)->rollUp($agr);
        });
        Model::reguard();
        $this->command?->info('Site demo data seeded.');
    }

    /* ------------------------------------------------------------------ helpers */

    /** @return array code => ScheduleActivity */
    private function schedule(Project $p, array $rows): array
    {
        $wbs = $p->wbs()->pluck('id', 'code');
        $acts = [];
        foreach ($rows as $i => [$code, $name, $w, $s, $e, $pct, $pred, $who]) {
            $acts[$code] = ScheduleActivity::create(['project_id' => $p->id, 'wbs_id' => $wbs[$w] ?? null, 'code' => $code, 'name' => $name, 'uom' => '%', 'planned_qty' => 100,
                'completed_qty' => $pct, 'start_date' => $s, 'end_date' => $e, 'actual_start' => $pct > 0 ? $s : null,
                'actual_finish' => $pct >= 100 ? Carbon::parse($e)->subDays($i % 3)->toDateString() : null,
                'predecessors' => collect($pred)->map(fn ($c) => $acts[$c]->id)->values()->all(), 'responsible_user_id' => $who->id, 'sort' => $i + 1]);
        }

        return $acts;
    }

    /** Daily reports for the last working days; the latest one is submitted and waiting for review. */
    private function dprs(Project $p, array $acts, User $by, User $reviewer, array $spec, int $days = 10): void
    {
        [$perDay, $crew, $work, $issues] = $spec;
        $dates = [];
        for ($d = today()->copy()->subDay(); count($dates) < $days; $d->subDay()) {
            if (!$d->isSunday()) {
                $dates[] = $d->copy();
            }
        }
        $weathers = DailyReport::WEATHER;
        foreach (array_reverse($dates) as $n => $d) {
            $latest = $n === $days - 1;
            $r = DailyReport::create(['project_id' => $p->id, 'report_date' => $d->toDateString(), 'weather' => $weathers[$n % 5 === 3 ? 1 : 0] ?? 'sunny',
                'work_completed' => $work . ($n % 2 ? ' Cleared debris and covered finished floors.' : ''),
                'materials_received' => $n % 3 === 0 ? 'Plywood 18 mm × 12 sheets, laminate × 8 sheets received at site store.' : null,
                'issues' => $issues[$n % count($issues)], 'safety_notes' => $n % 4 === 0 ? 'Toolbox talk held. All workers in PPE.' : 'No incidents.',
                'client_instructions' => $n === 4 ? 'Client asked to hold the bar counter until the revised layout is approved.' : null,
                'tomorrow_plan' => 'Continue ' . strtolower(\Illuminate\Support\Str::before($work, ';')) . '.',
                'status' => $latest ? 'submitted' : 'reviewed', 'created_by' => $by->id, 'submitted_at' => $d->copy()->setTime(13, 0),
                'reviewed_by' => $latest ? null : $reviewer->id, 'reviewed_at' => $latest ? null : $d->copy()->addDay()->setTime(5, 30), 'review_note' => !$latest && $n === 2 ? 'Push the furniture crew - we are behind on wardrobes.' : null]);
            foreach ($crew as [$trade, $vendor, $heads]) {
                $r->manpower()->create(['trade' => $trade, 'vendor_id' => $vendor, 'headcount' => max(1, $heads + ($n % 3) - 1), 'hours' => 8, 'rate' => ['Helpers' => 600][$trade] ?? 950]);
            }
            foreach ($perDay as $code => $q) {
                if (isset($acts[$code]) && (float) $acts[$code]->completed_qty < 100) {
                    $r->progress()->create(['schedule_activity_id' => $acts[$code]->id, 'quantity' => $q, 'note' => null]);
                }
            }
        }
    }

    private function workOrder(Project $p, Vendor $v, string $wbs, string $title, string $s, string $e, array $items, float $adv, float $ret, float $gst, float $tds, string $terms,
                               User $by, ApprovalService $approvals, ?User $pm, ?User $director): WorkOrder
    {
        Auth::setUser($by);
        $wo = WorkOrder::create(['company_id' => $this->company, 'project_id' => $p->id, 'wbs_id' => $p->wbs()->where('code', $wbs)->value('id'), 'vendor_id' => $v->id, 'title' => $title,
            'scope' => 'As per approved drawings and specifications. Includes material handling within the site, cleaning after work and rectification of snags during the defects liability period (12 months).',
            'start_date' => $s, 'end_date' => $e, 'advance_pct' => $adv, 'retention_pct' => $ret, 'gst_rate' => $gst, 'tds_rate' => $tds, 'payment_terms' => $terms, 'status' => 'draft', 'created_by' => $by->id]);
        $total = 0;
        foreach ($items as $i => [$d, $uom, $q, $rate]) {
            $wo->items()->create(['sort' => $i + 1, 'description' => $d, 'uom' => $uom, 'quantity' => $q, 'rate' => $rate, 'amount' => round($q * $rate, 2)]);
            $total += $q * $rate;
        }
        $wo->update(['value' => round($total, 2)]);
        $req = $approvals->submit('work_order', $wo->fresh(['vendor.user', 'project']), $by);
        // Approvers act in turn (PM, then Director above the limit)
        foreach ([$pm, $director] as $who) {
            if ($req && $who && $req->fresh()->status === 'pending' && $approvals->canAct($req->fresh(), $who)) {
                $req = $approvals->decide($req->fresh(), $who, 'approved', 'Rates checked against estimate.');
            }
        }
        $wo->refresh();
        if (!$req) {
            $wo->update(['status' => 'approved']);
        }
        $wo->forceFill(['created_at' => Carbon::parse($s)->subDays(5), 'updated_at' => Carbon::parse($s)->subDays(3)])->saveQuietly();

        return $wo->fresh('items');
    }

    /** Raise an RA bill and walk it to $status. $people = [verifier, certifier, PM, accounts]. */
    private function ra(WorkOrder $wo, string $from, string $to, array $qty, string $status, array $people, ?string $paidOn, array $deduct = [], array $certOverride = []): RaBill
    {
        $map = $wo->items->values()->mapWithKeys(fn ($i, $k) => [$i->id => $qty[$k] ?? 0])->all();
        $b = SubcontractController::raiseRa($wo->load('items'), ['period_from' => $from, 'period_to' => $to, 'qty' => $map]);
        $t = Carbon::parse($to)->setTime(6, 0);
        $order = ['site_verified', 'certified', 'pm_approved', 'accounts_verified'];
        $stamp = [['verified_by', 'verified_at'], ['certified_by', 'certified_at'], ['approved_by', 'approved_at'], ['accounts_by', 'accounts_at']];
        $target = in_array($status, ['paid', 'partially_paid'], true) ? 'accounts_verified' : $status;
        foreach ($order as $k => $st) {
            if (!$people[$k]) {
                break;
            }
            if ($st === 'certified') {
                foreach ($certOverride as $idx => $c) {
                    $b->items->values()[$idx]?->update(['certified_qty' => $c]);
                }
            }
            if ($st === 'accounts_verified' && $deduct) {
                $b->update(['other_deductions' => $deduct['other'], 'deduction_note' => $deduct['note']]);
            }
            $b->update(['status' => $st, $stamp[$k][0] => $people[$k]->id, $stamp[$k][1] => $t->copy()->addDays($k + 1)->min(now()->subHour())]);
            if ($st === $target) {
                break;
            }
        }
        $b->refresh()->setRelation('workOrder', $wo);
        $b->recalc();
        $b->forceFill(['created_at' => $t, 'updated_at' => $t->copy()->addDays(4)])->saveQuietly();
        if ($paidOn) {
            $b->payments()->create(['payment_date' => $paidOn, 'amount' => $b->net_payable, 'mode' => 'NEFT', 'reference' => 'UTR' . substr(md5($b->ra_no), 0, 10), 'created_by' => User::where('email', 'accounts@test.com')->value('id')]);
            $b->refreshPaid();
        }

        return $b;
    }

    private function inspection(Project $p, int $checklist, string $wbs, string $loc, string $date, User $by, array $fails, string $result, bool $closed, ?string $rect = null): QaInspection
    {
        $points = QaChecklist::find($checklist)->points;
        $res = collect($points)->values()->map(fn ($pt, $i) => ['point' => $pt, 'result' => isset($fails[$i]) ? 'fail' : 'ok', 'remark' => $fails[$i] ?? null])->all();

        return QaInspection::create(['project_id' => $p->id, 'wbs_id' => $p->wbs()->where('code', $wbs)->value('id'), 'qa_checklist_id' => $checklist, 'location' => $loc, 'inspection_date' => $date,
            'inspector_id' => $by->id, 'results' => $res, 'result' => $result, 'rectification' => $rect, 'status' => $closed ? 'closed' : 'open',
            'closed_by' => $closed ? User::where('email', 'pm@test.com')->value('id') : null, 'closed_at' => $closed ? Carbon::parse($date)->addDay() : null, 'closure_note' => $closed ? 'Accepted.' : null]);
    }

    private function pdf(Project $p, string $no, string $title, string $rev, string $date, ?string $note): string
    {
        $html = '<html><body style="font-family:DejaVu Sans,sans-serif;margin:0">'
            . '<div style="border:2px solid #222;height:520px;margin:20px;position:relative">'
            . '<div style="position:absolute;left:40px;top:40px;width:420px;height:300px;border:1px solid #999"></div>'
            . '<div style="position:absolute;left:80px;top:90px;width:140px;height:90px;border:1px dashed #666"></div>'
            . '<div style="position:absolute;left:260px;top:120px;width:160px;height:180px;border:1px dashed #666"></div>'
            . '<div style="position:absolute;right:0;bottom:0;width:320px;border-left:2px solid #222;border-top:2px solid #222;font-size:11px">'
            . '<div style="padding:6px;border-bottom:1px solid #222"><b>CHISEL &amp; WOOD</b> Interiors</div>'
            . '<div style="padding:6px;border-bottom:1px solid #222">Project: ' . e($p->name) . '</div>'
            . '<div style="padding:6px;border-bottom:1px solid #222">Title: ' . e($title) . '</div>'
            . '<div style="padding:6px;border-bottom:1px solid #222">Drawing: <b>' . e($no) . '</b> &nbsp; Rev: <b>' . e($rev) . '</b> &nbsp; Date: ' . e($date) . '</div>'
            . '<div style="padding:6px">' . e($note ?? '') . '</div></div></div></body></html>';

        return Pdf::loadHTML($html)->setPaper('a4', 'landscape')->output();
    }

    private function swatch(array $rgb, string $label): string
    {
        $im = imagecreatetruecolor(480, 360);
        $base = imagecolorallocate($im, ...$rgb);
        imagefill($im, 0, 0, $base);
        for ($y = 0; $y < 360; $y += 6) {   // a little grain so it reads as a material
            $c = imagecolorallocate($im, max(0, $rgb[0] - 12 + ($y % 18)), max(0, $rgb[1] - 10 + ($y % 12)), max(0, $rgb[2] - 8 + ($y % 9)));
            imageline($im, 0, $y, 480, $y + ($y % 30) - 15, $c);
        }
        $white = imagecolorallocate($im, 255, 255, 255);
        imagefilledrectangle($im, 0, 320, 480, 360, imagecolorallocate($im, 30, 30, 30));
        imagestring($im, 4, 12, 332, substr($label, 0, 55), $white);
        ob_start();
        imagepng($im);
        imagedestroy($im);

        return ob_get_clean();
    }
}
