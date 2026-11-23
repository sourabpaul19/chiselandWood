<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Experience-centre visitor (blueprint §61): walk-in -> requirement -> product selection -> quotation -> order -> payment -> delivery -> installation -> feedback. */
class WalkIn extends Model
{
    use BelongsToCompany, Auditable;

    public const STAGES = ['visited' => 'Walked in', 'requirement' => 'Requirement noted', 'selection' => 'Products selected', 'quotation' => 'Quotation given', 'order' => 'Ordered',
        'payment' => 'Paid', 'delivery' => 'Delivered', 'installation' => 'Installed', 'feedback' => 'Feedback received', 'lost' => 'Lost'];
    public const SOURCES = ['walk_in' => 'Walk-in', 'referral' => 'Customer referral', 'architect' => 'Architect', 'dealer' => 'Dealer', 'online' => 'Website / social', 'repeat' => 'Repeat customer'];

    protected $fillable = ['company_id', 'visit_no', 'visit_date', 'name', 'phone', 'email', 'city', 'source', 'referral_name', 'partner_id', 'salesperson_id', 'categories', 'budget',
        'requirement', 'stage', 'lost_reason', 'next_follow_up', 'feedback_rating', 'feedback_comment', 'retail_order_id', 'created_by'];

    protected $casts = ['visit_date' => 'date', 'next_follow_up' => 'date', 'categories' => 'array'];

    public function partner() { return $this->belongsTo(Partner::class); }
    public function salesperson() { return $this->belongsTo(User::class, 'salesperson_id'); }
    public function order() { return $this->belongsTo(RetailOrder::class, 'retail_order_id'); }

    public function stageIndex(): int { return array_search($this->stage, array_keys(self::STAGES), true); }
    public function converted(): bool { return $this->stageIndex() >= 4 && $this->stage !== 'lost'; }

    protected static function booted()
    {
        static::creating(function (WalkIn $w) {
            $w->visit_no ??= next_doc_no('walk_ins', 'visit_no', 'WIN-');
            $w->created_by ??= auth()->id();
        });
    }
}
