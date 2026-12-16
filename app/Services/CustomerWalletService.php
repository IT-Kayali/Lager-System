<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerWalletTransaction;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CustomerWalletService
{
    public function balance(Customer $customer): float
    {
        return (float) CustomerWalletTransaction::query()
            ->where('customer_id', $customer->id)
            ->sum('amount');
    }

    public function record(
        Customer $customer,
        string $type,
        float $amount,
        string $note,
        ?User $user = null,
        ?Offer $offer = null
    ): CustomerWalletTransaction {
        return DB::transaction(function () use ($customer, $type, $amount, $note, $user, $offer) {
            Customer::query()
                ->whereKey($customer->id)
                ->lockForUpdate()
                ->first();

            $balanceAfter = $this->balance($customer) + $amount;

            return CustomerWalletTransaction::create([
                'customer_id' => $customer->id,
                'offer_id' => $offer?->id,
                'user_id' => $user?->id,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $balanceAfter,
                'note' => $note,
            ]);
        });
    }

    public function recordManualCredit(Customer $customer, float $amount, string $note, User $user): CustomerWalletTransaction
    {
        return $this->record(
            $customer,
            CustomerWalletTransaction::TYPE_MANUAL_CREDIT,
            abs($amount),
            $note,
            $user
        );
    }

    public function recordManualDebit(Customer $customer, float $amount, string $note, User $user): CustomerWalletTransaction
    {
        return $this->record(
            $customer,
            CustomerWalletTransaction::TYPE_MANUAL_DEBIT,
            -abs($amount),
            $note,
            $user
        );
    }
}
