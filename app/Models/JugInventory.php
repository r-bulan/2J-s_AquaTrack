<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JugInventory extends Model
{
    use HasFactory;

    protected $fillable = [
        'total_owned_jugs',
        'damaged_jugs',
        'missing_jugs',
        'last_reconciled_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_owned_jugs' => 'integer',
            'damaged_jugs' => 'integer',
            'missing_jugs' => 'integer',
            'last_reconciled_at' => 'datetime',
        ];
    }

    public function movements()
    {
        return $this->hasMany(JugInventoryMovement::class)
            ->orderBy('movement_date', 'desc')
            ->orderBy('id', 'desc');
    }
}
