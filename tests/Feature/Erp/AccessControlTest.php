<?php

namespace Tests\Feature\Erp;

use App\Models\Document;
use App\Models\Partner;
use App\Models\RetailOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** People only reach their own records and the modules their role allows. */
class AccessControlTest extends TestCase
{
    public function test_roles_are_kept_out_of_modules_they_do_not_have(): void
    {
        $this->assertSame(302, $this->statusAs('pm@test.com', '/admin/retail'));       // no retail permission -> back to dashboard
        $this->assertSame(302, $this->statusAs('hr@test.com', '/admin/retail/orders'));
        $this->assertSame(302, $this->statusAs('ec@test.com', '/admin/api-tokens'));
        $this->assertSame(403, $this->statusAs('rohan.mukherjee@example.com', '/admin/dashboard'));
        $this->assertSame(403, $this->statusAs('rohan.mukherjee@example.com', '/partner/dashboard'));
        $this->assertSame(403, $this->statusAs('priya.architect@example.com', '/admin/retail'));
    }

    public function test_a_client_cannot_open_another_clients_invoice(): void
    {
        $rohan = DB::table('clients as c')->join('users as u', 'u.id', '=', 'c.user_id')->where('u.email', 'rohan.mukherjee@example.com')->value('c.id');
        $mine = DB::table('invoices')->where('client_id', $rohan)->where('is_final', 1)->value('id');
        $theirs = DB::table('invoices')->where('client_id', '!=', $rohan)->where('is_final', 1)->value('id');
        $this->assertSame(200, $this->statusAs('rohan.mukherjee@example.com', "/client/invoice/$mine/download"));
        $this->assertContains($this->statusAs('rohan.mukherjee@example.com', "/client/invoice/$theirs/download"), [403, 404]);
    }

    public function test_service_invoice_pdf_with_a_gst_series_number_downloads(): void
    {
        $rohan = DB::table('clients as c')->join('users as u', 'u.id', '=', 'c.user_id')->where('u.email', 'rohan.mukherjee@example.com')->value('c.id');
        $id = DB::table('service_invoices')->where('client_id', $rohan)->where('is_final', 1)->where('status', 'active')->where('invoice_no', 'like', '%/%')->value('id');
        if (!$id) {
            $this->markTestSkipped('No slash-numbered service invoice in the demo data');
        }
        $r = $this->as('rohan.mukherjee@example.com')->get("/client/service-invoice/$id/download");
        $r->assertOk();
        $this->assertStringNotContainsString('/', (string) $r->headers->get('content-disposition'));
    }

    public function test_dealers_only_see_their_own_invoices(): void
    {
        $sharma = Partner::where('firm', 'Sharma Home Decor')->first();
        $own = RetailOrder::withoutGlobalScope('company')->where('partner_id', $sharma->id)->whereNotNull('invoice_no')->value('id');
        $other = RetailOrder::withoutGlobalScope('company')->where(fn ($q) => $q->where('partner_id', '!=', $sharma->id)->orWhereNull('partner_id'))->whereNotNull('invoice_no')->value('id');
        $this->assertSame(200, $this->statusAs('sharma.decor@example.com', "/partner/orders/$own/invoice"));
        $this->assertSame(404, $this->statusAs('sharma.decor@example.com', "/partner/orders/$other/invoice"));
    }

    public function test_private_files_need_the_right_person(): void
    {
        $rohan = User::where('email', 'rohan.mukherjee@example.com')->first();
        $own = Document::where('user_id', $rohan->id)->whereNotNull('file_path')->value('file_path');
        $other = Document::where('user_id', '!=', $rohan->id)->whereNotNull('file_path')->value('file_path');

        $this->get('/files/' . $own)->assertRedirect('/login');                                   // not signed in
        $this->assertSame(200, $this->statusAs('rohan.mukherjee@example.com', '/files/' . $own));     // owner
        $this->assertSame(403, $this->statusAs('rohan.mukherjee@example.com', '/files/' . $other));   // someone else
        $this->assertSame(403, $this->statusAs('sales@test.com', '/files/' . $other));                // office, no documents permission
        $this->assertSame(200, $this->statusAs('admin@test.com', '/files/' . $other));
        $this->assertSame(404, $this->statusAs('admin@test.com', '/files/../../.env'));               // path traversal
    }

    public function test_sensitive_uploads_are_not_in_the_public_folder(): void
    {
        foreach (['documents', 'signed_documents', 'staff', 'clients', 'vendor', 'vendors', 'inventory-vendors', 'projects', 'comment-images'] as $dir) {
            $this->assertDirectoryDoesNotExist(storage_path('app/public/' . $dir), "storage/app/public/$dir is web-readable");
        }
        $this->assertDirectoryDoesNotExist(public_path('uploads/tasks'));
    }
}
