<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerCapitalTransaction extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['transaction_date' => 'date', 'amount' => 'decimal:2'];

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
