@php use Paymenter\Extensions\Others\BloxentDesk\Cases; @endphp
<div @class(['bx' => $all->isNotEmpty()])>
@if ($all->isNotEmpty())
    @include('bxdesk::kit')
    <div class="bx-box bx-list">
        @foreach ($all as $one)
            <div class="bx-row is-apart" wire:key="a{{ $one->id }}">
                <div class="bx-stack" style="gap: .3rem"><strong>{{ __('bxdesk::t.ask_title', ['name' => Cases::service($one)]) }}</strong>
                    <p @class(['bx-state', 'is-bad' => $one->holds(), 'is-wait' => ! $one->holds()])>{{ $one->holds() ? __('bxdesk::t.rests') : ($one->due_at ? __($one->pauses ? 'bxdesk::t.until_pause' : 'bxdesk::t.until', ['date' => Cases::day($one->due_at)]) : __('bxdesk::t.your_turn')) }}</p></div>
                <div class="bx-fit"><x-button.primary type="button" x-on:click="Livewire.navigate('{{ route('bxdesk.mine', $one->code) }}')">{{ __('bxdesk::t.answer') }}</x-button.primary></div>
            </div>
        @endforeach
    </div>
@endif
</div>
