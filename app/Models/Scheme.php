<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Scheme extends Model
{
    protected $fillable = ['name', 'partner_type', 'starts_on', 'ends_on', 'target_value', 'bonus_pct', 'description', 'is_active'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];

    /** Partner's purchases (dealer) or referred sales (architect) in the scheme period, before GST. */
    public function achieved(Partner $p): float
    {
        $orders = RetailOrder::where('partner_id', $p->id)->whereIn('status', RetailOrder::INVOICED)
            ->whereBetween('invoice_date', [$this->starts_on->toDateString(), $this->ends_on->toDateString()]);

        // goods sent back do not count towards the target
        return round((float) (clone $orders)->sum('taxable_amount') - (float) RetailReturn::whereIn('retail_order_id', (clone $orders)->select('id'))->sum('taxable'), 2);
    }
}
