<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Video tutorial internal admin (berkas di storage/app/public/tutorials).
 */
class Tutorial extends Model
{
    protected $fillable = [
        'title', 'note', 'video_path', 'size_kb',
    ];

    /** URL publik video (dengan ?v= pembaruan bila ada). */
    public function url(): string
    {
        return '/storage/'.$this->video_path;
    }
}
