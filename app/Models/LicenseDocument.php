<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One photo (or PDF) a teacher sent for the license check, kept in the database like the other photos (Render has no
 * lasting disk). Only the Administrator can open it (LicenseController::document), and it is deleted
 * config('plans.license_photo_days') days after the decision (TeacherLicenseService::prune).
 */
class LicenseDocument extends Model
{
    public $timestamps = false;

    public const KINDS = ['id' => 'PRC ID, front', 'selfie' => 'Photo holding the ID', 'school' => 'School ID or certificate'];

    public const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    protected $fillable = ['teacher_id', 'kind', 'mime', 'bytes', 'data', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function teacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
