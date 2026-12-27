<?php

namespace App\Models\Recado;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Membro extends Model
{
    protected $table = 'recado_membros';

    protected $guarded = ['id'];

    protected $casts = ['silenciada' => 'boolean', 'administra' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
