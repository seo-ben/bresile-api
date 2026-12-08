<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventParticipation extends Model
{
    use HasFactory;

    protected $table = 'event_participations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payment_amount'     => 'decimal:2',
            'paid_at'            => 'datetime',
            'invitation_sent_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EventMessage::class, 'event_participation_id')->orderBy('id');
    }
}
