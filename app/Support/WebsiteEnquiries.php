<?php

namespace App\Support;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Leads that came from the public website forms (source "Website"), as the website admin lists them. */
class WebsiteEnquiries
{
    public static function sourceId(): ?int
    {
        return DB::table('lead_sources')->where('name', 'Website')->value('id');
    }

    public static function query(): Builder
    {
        return Lead::query()->where('lead_source_id', self::sourceId() ?? 0)
            ->leftJoin('lead_statuses as ls', 'ls.id', '=', 'leads.lead_status_id')
            ->select('leads.*', 'ls.name as status_name');
    }

    /** The form name recorded in the lead notes ("Website form: Contact form · page …"). */
    public static function formOf(?string $notes): string
    {
        return preg_match('/Website form:\s*([^·]+)/u', (string) $notes, $m) ? trim($m[1]) : 'Website';
    }

    /** The page the visitor sent the form from. */
    public static function pageOf(?string $notes): ?string
    {
        return preg_match('/· page\s+(\S+)/u', (string) $notes, $m) ? $m[1] : null;
    }

    public static function forms(): array
    {
        return array_values(array_map(fn ($f) => $f[0], Website::FORMS));
    }
}
