<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class Partner extends Model
{
    protected $fillable = ['name', 'phone', 'email', 'address', 'notes', 'active', 'profit_percentage'];

    protected $casts = ['active' => 'boolean', 'profit_percentage' => 'decimal:2'];

    public function capitalTransactions()
    {
        return $this->hasMany(PartnerCapitalTransaction::class);
    }

    public function profitTransactions()
    {
        return $this->hasMany(PartnerProfitTransaction::class);
    }

    public function capitalTotals(): array
    {
        $rows = $this->capitalTransactions;
        $investments = Money::sum($rows->where('type', 'INVESTMENT')->pluck('amount'));
        $withdrawals = Money::sum($rows->where('type', 'WITHDRAWAL')->pluck('amount'));

        return ['investments' => $investments, 'withdrawals' => $withdrawals, 'balance' => Money::sub($investments, $withdrawals)];
    }

    public function profitTotals(): array
    {
        $rows = $this->profitTransactions;
        $allocated = Money::sum($rows->where('type', 'ALLOCATION')->pluck('amount'));
        $paid = Money::sum($rows->where('type', 'PAYOUT')->pluck('amount'));

        return ['allocated' => $allocated, 'paid' => $paid, 'balance' => Money::sub($allocated, $paid)];
    }
}
