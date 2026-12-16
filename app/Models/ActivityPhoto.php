<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A teacher's own picture for one activity, as base64 text. It is written only by App\Services\ActivityPhotos and shown only by
 * App\Http\Controllers\ActivityPhotoController, which checks who is asking; there is no public address for it.
 */
class ActivityPhoto extends Model
{
    public $timestamps = false;

    protected $fillable = ['activity_id', 'mime', 'data', 'updated_at'];

    protected function casts(): array
    {
        return ['updated_at' => 'datetime'];
    }
}
