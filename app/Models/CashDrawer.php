<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashDrawer extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'starting_cash',
        'expected_cash',
        'actual_cash',
        'difference',
        'status',
        'opened_at',
        'closed_at',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function getTreasuryAdjustments(): array
    {
        $tillAccount = \App\Services\TreasuryService::getTillAccount();
        if (!$tillAccount || !$this->opened_at) {
            return ['treasury_inflows' => 0.0, 'treasury_outflows' => 0.0];
        }

        $query = AccountTransaction::where('payment_account_id', $tillAccount->id)
            ->where('transaction_date', '>=', $this->opened_at)
            ->where(function ($q) {
                $q->whereNull('reference_type')
                  ->orWhereNotIn('reference_type', [
                      Sale::class,
                      LayawayPayment::class,
                      Expense::class,
                      Repair::class,
                      InvoicePayment::class,
                      self::class,
                  ]);
            })
            ->whereNotIn('category', ['Opening Balance', 'Opening Float', 'Audit Verification'])
            ->where(function ($q) {
                $q->whereNull('description')
                  ->orWhere(function ($dq) {
                      $dq->where('description', 'not like', 'Opening shift float for Shift #%')
                         ->where('description', 'not like', '%End-of-Shift Cash Drop to Safe%');
                  });
            });

        if ($this->closed_at) {
            $query->where('transaction_date', '<=', $this->closed_at);
        }

        $trxs = $query->get(['type', 'amount', 'category']);

        $inflows = (float) $trxs->whereIn('type', ['inflow', 'transfer_in'])->sum('amount');
        $outflows = (float) $trxs->whereIn('type', ['outflow', 'transfer_out'])->sum('amount');

        return [
            'treasury_inflows' => $inflows,
            'treasury_outflows' => $outflows,
        ];
    }

    public function calculateExpectedCash()
    {
        $cashSales = Sale::where('cash_drawer_id', $this->id)
            ->whereNull('repair_id')
            ->where('payment_method', 'Cash')
            ->whereIn('payment_status', ['Paid', 'Refunded'])
            ->sum('final_amount');
            
        $layawayCash = LayawayPayment::where('cash_drawer_id', $this->id)
            ->where('payment_method', 'Cash')
            ->sum('amount_paid');
            
        $cashIns = $this->expenses()->where('category', 'Cash In')->sum('amount');
        $operatingExpenses = $this->expenses()->whereNotIn('category', ['Refund', 'Refund (Past Shift)', 'Cash In'])->sum('amount');
        $refunds = $this->expenses()->whereIn('category', ['Refund', 'Refund (Past Shift)'])->sum('amount');
        
        $grossCashSales = $cashSales + $layawayCash;
        $netCashSales = $grossCashSales - $refunds;

        $treasury = $this->getTreasuryAdjustments();
        
        return $this->starting_cash + $netCashSales + $cashIns + $treasury['treasury_inflows'] - $operatingExpenses - $treasury['treasury_outflows'];
    }
}
