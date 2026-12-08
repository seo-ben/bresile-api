<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UniversityCourse extends Model
{
    use HasFactory;

    protected $table = 'university_courses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price'                => 'decimal:2',
            'installment_1_amount' => 'decimal:2',
            'installment_2_amount' => 'decimal:2',
            'installment_3_amount' => 'decimal:2',
            'start_date'           => 'date',
            'max_seats'            => 'integer',
            'schedule_sessions'    => 'array',
            'materials'            => 'array',
            'is_active'            => 'boolean',
            'position'             => 'integer',
            'created_at'           => 'datetime',
            'updated_at'           => 'datetime',
        ];
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(PartnerUniversity::class, 'partner_university_id');
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class, 'level_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'university_course_id');
    }
}
