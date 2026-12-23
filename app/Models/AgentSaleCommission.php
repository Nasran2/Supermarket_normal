<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgentSaleCommission extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['commission_value' => 'decimal:2', 'bill_amount' => 'decimal:2', 'profit_amount' => 'decimal:2', 'base_amount' => 'decimal:2', 'amount' => 'decimal:2', 'allocated_at' => 'datetime'];

    public function agent()
    {
        return $this->belongsTo(Agent::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function entries()
    {
        return $this->hasMany(AgentCommissionEntry::class);
    }
}
