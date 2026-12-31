<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Models;

use App\Models\Model;
use Illuminate\Support\Facades\Lang;

/** What people write about, or what they report. */
class Topic extends Model
{
    protected $table = 'ext_bloxent_desk_topics';

    protected $guarded = [];

    protected $casts = ['names' => 'array', 'hints' => 'array', 'pauses' => 'boolean', 'urgent' => 'boolean', 'is_on' => 'boolean'];

    public function called(?string $language = null): string
    {
        return $this->said('names', 'k', $language) ?: 'Other';
    }

    public function hint(?string $language = null): string
    {
        return $this->said('hints', 'h', $language);
    }

    /** What the owner wrote, in this language or any other. Else our own words. */
    private function said(string $field, string $ours, ?string $language): string
    {
        $language ??= app()->getLocale();
        $own = array_filter((array) $this->$field, fn ($one): bool => is_string($one) && trim($one) !== '');
        if (isset($own[$language])) {
            return $own[$language];
        }
        $key = "bxdesk::t.{$ours}_$this->code";

        return $this->code && Lang::has($key) && $own === [] ? __($key, [], $language) : (string) (reset($own) ?: '');
    }
}
