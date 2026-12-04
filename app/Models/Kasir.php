<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kasir extends Model
{
    protected $table = 'kasir';

    protected $fillable = ['user_id', 'name', 'email', 'status', 'image'];

    public function user()
    {
        return $this->belongsTo(Pengguna::class, 'user_id', 'user_id');
    }
}
