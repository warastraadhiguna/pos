<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Harga produk di satu kanal penjualan (sama untuk semua cabang). */
#[Fillable(['product_id', 'sales_channel_id', 'price'])]
class ProductChannelPrice extends Model
{
    protected function casts(): array
    {
        return ['price' => 'decimal:4'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function salesChannel(): BelongsTo
    {
        return $this->belongsTo(SalesChannel::class);
    }
}
