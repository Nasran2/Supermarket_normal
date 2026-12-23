<?php

namespace App\Models;

use App\Services\PartnerProfitService;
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
        $totals = app(PartnerProfitService::class)->cumulative(today()->toDateString())['accounts'][$this->id];

        return array_intersect_key($totals, array_flip(['allocated', 'paid', 'balance']));
    }
}
