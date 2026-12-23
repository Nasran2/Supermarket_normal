<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Agent extends Model
{
    protected $fillable = ['name', 'phone', 'email', 'address', 'notes', 'active', 'commission_type', 'commission_value', 'commission_basis'];

    protected $attributes = ['active' => true, 'commission_type' => 'PERCENT', 'commission_value' => '0.00', 'commission_basis' => 'BILL'];

    protected $casts = ['active' => 'boolean', 'commission_value' => 'decimal:2'];

    public function commissions()
    {
        return $this->hasMany(AgentSaleCommission::class);
    }

    public function payments()
    {
        return $this->hasMany(AgentPayment::class);
    }

    public function sales()
    {
        return $this->belongsToMany(Sale::class, 'agent_sale_commissions');
    }
}
