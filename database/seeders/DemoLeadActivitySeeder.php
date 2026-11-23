<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo lead details + activity history so the lead pages show a realistic sales trail.
 * Run: php artisan db:seed --class=DemoLeadActivitySeeder   (safe to re-run)
 */
class DemoLeadActivitySeeder extends Seeder
{
    public function run(): void
    {
        $stage = fn ($name) => DB::table('lead_statuses')->where('name', $name)->value('id');
        $staffUser = fn ($email) => DB::table('users')->where('email', $email)->value('id');
        $arjun = $staffUser('arjun.bose@example.com');
        $ananya = $staffUser('ananya.sen@example.com');
        $admin = DB::table('users')->where('role', 'admin')->value('id');

        // name => [details, stage, priority, activities [type, hours ago, body, outcome, who]]
        $leads = [
            'Ritwik Mitra' => [['company_name' => null, 'city' => 'Kolkata', 'state' => 'WB', 'pincode' => '700029', 'address' => 'Hindustan Park',
                'property_type' => 'Apartment', 'area_sqft' => 1450, 'requirements' => "3BHK full interior - modular kitchen, 3 wardrobes, TV unit, false ceiling in living room.\nPrefers warm wood tones.",
                'expected_start_date' => now()->addMonth()->startOfMonth()], 'Quotation Sent', 'hot', [
                ['call', 400, 'Saw our Ballygunge reel. 3BHK, possession next month. Wants a site visit this weekend.', 'Connected', $ananya],
                ['site_visit', 330, 'Measured all rooms. Kitchen is L-shaped, 10x8. Client wants tall unit + appliance garage.', 'Measurements taken', $ananya],
                ['quotation', 180, 'Sent quotation Q-2611 for ₹11.8L (kitchen 3.2L, wardrobes 4.1L, rest 4.5L).', 'Quotation sent', $ananya],
                ['call', 30, 'Client comparing with one other designer. Asked if we can do 10% off on wardrobes.', 'Asked for discount', $ananya],
            ]],
            'Sunita Jha' => [['company_name' => 'Sunita Boutique', 'city' => 'Kolkata', 'state' => 'WB', 'pincode' => '700016', 'address' => 'Park Street',
                'property_type' => 'Shop / Showroom', 'area_sqft' => 900, 'requirements' => 'Boutique fit-out: display racks, trial rooms, cash counter, lighting.'], 'Negotiation', 'hot', [
                ['meeting', 260, 'Met at the shop with her partner. Liked the moodboard. Budget firm at ₹22L.', 'Positive', $arjun],
                ['quotation', 150, 'Revised quote ₹23.4L with LED profile lighting.', 'Revised quotation sent', $arjun],
                ['whatsapp', 20, 'Shared 3 reference photos of trial rooms she likes.', 'Replied', $arjun],
            ]],
            'Debjani Saha' => [['city' => 'New Town', 'state' => 'WB', 'pincode' => '700156', 'property_type' => 'Apartment', 'area_sqft' => 980,
                'requirements' => '2BHK makeover - living + master bedroom.'], 'Contacted', 'warm', [
                ['call', 70, 'Interested, wants rough budget first. Sending past project photos on WhatsApp.', 'Connected', $arjun],
                ['whatsapp', 68, 'Sent 6 project photos and our process PDF.', 'Sent details', $arjun],
            ]],
            'Kunal Shah' => [['company_name' => 'WorkNest Co-working', 'city' => 'Kolkata', 'state' => 'WB', 'property_type' => 'Office', 'area_sqft' => 4200,
                'requirements' => 'Co-working space for 60 seats, 2 meeting rooms, cafe corner.'], 'Site Visit', 'hot', [
                ['call', 48, 'Decision maker is Kunal. Site visit fixed for Monday 11 AM.', 'Connected', $ananya],
            ]],
            'Farhan Qureshi' => [['company_name' => 'Qureshi Kitchen', 'city' => 'Kolkata', 'state' => 'WB', 'property_type' => 'Restaurant / Cafe', 'area_sqft' => 1800,
                'requirements' => 'Restaurant fit-out, 60 covers, open kitchen. Needs 3D renders before deciding.'], 'Contacted', 'warm', [
                ['email', 120, 'Sent our restaurant portfolio and render pricing.', 'Shared brochure', $ananya],
                ['call', 26, 'No answer. Will try again Thursday.', 'No answer', $ananya],
            ]],
            'Tanmoy Halder' => [['city' => 'Howrah', 'state' => 'WB', 'property_type' => 'Independent House', 'requirements' => 'Kitchen + bathroom renovation.'], 'Lost', 'cold', [
                ['call', 1700, 'Budget ₹3L for both kitchen and bathroom - explained realistic range.', 'Connected', $arjun],
            ], 'Budget too low'],
            'Shreya Pal' => [['city' => 'Salt Lake', 'state' => 'WB', 'property_type' => 'Apartment', 'requirements' => 'Living room + dining refresh.'], 'Lost', 'cold', [
                ['call', 1080, 'Moving the project to next year due to a job change.', 'Call back later', $ananya],
            ], 'Project postponed'],
        ];

        foreach ($leads as $name => $row) {
            [$details, $stageName, $priority, $acts] = $row;
            $lostReason = $row[4] ?? null;
            $lead = DB::table('leads')->where('name', $name)->first();
            if (!$lead || DB::table('lead_activities')->where('lead_id', $lead->id)->whereIn('type', ['call', 'meeting', 'site_visit', 'email', 'whatsapp', 'quotation'])->exists()) {
                continue;
            }

            DB::table('leads')->where('id', $lead->id)->update($details + [
                'lead_status_id' => $stage($stageName) ?? $lead->lead_status_id,
                'priority' => $priority, 'lost_reason' => $lostReason,
                'last_contacted_at' => now()->subHours(min(array_column($acts, 1))),
            ]);

            DB::table('lead_activities')->insert(['lead_id' => $lead->id, 'user_id' => $admin, 'type' => 'created', 'body' => null, 'outcome' => null,
                'meta' => null, 'created_at' => \Carbon\Carbon::parse($lead->created_at)]);
            foreach ($acts as [$type, $hours, $body, $outcome, $who]) {
                DB::table('lead_activities')->insert(['lead_id' => $lead->id, 'user_id' => $who, 'type' => $type, 'body' => $body,
                    'outcome' => $outcome, 'meta' => null, 'created_at' => now()->subHours($hours)]);
            }
            if ($lostReason) {
                DB::table('lead_activities')->insert(['lead_id' => $lead->id, 'user_id' => $who, 'type' => 'stage', 'body' => 'Reason: ' . $lostReason,
                    'outcome' => 'Contacted → Lost', 'meta' => null, 'created_at' => now()->subHours(min(array_column($acts, 1)) - 2)]);
            }
        }

        // Converted demo leads: link them to the client records they became.
        foreach (['Meera Iyer' => 'sanjay.ghosh@example.com', 'Gaurav Malhotra' => 'priya.agarwal@example.com'] as $leadName => $clientEmail) {
            $lead = DB::table('leads')->where('name', $leadName)->first();
            $client = DB::table('clients as c')->join('users as u', 'u.id', '=', 'c.user_id')->where('u.email', $clientEmail)->first(['c.id', 'c.client_id', 'c.created_at']);
            if ($lead && $client && !$lead->converted_at) {
                DB::table('leads')->where('id', $lead->id)->update([
                    'converted_type' => 'client', 'converted_id' => $client->id, 'converted_at' => $client->created_at, 'converted_by' => $admin,
                    'priority' => 'hot', 'follow_up_date' => null,
                ]);
                DB::table('lead_activities')->insert(['lead_id' => $lead->id, 'user_id' => $admin, 'type' => 'converted', 'body' => null,
                    'outcome' => 'Converted to client ' . $client->client_id, 'meta' => null, 'created_at' => $client->created_at]);
            }
        }

        $this->command?->info('Demo lead history added.');
    }
}
