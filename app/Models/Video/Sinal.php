<?php

namespace App\Models\Video;

use Illuminate\Database\Eloquent\Model;

class Sinal extends Model
{
    protected $table = 'video_sinais';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}
