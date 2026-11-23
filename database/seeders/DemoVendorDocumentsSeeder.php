<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo documents addressed to project vendors (work orders, agreements, specs).
 * Only uses vendors that are actually assigned to each project.
 *
 * Run on its own:  php artisan db:seed --class=DemoVendorDocumentsSeeder
 * Safe to re-run: documents with the same title for the same vendor are skipped.
 */
class DemoVendorDocumentsSeeder extends Seeder
{
    public function run(): void
    {
        // [project name, vendor company (users.name), title, signed?, days ago]
        $docs = [
            ['Mukherjee 3BHK Interior', 'Kolkata Woodcraft Works', 'Work Order - Wardrobe & TV Unit Carpentry', true, 92],
            ['Mukherjee 3BHK Interior', 'Ray Electricals', 'Work Order - Electrical Rewiring & Lighting', true, 88],
            ['Mukherjee 3BHK Interior', 'ColorCraft Painters', 'Work Order - Painting & Polish', false, 6],
            ['Agarwal Enterprises Office Fit-out', 'Kolkata Woodcraft Works', 'Vendor Agreement - Workstations (42 seats)', true, 62],
            ['Agarwal Enterprises Office Fit-out', 'SkyLine Ceilings', 'Work Order - Gypsum False Ceiling', false, 20],
            ['Agarwal Enterprises Office Fit-out', 'Ray Electricals', 'Material Specification - Office Lighting', false, 3],
            ['Ghosh Modular Kitchen', 'Das Plumbing Services', 'Work Order - Kitchen Sink & Plumbing', true, 150],
            ['Kapoor Cafe Interiors', 'Bhubaneswar Fabricators', 'Quotation Request - Cafe Furniture Fabrication', false, 9],
            ['Banerjee Villa Renovation', 'Das Plumbing Services', 'Site Safety Undertaking', false, 70],
        ];

        foreach ($docs as [$projectName, $vendorName, $title, $signed, $ago]) {
            $project = DB::table('projects')->where('name', $projectName)->first();
            $vendor  = DB::table('vendors')->join('users', 'users.id', '=', 'vendors.user_id')
                ->where('users.name', $vendorName)->select('vendors.id', 'vendors.user_id')->first();

            if (!$project || !$vendor) {
                continue;
            }

            // Make sure the vendor is assigned to the project (documents only go to assigned vendors).
            $assigned = DB::table('project_vendor')->where(['project_id' => $project->id, 'vendor_id' => $vendor->id])->exists();
            if (!$assigned) {
                DB::table('project_vendor')->insert(['project_id' => $project->id, 'vendor_id' => $vendor->id]);
            }

            if (DB::table('documents')->where(['user_id' => $vendor->user_id, 'title' => $title])->exists()) {
                continue;
            }

            $slug = Str::slug($title);
            $path = "documents/demo-vendor-{$slug}.pdf";
            Storage::disk('public')->put($path, DemoDataSeeder::pdf("{$title} - {$vendorName}"));

            $signedPath = null;
            if ($signed) {
                $signedPath = "documents/signed/demo-vendor-{$slug}-signed.pdf";
                Storage::disk('public')->put($signedPath, DemoDataSeeder::pdf("{$title} - signed by {$vendorName}"));
            }

            $created = now()->subDays($ago)->setTime(11, 0);
            DB::table('documents')->insert([
                'project_id'       => $project->id,
                'user_id'          => $vendor->user_id,
                'title'            => $title,
                'file_path'        => $path,
                'is_signed'        => $signed,
                'signed_file_path' => $signedPath,
                'created_at'       => $created,
                'updated_at'       => $signed ? $created->copy()->addDays(2) : $created,
            ]);
        }
    }
}
