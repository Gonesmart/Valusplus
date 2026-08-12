<?php

namespace App\Models;

use App\Enums\InventoryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One account record (MASTER §8-10). The secret fields are cast 'encrypted', so
 * they are ciphertext at rest and only decrypt in-process. NOTHING here decides
 * who may read them, the controller authorises every reveal (purchaser of a
 * completed order only). Never serialise this model to a public surface, search
 * result, log, or another vendor.
 */
#[Fillable([
    'product_id', 'status', 'username', 'email', 'account_link',
    'password', 'email_password', 'auth_key', 'credentials_blob', 'order_id',
    'reserved_at', 'sold_at', 'rights_attested',
])]
class MarketplaceInventory extends Model
{
    protected $table = 'marketplace_inventory';

    /**
     * Secrets are hidden from array/JSON serialisation as a defence-in-depth
     * belt: even an accidental ->toArray() / resource never emits them. The
     * authorised reveal reads the attributes explicitly instead.
     *
     * @var list<string>
     */
    protected $hidden = ['password', 'email_password', 'auth_key', 'credentials_blob'];

    protected function casts(): array
    {
        return [
            'status' => InventoryStatus::class,
            'password' => 'encrypted',
            'email_password' => 'encrypted',
            'auth_key' => 'encrypted',
            'credentials_blob' => 'encrypted',
            'reserved_at' => 'datetime',
            'sold_at' => 'datetime',
            'rights_attested' => 'boolean',
        ];
    }

    /** @return BelongsTo<MarketplaceProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(MarketplaceProduct::class, 'product_id');
    }

    /**
     * The credential set, decrypted, for an AUTHORISED reveal only. Callers must
     * have already verified the requester purchased this item on a completed
     * order. Omits empty fields.
     *
     * @return array<string, string>
     */
    public function revealCredentials(): array
    {
        return array_filter([
            'Username' => $this->username,
            'Password' => $this->password,
            'Email' => $this->email,
            'Email password' => $this->email_password,
            'Auth key' => $this->auth_key,
            'Account link' => $this->account_link,
            // Wholesale-delivered credential string, shown verbatim as one block.
            'Account details' => $this->credentials_blob,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
