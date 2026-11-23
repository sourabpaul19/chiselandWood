<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo content for the task workspace: sharing, checklists, progress, and a
 * conversation between staff, the client and vendors (incl. one internal note).
 *
 * Run: php artisan db:seed --class=DemoTaskCollaborationSeeder   (safe to re-run)
 */
class DemoTaskCollaborationSeeder extends Seeder
{
    public function run(): void
    {
        $uid = fn ($email) => DB::table('users')->where('email', $email)->value('id');
        $admin = DB::table('users')->where('role', 'admin')->value('id');
        $people = [
            'admin'   => [$admin, 'admin'],
            'ananya'  => [$uid('ananya.sen@example.com'), 'staff'],
            'rahul'   => [$uid('rahul.dutta@example.com'), 'staff'],
            'moumita' => [$uid('moumita.roy@example.com'), 'staff'],
            'vikram'  => [$uid('vikram.das@example.com'), 'staff'],
            'rohan'   => [$uid('rohan.mukherjee@example.com'), 'client'],
            'priya'   => [$uid('priya.agarwal@example.com'), 'client'],
            'neha'    => [$uid('neha.kapoor@example.com'), 'client'],
            'wood'    => [$uid('kolkata.woodcraft.works@example.com'), 'vendor'],
            'ray'     => [$uid('ray.electricals@example.com'), 'vendor'],
            'sky'     => [$uid('skyline.ceilings@example.com'), 'vendor'],
        ];
        if (in_array(null, array_column($people, 0), true)) {
            $this->command?->warn('Demo users missing - run DemoDataSeeder first.');
            return;
        }

        // [task title, client?, vendor?, progress, checklist [title, done], messages [who, hours ago, body, internal]]
        $tasks = [
            ['Wardrobe carcass fabrication', true, true, null, [
                ['Cut list approved', true], ['Carcass assembly - master bedroom', true], ['Carcass assembly - kids room', false],
                ['Shutters & laminate pressing', false], ['Hardware fitting (hinges, channels)', false],
            ], [
                ['vikram', 96, "Carcass for the master bedroom wardrobe is assembled and fixed to the wall. Kids room starts Monday.", false],
                ['wood', 90, "Shutters are at the pressing unit. Merino matte laminate as per the approved sample - ready by Thursday.", false],
                ['rohan', 30, "Looks great in the photos! Can the internal shelves in the kids room be adjustable rather than fixed?", false],
                ['ananya', 26, "Yes - we'll use shelf pins so the height can be changed later. No extra cost.", false],
                ['rahul', 20, "Note: shelf pins not in stock - raise a small PO with Bengal Hardware before Monday.", true],
            ]],
            ['Finalize living room 3D renders', true, false, null, [
                ['TV unit option A', true], ['TV unit option B', true], ['Lighting moodboard', true], ['Client sign-off', true],
            ], [
                ['moumita', 2160, "Renders for options A and B are attached in the project discussion. Option B uses walnut veneer shelves.", false],
                ['rohan', 2150, "Option B approved. Please go ahead.", false],
            ]],
            ['Electrical conduit layout check', false, true, 80, [], [
                ['rahul', 120, "Please confirm conduit routes for the TV wall and wardrobe lights before the false ceiling closes.", false],
                ['ray', 100, "Checked on site. TV wall conduit is fine. Wardrobe profile light needs one extra junction box - will add tomorrow.", false],
            ]],
            ['False ceiling grid installation', false, true, null, [
                ['Level marking', true], ['Main runners', true], ['Cross tees - open office', false], ['Cutouts for lights & AC', false],
            ], [
                ['vikram', 70, "Main runners done across the open office. Waiting for AC cutout positions from the HVAC team.", false],
                ['sky', 48, "Cross tees material delivered to site. Our team can continue on Wednesday once AC positions are marked.", false],
            ]],
            ['Workstation layout approval', true, false, null, [], [
                ['ananya', 1560, "Layout v3: 42 seats with 2 cabins and a 6-seat meeting room. Please review and approve.", false],
                ['priya', 1540, "Approved. Please keep the reception counter as in v2.", false],
            ]],
            ['Cafe mood board presentation', true, false, 45, [
                ['Industrial theme board', true], ['Lighting options', true], ['Seating layout for 45 covers', false], ['Material samples', false],
            ], [
                ['ananya', 200, "Mood board v1 is ready - exposed brick, black metal and warm Edison lighting. Seating layout next.", false],
                ['neha', 150, "Love the direction. Could we add more greenery near the windows and a small retail shelf by the counter?", false],
            ]],
        ];

        foreach ($tasks as [$title, $client, $vendor, $progress, $checklist, $messages]) {
            $task = DB::table('tasks')->where('title', $title)->whereNull('deleted_at')->first();
            if (!$task || DB::table('task_comments')->where('task_id', $task->id)->exists()) {
                continue; // missing, or already seeded
            }

            foreach ($checklist as $i => [$item, $done]) {
                DB::table('task_checklist_items')->insert([
                    'task_id' => $task->id, 'title' => $item, 'is_done' => $done, 'position' => $i + 1,
                    'done_by' => $done ? $people['vikram'][0] : null, 'done_at' => $done ? now()->subDays(3) : null,
                    'created_at' => now()->subDays(10), 'updated_at' => now()->subDays(3),
                ]);
            }

            $isDone = (bool) $task->actual_due_date;
            $pct = $isDone ? 100 : ($progress ?? ($checklist ? (int) round(count(array_filter(array_column($checklist, 1))) / count($checklist) * 100) : 0));
            DB::table('tasks')->where('id', $task->id)->update(['client_visible' => $client, 'vendor_visible' => $vendor, 'progress' => $pct]);

            $created = \Carbon\Carbon::parse($task->created_at);
            DB::table('task_activities')->insert([
                ['task_id' => $task->id, 'user_id' => $admin, 'type' => 'created', 'summary' => 'created this task', 'is_internal' => false, 'meta' => null, 'created_at' => $created],
            ]);
            if ($client || $vendor) {
                DB::table('task_activities')->insert([
                    'task_id' => $task->id, 'user_id' => $admin, 'type' => 'visibility', 'is_internal' => true, 'meta' => null,
                    'summary' => 'shared this task with the ' . implode(' and ', array_keys(array_filter(['client' => $client, 'vendors' => $vendor]))),
                    'created_at' => $created->copy()->addHour(),
                ]);
            }
            if ($pct) {
                DB::table('task_activities')->insert([
                    'task_id' => $task->id, 'user_id' => $people['vikram'][0], 'type' => 'progress', 'summary' => 'updated progress to ' . $pct . '%',
                    'is_internal' => false, 'meta' => null, 'created_at' => now()->subHours(18),
                ]);
            }

            foreach ($messages as [$who, $hoursAgo, $body, $internal]) {
                [$userId, $type] = $people[$who];
                $at = now()->subHours($hoursAgo);
                DB::table('task_comments')->insert([
                    'task_id' => $task->id, 'user_id' => $userId, 'user_type' => $type, 'body' => $body,
                    'is_internal' => $internal, 'created_at' => $at, 'updated_at' => $at,
                ]);
            }
        }

        $this->command?->info('Demo task conversations added.');
    }
}
