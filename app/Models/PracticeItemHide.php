<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A starter item a Teacher hid for their class. The item itself stays, for every other class. */
class PracticeItemHide extends Model
{
    protected $fillable = ['teacher_id', 'practice_item_id'];
}
