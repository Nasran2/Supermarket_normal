<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerProfitTransaction extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['transaction_date' => 'date', 'amount' => 'decimal:2', 'percentage' => 'decimal:2'];

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    public function batch()
    {
        return $this->belongsTo(PartnerProfitBatch::class, 'partner_profit_batch_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
