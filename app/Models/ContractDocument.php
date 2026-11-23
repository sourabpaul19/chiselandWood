<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractDocument extends Model
{
    protected $fillable = ['contract_id', 'type', 'title', 'path', 'original_name', 'size', 'uploaded_by'];

    public function contract() { return $this->belongsTo(Contract::class); }
    public function uploader() { return $this->belongsTo(User::class, 'uploaded_by'); }
}
