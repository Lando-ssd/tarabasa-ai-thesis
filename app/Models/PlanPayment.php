<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One payment for a teacher's plan (config/plans.php). Only the demo checkout exists: pretend money, nothing sent anywhere. */
class PlanPayment extends Model
{
    public $timestamps = false;

    protected $fillable = ['teacher_id', 'plan', 'amount', 'method', 'reference', 'period_start', 'period_end', 'created_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'period_start' => 'datetime', 'period_end' => 'datetime', 'created_at' => 'datetime'];
    }

    public function teacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
