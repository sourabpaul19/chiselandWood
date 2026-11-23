<?php

namespace App\Console\Commands;

use App\Models\AccessRole;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\ContractAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Daily: turn contract alerts (payment due, completion, warranty, insurance, guarantee, retention)
 * into bell notifications for the project manager, director and anyone with contract approval rights.
 * Each alert is sent once per person (keyed by alert type, contract and date).
 */
class SendContractAlerts extends Command
{
    protected $signature = 'contracts:alerts';
    protected $description = 'Notify the team about contract dates and payments coming up';

    public function handle(): int
    {
        $alerts = ContractAlerts::all()->filter(fn ($a) => $a['days'] <= 14);
        $managers = User::where('role', 'admin')->where('status', 'active')
            ->whereIn('access_role_id', AccessRole::whereIn('key', ['super_admin', 'director', 'accounts'])->pluck('id'))->get();
        $sent = 0;

        foreach ($alerts as $a) {
            $contract = \App\Models\Contract::with('project')->find($a['contract_id']);
            $people = $managers->merge(User::whereIn('id', array_filter([$contract->project?->project_manager_id, $contract->project?->project_director_id]))->get())->unique('id');
            foreach ($people as $u) {
                $already = DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $u->id)
                    ->where('data', 'like', '%"key":"' . $a['key'] . '"%')->exists();
                if ($already) {
                    continue;
                }
                $n = new AppNotification('contract', $a['title'] . ' - ' . $a['contract'], $a['detail'], $a['url'], $a['level'] === 'red');
                $u->notifyNow($n->withKey($a['key']));
                $sent++;
            }
        }
        $this->info("{$alerts->count()} alerts in the next 14 days, {$sent} notifications sent.");

        return self::SUCCESS;
    }
}
