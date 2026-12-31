<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Models;

use App\Models\Invoice;
use App\Models\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A word on a customer. Given by hand, or by itself when what it asks for is true. */
class Label extends Model
{
    public const array LOOKS = ['plain' => 'Grey', 'good' => 'Green', 'wait' => 'Yellow', 'bad' => 'Red', 'go' => 'Colour of the design'];

    protected $table = 'ext_bloxent_desk_labels';

    protected $guarded = [];

    protected $casts = ['paid' => 'float', 'days' => 'integer', 'late' => 'integer'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ext_bloxent_desk_label_user', 'label_id', 'user_id');
    }

    public function byItself(): bool
    {
        return $this->paid !== null || $this->days !== null || $this->late !== null;
    }

    /** All labels of one person, those that come by themselves too. @return Collection<int, self> */
    public static function of(User $user): Collection
    {
        $all = self::orderBy('name')->get();
        $given = DB::table('ext_bloxent_desk_label_user')->where('user_id', $user->id)->pluck('label_id')->all();
        $facts = null;

        return $all->filter(function (self $one) use ($user, $given, &$facts): bool {
            if (! $one->byItself()) {
                return in_array($one->id, $given);
            }
            $facts ??= [
                'paid' => (float) Invoice::where('user_id', $user->id)->where('status', 'paid')->where('currency_code', config('settings.default_currency'))->get()->sum(fn (Invoice $bill): float => (float) $bill->total),
                'days' => (int) $user->created_at?->diffInDays(now()),
                'late' => Invoice::where('user_id', $user->id)->where('status', 'pending')->where('due_at', '<', now())->count(),
            ];

            return ($one->paid === null || $facts['paid'] >= $one->paid) && ($one->days === null || $facts['days'] >= $one->days) && ($one->late === null || $facts['late'] >= $one->late);
        })->values();
    }
}
