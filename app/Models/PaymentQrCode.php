<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentQrCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'provider_name',
        'account_name',
        'account_number',
        'instructions',
        'qr_image_path',
        'qr_original_name',
        'qr_mime_type',
        'qr_size',
        'is_enabled',
        'display_order',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'display_order' => 'integer',
            'qr_size' => 'integer',
        ];
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('is_enabled', true)
            ->orderBy('display_order')
            ->orderBy('id');
    }

    public function submissions()
    {
        return $this->hasMany(CreditPaymentSubmission::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
