<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerProfitBatch extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['period_start' => 'date', 'period_end' => 'date', 'transaction_date' => 'date', 'amount' => 'decimal:2'];

    public function transactions()
    {
        return $this->hasMany(PartnerProfitTransaction::class);
    }
}
