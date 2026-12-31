<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Livewire;

use App\Livewire\Component;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;

/** For a customer: what we asked them about, as long as it goes on. */
class Asked extends Component
{
    #[Locked]
    public ?int $service = null;

    /** @return Builder<Matter> */
    public static function rows(?int $service = null): Builder
    {
        return Matter::where('customer_id', Auth::id())->when($service, fn ($q) => $q->where('service_id', $service))->where(fn ($q) => $q->where('state', 'customer')->orWhere(fn ($q) => $q->whereNotNull('paused_at')->whereNull('released_at')));
    }

    public function render()
    {
        return view('bxdesk::asked', ['all' => self::rows($this->service)->with('service.product')->orderBy('due_at')->get()]);
    }
}
