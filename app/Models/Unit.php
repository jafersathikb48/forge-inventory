<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'symbol',
        'allow_decimal',
    ];

    protected $casts = [
        'allow_decimal' => 'boolean',
    ];

    /**
     * Whether a quantity has no fractional part (to 3 decimal places).
     */
    public static function isWhole(float $qty): bool
    {
        return abs(round($qty, 3) - round($qty)) < 0.0005;
    }

    /**
     * Whether a quantity is valid for this unit.
     */
    public function accepts(float $qty): bool
    {
        return $this->allow_decimal || self::isWhole($qty);
    }

    public function materials()
    {
        return $this->hasMany(Material::class);
    }
}
