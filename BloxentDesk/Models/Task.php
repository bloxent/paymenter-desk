<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Models;

use App\Models\Model;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something the team has to do, for a customer or for itself. */
class Task extends Model
{
    public const array AGAIN = ['day' => 'Every day', 'week' => 'Every week', 'month' => 'Every month', 'year' => 'Every year'];

    protected $table = 'ext_bloxent_desk_tasks';

    protected $guarded = [];

    protected $casts = ['due_on' => 'date', 'done_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class, 'matter_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    /** What is due today or was before, for one person or for whoever comes first. */
    public static function due(int $staff): Builder
    {
        return self::whereNull('done_at')->whereDate('due_on', '<=', today())->where(fn ($q) => $q->where('staff_id', $staff)->orWhereNull('staff_id'));
    }

    /** Done. One that comes again gets its next day, never one that is already over. */
    public function done(): void
    {
        if ($this->done_at) {
            return;
        }
        $this->update(['done_at' => now()]);
        if (isset(self::AGAIN[$this->again])) {
            $first = $this->due_on ?? today();
            for ($n = 1; ($next = $first->copy()->{'add'.ucfirst($this->again).($this->again === 'month' || $this->again === 'year' ? 'sNoOverflow' : 's')}($n))->lte(today()) && $n < 5000; $n++);
            self::create(['title' => $this->title, 'text' => $this->text, 'user_id' => $this->user_id, 'service_id' => $this->service_id, 'staff_id' => $this->staff_id, 'maker_id' => $this->maker_id, 'due_on' => $next, 'again' => $this->again]);
        }
    }
}
