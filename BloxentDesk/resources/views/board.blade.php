@php
    use App\Admin\Resources\{ServiceResource, TicketResource, UserResource};
    use Paymenter\Extensions\Others\BloxentDesk\Door;
    use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;
    $dot = ['new' => 'a', 'ours' => 'a', 'customer' => 'w', 'writer' => 'w', 'closed' => ''];
    $words = ['closed' => 'The case was closed', 'paused' => 'The service was paused', 'released' => 'The service may run again', 'ticket' => 'It goes on in a ticket', 'objects' => 'The customer does not agree', 'due' => 'The time to answer is over', 'woke' => 'A bill was paid. The service stays paused because of this case'];
@endphp
<x-filament-panels::page>
@include('bxdesk::look')
<div class="bxd" wire:poll.15s.visible>
    <div @class(['bxd-three', 'is-two' => ! $one])>
        <nav class="bxd-box bxd-list" aria-label="Cases">
            <div class="top">
                <input type="search" wire:model.live.debounce.400ms="find" placeholder="Number, address, person, word" aria-label="Search in all cases">
                <div class="bxd-tabs">@foreach (['open' => 'Open', 'wait' => 'Waits', 'over' => 'Over'] as $key => $label) <button type="button" aria-pressed="{{ $tab === $key && $find === '' ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')" x-on:click="$wire.find = ''">{{ $label }}{{ ($counts[$key] ?? 0) ? ' '.$counts[$key] : '' }}</button> @endforeach</div>
            </div>
            <div class="all">
                @forelse ($rows as $row)
                    <button type="button" class="bxd-one" wire:key="c{{ $row->id }}" wire:click="pick({{ $row->id }})" aria-current="{{ $one?->id === $row->id ? 'true' : 'false' }}">
                        <span><b>{{ $row->topic?->called('en') ?? 'Case' }}</b><small>{{ $row->created_at->diffForHumans(null, true, true) }}</small></span>
                        <small><bdi>{{ $row->about ?: ($row->subject ?: $row->called()) }}</bdi></small>
                        <span class="bxd-state {{ $row->urgent && $row->state !== 'closed' ? 'b' : $dot[$row->state] }}" style="justify-content: start">{{ $row->urgent && in_array($row->state, ['new', 'ours']) ? 'Urgent' : ($row->state === 'closed' && $row->result ? Matter::RESULTS[$row->result] : Matter::STATES[$row->state]) }}{{ $row->due_at ? ', until '.$row->due_at->isoFormat('D MMM, HH:mm') : '' }}{{ $row->same_count ? ', '.($row->same_count + 1).' reports' : '' }}</span>
                    </button>
                @empty
                    <p class="q" style="padding: .75rem">{{ $find !== '' ? 'Nothing found.' : ($tab === 'open' ? 'All done.' : 'Nothing here.') }}</p>
                @endforelse
            </div>
        </nav>

        <div class="bxd-box bxd-mid">
        @if (! $one)
            <div class="bxd-none"><h2>Choose a case</h2><p class="q">What people write on your pages Contact and Report comes in here.</p></div>
        @else
            <div class="top bxd-bar">
                <div><h2>{{ $one->subject ?: ($one->topic?->called('en') ?? 'Case') }}</h2><span class="bxd-state {{ $one->urgent && $one->state !== 'closed' ? 'b' : $dot[$one->state] }}">{{ $one->code }} · {{ Matter::STATES[$one->state] }}{{ $one->due_at ? ', until '.$one->due_at->isoFormat('LLL') : '' }}{{ $one->staff ? ' · with '.$one->staff->name : '' }}</span></div>
                @if ($may)
                <div class="end bxd-bar bxd-top">
                    @if ($one->state === 'closed') <button type="button" class="bxd-key" wire:click="again">Open again</button>
                    @else
                        @if ($one->staff_id !== auth()->id()) <button type="button" class="bxd-key" wire:click="take">Take it</button> @endif
                        <button type="button" class="bxd-key go" wire:click="$set('step', 'finish')">Finish</button>
                    @endif
                    <div class="bxd-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false"><button type="button" class="bxd-key" x-on:click="open = ! open" x-bind:aria-expanded="open">More</button>
                        <div x-show="open" x-cloak x-on:click="open = false">
                            @foreach ($team as $who) <button type="button" wire:click="give({{ $who->id }})">Give to {{ $who->name }}</button> @endforeach
                            <button type="button" wire:click="urgent">{{ $one->urgent ? 'Not urgent' : 'Mark as urgent' }}</button>
                            @if ($one->kind === 'report') <button type="button" wire:click="look">Look for the server again</button> @endif
                            @if ($one->holds()) <button type="button" wire:click="release">Let the service run again</button>
                            @elseif ($one->service && in_array($one->service->status, ['active', 'suspended'])) <button type="button" wire:click="$set('step', 'pause')">Pause the service</button> @endif
                            @if ($one->mail() && ! $one->ticket_id && $one->kind === 'contact') <button type="button" wire:click="ticket">Make a ticket of it</button> @endif
                            <button type="button" wire:click="spam" wire:confirm="Delete this case with its files? Nobody is told, and it cannot be undone.">Delete as spam</button>
                        </div>
                    </div>
                </div>
                @endif
            </div>
            <div class="bxd-log" x-data x-init="$nextTick(() => $el.scrollTop = $el.scrollHeight)" wire:key="log{{ $one->id }}-{{ $one->last }}" tabindex="0" role="log" aria-label="The case">
                @foreach ($lines as $line)
                    @if ($line->who === 'word') <p class="bxd-word" wire:key="l{{ $line->id }}">@if ($line->text === 'same') @php $twin = $same->firstWhere('code', $line->more['code'] ?? ''); @endphp Reported once more{{ $twin ? ' by '.$twin->called() : '' }} @elseif (str_starts_with((string) $line->text, 'r_')) {{ Matter::RESULTS[substr($line->text, 2)] ?? $line->text }} @else {{ $words[$line->text] ?? $line->text }} @endif · {{ $line->created_at->isoFormat('D MMM, HH:mm') }}</p>
                    @else
                        <div @class(['bxd-line', 'us' => in_array($line->who, ['team', 'note']), 'note' => $line->who === 'note']) wire:key="l{{ $line->id }}"><span class="q">{{ match ($line->who) { 'writer' => $one->called(), 'customer' => ($one->customer?->name ?? 'The customer').', the customer', 'note' => 'Note of '.($line->user?->name ?? 'the team'), default => ($line->user?->name ?? 'The team').' to '.($line->to === 'customer' ? 'the customer' : 'who wrote') } }} · {{ $line->created_at->isoFormat('D MMM, HH:mm') }}</span>
                            {{-- What is reported here is often dangerous. Nothing in it can be clicked. --}}
                            {{ $line->html(links: $line->who === 'team' || $line->who === 'note') }}
                            @foreach ($line->more['files'] ?? [] as $n => $file) @php $place = route('bxdesk.file', [$line->id, $n]); @endphp <p><a href="{{ $place }}" target="_blank" rel="noopener">@if (Door::shown($file)) <img src="{{ $place }}" alt="{{ $file['name'] }}" loading="lazy"> @else {{ $file['name'] }} @endif</a></p> @endforeach
                        </div>
                    @endif
                @endforeach
            </div>
            @if ($may && $step === 'finish')
            <form class="foot bxd-step" wire:submit="finish">
                <h3>How does it end?</h3>
                @if ($one->kind === 'report')
                    <label>Result <select wire:model="result"><option value="">Choose</option>@foreach (Matter::RESULTS as $key => $name) <option value="{{ $key }}">{{ $name }}</option> @endforeach</select></label>
                    @error('result') <p class="bad">{{ $message }}</p> @enderror
                @endif
                <label>{{ $one->kind === 'report' ? 'To who reported it, together with the result' : 'A last word' }} <textarea wire:model="writer" rows="2" maxlength="4000" placeholder="You may leave this empty"></textarea></label>
                @if ($one->asked || $one->paused_at) <label>To the customer <textarea wire:model="customer" rows="2" maxlength="4000" placeholder="You may leave this empty"></textarea></label> @endif
                @if ($one->holds()) <p class="q">The service stays paused. Let it run again under More if it may.</p> @endif
                <div class="bxd-bar"><button type="submit" class="bxd-key go">Finish the case</button><button type="button" class="bxd-key" wire:click="$set('step', null)">Not yet</button></div>
            </form>
            @elseif ($may && $step === 'pause' && $one->service)
            <form class="foot bxd-step" wire:submit="pause">
                <h3>Pause {{ $one->service->product?->name }} number {{ $one->service_id }}</h3>
                <label>Why? The customer reads it. <textarea wire:model="why" rows="3" maxlength="4000"></textarea></label>
                @error('why') <p class="bad">{{ $message }}</p> @enderror
                <p class="q">It rests until you let it run again. A paid bill does not wake it.</p>
                <div class="bxd-bar"><button type="submit" class="bxd-key go">Pause it now</button><button type="button" class="bxd-key" wire:click="$set('step', null)">Not now</button></div>
            </form>
            @elseif ($may && $one->state !== 'closed')
            <form class="foot" wire:submit="send">
                <div class="bxd-tabs" role="group" aria-label="Whom is it for?">@foreach (array_filter(['writer' => $one->mail() ? 'To who wrote' : 'To who wrote (no email, sees it by the link)', 'customer' => $one->customer_id ? 'To the customer' : null, 'note' => 'Note']) as $key => $label) <button type="button" aria-pressed="{{ $to === $key ? 'true' : 'false' }}" wire:click="whom('{{ $key }}')">{{ $label }}</button> @endforeach</div>
                <textarea wire:model="text" rows="{{ $to === 'customer' ? 6 : 3 }}" maxlength="8000" aria-label="Your text" placeholder="{{ ['writer' => 'Your answer', 'customer' => 'The customer never reads who reported it', 'note' => 'Only your team reads it'][$to] }}"></textarea>
                @foreach ($files as $n => $file) @if (is_object($file)) <p class="bxd-bar q"><span>{{ $file->getClientOriginalName() }}</span> <button type="button" class="bxd-key" wire:click="dropFile({{ $n }})">Remove</button></p> @endif @endforeach
                @foreach (['text', 'files', 'files.*', 'hours'] as $field) @error($field) <p class="bad">{{ $message }}</p> @enderror @endforeach
                <div class="bxd-bar">
                    @if ($to === 'customer')
                        <label class="bxd-bar q">Hours to answer <input type="number" min="0" max="2160" wire:model="hours" style="width: 6rem"></label>
                        @if (! $one->holds()) <label class="bxd-bar q"><input type="checkbox" wire:model="pauses"> Then pause the service by itself</label> @endif
                    @elseif ($to === 'writer') <label class="bxd-bar q"><input type="checkbox" wire:model="waits"> I wait for an answer</label> @endif
                    @if ($to !== 'note') <label class="bxd-key" style="position: relative">File <input type="file" multiple wire:model="files" aria-label="Files" style="position: absolute; inset: 0; opacity: 0; width: 100%; cursor: pointer"></label> @endif
                    <button type="submit" class="bxd-key go end" wire:loading.attr="disabled" wire:target="send,files">{{ $to === 'note' ? 'Keep the note' : 'Send' }}</button>
                </div>
            </form>
            @endif
        @endif
        </div>

        @if ($one)
        <aside class="bxd-box bxd-side" aria-label="About this case">
            @if ($one->main) <section><h3>The same was reported before</h3><p class="q">Answers to the first case go to this one too.</p><button type="button" class="bxd-key" wire:click="pick({{ $one->main_id }})">Open {{ $one->main->code }}</button></section> @endif
            @if ($one->kind === 'report')
            <section><h3>What it is about</h3>
                <dl><div><dt>{{ $one->topic?->called('en') }}</dt><dd><bdi>{{ $one->about }}</bdi></dd></div></dl>
                @if ($one->service)
                    <p><a href="{{ ServiceResource::getUrl('edit', ['record' => $one->service_id]) }}">{{ $one->service->product?->name ?? 'Service' }}, number {{ $one->service_id }}</a></p>
                    <p class="q">{{ collect($one->found ?? [])->firstWhere('service', $one->service_id)['why'] ?? 'Chosen by hand' }}</p>
                    <span @class(['bxd-state', 'g' => $one->service->status === 'active', 'b' => $one->service->status !== 'active'])>{{ $one->holds() ? 'Paused by this case' : ucfirst($one->service->status) }}</span>
                    @if ($may && ! $one->asked && ! $one->holds() && $one->state !== 'closed') <button type="button" class="bxd-key" wire:click="about(null)">It is another one</button> @endif
                @elseif ($one->state !== 'closed')
                    <p class="q">{{ $services->isEmpty() && $seek === '' ? 'No server of ours was found with it. Search by number, name or email.' : 'Which one is it?' }}</p>
                    @if ($may)
                    <input type="search" wire:model.live.debounce.400ms="seek" placeholder="Number, name or email" aria-label="Search for the service">
                    <div class="bxd-pick">@foreach ($services as $service) <button type="button" wire:key="s{{ $service->id }}" wire:click="about({{ $service->id }})"><b>{{ $service->product?->name ?? 'Service' }}, number {{ $service->id }}</b><span class="q">{{ $service->user?->name }}, {{ $service->status }}</span>@if ($seek === '') <span class="q">{{ collect($one->found ?? [])->firstWhere('service', $service->id)['why'] ?? '' }}</span> @endif</button> @endforeach</div>
                    @endif
                @endif
            </section>
            @endif
            @if ($one->customer)
            <section><h3>The customer</h3><p>@if (UserResource::canViewAny()) <a href="{{ UserResource::getUrl('edit', ['record' => $one->customer_id]) }}">{{ $one->customer->name }}</a> @else {{ $one->customer->name }} @endif</p><p class="q">{{ $one->customer->email }}<br>Customer since {{ $one->customer->created_at?->isoFormat('LL') }}</p>
                @if ($before->isNotEmpty()) <ul>@foreach ($before as $old) <li><button type="button" style="cursor: pointer; text-align: start" wire:click="pick({{ $old->id }})">{{ $old->topic?->called('en') ?? $old->code }}</button><span class="q">{{ $old->result ? Matter::RESULTS[$old->result] : Matter::STATES[$old->state] }}</span></li> @endforeach</ul> @elseif ($one->kind === 'report') <p class="q">The first report about this customer.</p> @endif
            </section>
            @endif
            <section><h3>Who wrote</h3><p>{{ $one->called() }}</p><p class="q">@if ($one->mail()) {{ $one->mail() }}<br> @endif {{ $one->user_id ? 'A customer of yours' : 'Without an account' }}, writes in {{ \Locale::getDisplayLanguage($one->language ?: 'en', 'en') }}</p>
                @if ($one->ticket_id) <p><a href="{{ TicketResource::getUrl('edit', ['record' => $one->ticket_id]) }}">Open the ticket</a></p> @endif</section>
            @if ($labels->isNotEmpty()) <section><h3>Labels</h3><p class="bxd-bar">@foreach ($labels as $label) <span class="bxd-state {{ ['good' => 'g', 'wait' => 'w', 'bad' => 'b', 'go' => 'a'][$label->look] ?? '' }}">{{ $label->name }}</span> @endforeach</p></section> @endif
            @if ($same->isNotEmpty()) <section><h3>Reported {{ $same->count() + 1 }} times</h3><ul>@foreach ($same as $twin) <li><button type="button" style="cursor: pointer; text-align: start" wire:click="pick({{ $twin->id }})">{{ $twin->called() }}</button><span class="q">{{ $twin->created_at->diffForHumans(null, true) }}</span></li> @endforeach</ul><p class="q">What you answer goes to all of them.</p></section> @endif
        </aside>
        @endif
    </div>
</div>
</x-filament-panels::page>
