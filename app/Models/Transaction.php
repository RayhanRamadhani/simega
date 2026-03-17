<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    public $fillable = [
        'user_id',
        'product_id',
        'price',
        'status',
        'snap_token',
    ];
    
    // Tambahkan relasi ke user
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    
    // Tambahkan relasi ke package
    public function package()
    {
        return $this->belongsTo(Package::class, 'product_id');
    }
}