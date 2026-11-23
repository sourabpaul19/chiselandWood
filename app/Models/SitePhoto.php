<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SitePhoto extends Model
{
    protected $fillable = ['photoable_type', 'photoable_id', 'path', 'caption', 'uploaded_by'];
    public function photoable() { return $this->morphTo(); }
    public function uploader() { return $this->belongsTo(User::class, 'uploaded_by'); }
}
