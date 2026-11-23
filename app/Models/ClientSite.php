<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class ClientSite extends Model
{
    use Auditable;

    protected $fillable = ['client_id', 'label', 'address', 'city', 'state', 'pincode', 'contact_name', 'contact_phone'];

    public function client() { return $this->belongsTo(Client::class); }

    public function fullAddress(): string
    {
        return collect([$this->address, $this->city, $this->state, $this->pincode])->filter()->implode(', ');
    }
}
