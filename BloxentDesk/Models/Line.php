<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Models;

use App\Models\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;

/** Something said in a case. Who said it: writer, customer, team, note, word. Whom it is for: writer or customer. */
class Line extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'ext_bloxent_desk_lines';

    protected $guarded = [];

    protected $casts = ['more' => 'array'];

    public function matter(): BelongsTo
    {
        return $this->belongsTo(Matter::class, 'matter_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** One side never sees what the other one wrote, nor who it is. Notes are only for the team. */
    public function isFor(string $side): bool
    {
        return $this->who !== 'note' && ($this->who === $side || $this->to === $side);
    }

    /** Plain text: escaped first, then addresses become links and line breaks stay. */
    public function html(bool $links = true): HtmlString
    {
        $safe = e((string) $this->text);
        $text = $links ? preg_replace_callback('~https?://[^\s<>"\']+?(?=(?:&(?:quot|lt|gt|#039);|[.,;:!?)\]])*(?:\s|$|&(?:quot|lt|gt|#039);))~u', fn (array $m): string => '<a href="'.$m[0].'" target="_blank" rel="noopener noreferrer nofollow">'.$m[0].'</a>', $safe) : $safe;

        return new HtmlString(nl2br($text ?? $safe, false));
    }
}
