<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Models;

use App\Models\Model;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One case: a message of somebody without an account, or a report about something that runs with us. */
class Matter extends Model
{
    public const array STATES = ['new' => 'New', 'ours' => 'Your turn', 'customer' => 'Waits for the customer', 'writer' => 'Waits for who wrote', 'closed' => 'Over'];

    /** How a report ended. The words for outside stand in the languages as r_<key>. */
    public const array RESULTS = ['removed' => 'The customer removed it', 'paused' => 'We paused the service', 'ended' => 'We ended the service', 'nothing' => 'Nothing against the rules', 'elsewhere' => 'Not with us', 'unclear' => 'Too little to go on'];

    protected $table = 'ext_bloxent_desk_cases';

    protected $guarded = [];

    protected $hidden = ['key'];

    protected $casts = ['found' => 'array', 'urgent' => 'boolean', 'asked' => 'boolean', 'pauses' => 'boolean', 'objects' => 'boolean', 'due_at' => 'datetime', 'paused_at' => 'datetime', 'released_at' => 'datetime', 'first_at' => 'datetime', 'closed_at' => 'datetime'];

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(Line::class, 'matter_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function main(): BelongsTo
    {
        return $this->belongsTo(self::class, 'main_id');
    }

    /** Others who reported the same. */
    public function same(): HasMany
    {
        return $this->hasMany(self::class, 'main_id');
    }

    public function called(): string
    {
        return ($this->user?->name ?: $this->name) ?: ($this->email ?: 'Without a name');
    }

    public function mail(): ?string
    {
        return $this->user?->email ?: $this->email;
    }

    /** Paused by this case, and still so. */
    public function holds(): bool
    {
        return $this->paused_at !== null && $this->released_at === null;
    }

    public function link(): string
    {
        return route('bxdesk.case', ['code' => $this->code, 'key' => $this->key]);
    }
}
