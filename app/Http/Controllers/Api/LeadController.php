<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class LeadController extends Controller
{
    public function storeFromCf7(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'form_id' => ['required', 'integer'],
            'lead_type' => ['required', 'string', 'max:100'],

            'name' => ['required', 'string', 'max:255'],

            'contact_details' => ['required', 'string', 'max:255'],

            'lead_source_id' => ['required', 'integer', 'exists:lead_sources,id'],

            'inquiry_date' => ['nullable', 'date'],

            'budget_expectation' => ['nullable', 'string', 'max:255'],

            'project_type_id' => ['required', 'integer', 'exists:project_types,id'],

            'lead_status_id' => ['required', 'integer', 'exists:lead_statuses,id'],

            'notes' => ['nullable', 'string'],

            'follow_up_date' => ['nullable', 'date'],

            'wp_submission_id' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Optional duplicate protection
        |--------------------------------------------------------------------------
        */

        if ($request->filled('wp_submission_id')) {
            $existingLead = Lead::where('notes', 'LIKE', '%CF7 Submission ID: ' . $request->wp_submission_id . '%')
                ->first();

            if ($existingLead) {
                return response()->json([
                    'success' => true,
                    'message' => 'Lead already exists.',
                    'lead_id' => $existingLead->lead_id,
                    'duplicate' => true,
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Generate unique Lead ID
        |--------------------------------------------------------------------------
        */

        do {
            $leadId = 'LD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        } while (Lead::where('lead_id', $leadId)->exists());

        /*
        |--------------------------------------------------------------------------
        | Create Lead
        |--------------------------------------------------------------------------
        */

        $notes = $request->notes;

        if ($request->filled('wp_submission_id')) {
            $notes = trim(
                ($notes ? $notes . "\n\n" : '') .
                'CF7 Submission ID: ' . $request->wp_submission_id
            );
        }

        $lead = Lead::create([
            'lead_id' => $leadId,

            'name' => $request->name,

            'contact_details' => $request->contact_details,

            'lead_type' => $request->lead_type,

            'lead_source_id' => $request->lead_source_id,

            'inquiry_date' => $request->inquiry_date ?? now()->toDateString(),

            'budget_expectation' => $request->budget_expectation,

            'project_type_id' => $request->project_type_id,

            'lead_status_id' => $request->lead_status_id,

            'notes' => $notes,

            'follow_up_date' => $request->follow_up_date,

            'staff_id' => null,

            'status' => 'active',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lead created successfully.',
            'lead_id' => $lead->lead_id,
            'id' => $lead->id,
        ], 201);
    }
}