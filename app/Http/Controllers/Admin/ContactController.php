<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientSite;
use App\Models\Contact;
use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Contacts / decision makers (clients and leads) and client site addresses. */
class ContactController extends Controller
{
    public function storeForClient(Request $request, Client $client)
    {
        $this->save($request, $client);

        return back()->with('success', 'Person added to ' . ($client->company_name ?: 'the client') . '.');
    }

    public function storeForLead(Request $request, Lead $lead)
    {
        $this->save($request, $lead);

        return back()->with('success', 'Person added to the lead.');
    }

    public function update(Request $request, Contact $contact)
    {
        $this->authorizeContact($contact);
        $this->save($request, $contact->contactable, $contact);

        return back()->with('success', $contact->name . ' updated.');
    }

    public function destroy(Contact $contact)
    {
        $this->authorizeContact($contact);
        Lead::where('decision_maker_id', $contact->id)->update(['decision_maker_id' => null]);
        $contact->delete();

        return back()->with('success', 'Person removed.');
    }

    private function save(Request $request, $owner, ?Contact $contact = null): Contact
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'designation' => 'nullable|string|max:100',
            'decision_role' => ['nullable', Rule::in(Contact::DECISION_ROLES)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'email' => 'nullable|email|max:255',
            'influence' => 'nullable|in:high,medium,low',
            'notes' => 'nullable|string|max:500',
        ], ['phone.regex' => 'Enter a valid phone number.']);
        $data['is_decision_maker'] = $request->boolean('is_decision_maker') || $request->boolean('key_dm');
        $data['is_primary'] = $request->boolean('is_primary');

        return DB::transaction(function () use ($owner, $contact, $data, $request) {
            if ($data['is_primary']) {
                $owner->contacts()->when($contact, fn ($q) => $q->where('id', '!=', $contact->id))->update(['is_primary' => false]);
            }
            $contact ? $contact->update($data) : ($contact = $owner->contacts()->create($data));

            if ($owner instanceof Lead) {
                if ($request->boolean('key_dm')) {
                    $owner->update(['decision_maker_id' => $contact->id]);
                } elseif ($owner->decision_maker_id === $contact->id) {
                    $owner->update(['decision_maker_id' => null]);
                }
            }

            return $contact;
        });
    }

    /** Editing people needs edit rights on whatever they belong to. */
    private function authorizeContact(Contact $contact): void
    {
        $module = $contact->contactable instanceof Lead ? 'leads' : 'clients';
        abort_unless(auth()->user()->hasPermission("$module.edit"), 403);
    }

    /* ------------------------------ Client sites ------------------------------ */

    public function storeSite(Request $request, Client $client)
    {
        $client->sites()->create($this->siteData($request));

        return back()->with('success', 'Site address added.');
    }

    public function updateSite(Request $request, ClientSite $site)
    {
        $site->update($this->siteData($request));

        return back()->with('success', 'Site address updated.');
    }

    public function destroySite(ClientSite $site)
    {
        $site->delete();

        return back()->with('success', 'Site address removed.');
    }

    private function siteData(Request $request): array
    {
        return $request->validate([
            'label' => 'required|string|max:255',
            'address' => 'required|string|max:500',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:50',
            'pincode' => ['nullable', 'regex:/^[1-9][0-9]{5}$/'],
            'contact_name' => 'nullable|string|max:255',
            'contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
        ], ['pincode.regex' => 'Enter a valid 6-digit PIN code.', 'contact_phone.regex' => 'Enter a valid phone number.']);
    }
}
