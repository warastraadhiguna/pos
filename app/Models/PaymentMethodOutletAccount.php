<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Akun penampung metode bayar khusus satu cabang (menimpa akun default). */
#[Fillable(['payment_method_id', 'outlet_id', 'cash_account_code'])]
class PaymentMethodOutletAccount extends Model {}
