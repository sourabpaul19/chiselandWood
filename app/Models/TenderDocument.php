<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenderDocument extends Model
{
    protected $fillable = ['tender_id', 'type', 'title', 'path', 'original_name', 'size', 'uploaded_by'];

    public function tender() { return $this->belongsTo(Tender::class); }
    public function uploader() { return $this->belongsTo(User::class, 'uploaded_by'); }
}
