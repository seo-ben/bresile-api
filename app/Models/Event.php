<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    use HasFactory;

    protected $table = 'events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at'           => 'datetime',
            'requires_invitation' => 'boolean',
            'invitation_price'    => 'decimal:2',
            'allow_exchange'      => 'boolean',
            'is_published'        => 'boolean',
        ];
    }

    public function participations(): HasMany
    {
        return $this->hasMany(EventParticipation::class, 'event_id');
    }
}
