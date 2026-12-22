<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A member in the partner program: their application, their code (in their share link), the
 * commissions they earn and the payouts sent to their bank account. The IBAN is stored encrypted; staff see its
 * last four digits unless they reveal it (recorded in the audit log).
 */
#[Fillable(['user_id', 'status', 'code', 'full_name', 'phone', 'channels', 'plan', 'payout_method', 'bank_name', 'account_holder', 'iban', 'iban_last4', 'payout_phone', 'payout_requested_at', 'terms_accepted_at', 'decided_at', 'decided_by', 'staff_note'])]
class Partner extends Model
{
    public const STATUSES = ['pending', 'approved', 'rejected', 'suspended'];

    /** Wallets paid to a mobile number. Add your market's wallets here and in lang partners.methods. */
    public const WALLETS = ['wallet', 'stcpay', 'urpay', 'alinmapay', 'barq', 'mobilypay', 'tiqmo', 'friendipay'];

    /** Banks paid to an IBAN. Add your market's banks here and in lang partners.methods. */
    public const BANKS = ['bank', 'alrajhi', 'snb', 'riyad', 'alinma', 'albilad', 'sab', 'anb', 'bsf', 'aljazira'];

    protected $hidden = ['iban', 'payout_phone'];

    /** A share-link code as people type it: upper case, letters, digits, - and _ only. */
    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $code) ?? '');
    }

    protected function casts(): array
    {
        return ['iban' => 'encrypted', 'payout_phone' => 'encrypted', 'payout_requested_at' => 'datetime', 'terms_accepted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PartnerCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(PartnerCommission::class);
    }

    /** @return HasMany<PartnerPayout, $this> */
    public function payouts(): HasMany
    {
        return $this->hasMany(PartnerPayout::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function usesWallet(): bool
    {
        return in_array($this->payout_method, self::WALLETS, true);
    }

    /** Where to send money: a wallet with its number, or a bank with its IBAN, and the holder's name. */
    public function hasBankDetails(): bool
    {
        return filled($this->payout_method) && filled($this->account_holder) && ($this->usesWallet() ? filled($this->payout_phone) : filled($this->iban));
    }

    /**
     * Amounts per currency: still in the refund window, ready to pay, and paid.
     *
     * @return array{pending: array<string, float>, available: array<string, float>, paid: array<string, float>}
     */
    public function balances(): array
    {
        $rows = $this->commissions()->whereIn('status', ['earned', 'paid'])->get(['amount', 'currency', 'status', 'available_at']);
        $sum = fn ($items) => $items->groupBy('currency')->map(fn ($group) => round((float) $group->sum('amount'), 2))->all();

        return [
            'pending' => $sum($rows->where('status', 'earned')->filter(fn ($row) => $row->available_at->isFuture())),
            'available' => $sum($rows->where('status', 'earned')->filter(fn ($row) => ! $row->available_at->isFuture())),
            'paid' => $sum($rows->where('status', 'paid')),
        ];
    }
}
