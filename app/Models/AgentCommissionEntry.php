<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class AgentCommissionEntry extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['entry_date' => 'date', 'amount' => 'decimal:2'];

    protected function entryDate(): Attribute
    {
        return Attribute::make(set: fn ($value) => Carbon::parse($value)->toDateString());
    }

    public function commission()
    {
        return $this->belongsTo(AgentSaleCommission::class, 'agent_sale_commission_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
