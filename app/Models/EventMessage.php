<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventMessage extends Model
{
    use HasFactory;

    protected $table = 'event_messages';

    protected $guarded = ['id'];

    public function participation(): BelongsTo
    {
        return $this->belongsTo(EventParticipation::class, 'event_participation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
