@php $dots = ['good' => 'g', 'wait' => 'w', 'bad' => 'b', 'go' => 'a']; @endphp
<div class="bxd">
    @include('bxdesk::look')
    <section class="bxd-box bxd-notes" aria-label="Notes of your team">
        <div class="bxd-bar">
            <h2>{{ $kind === 'user' ? 'Your team about this customer' : 'Your team about '.$user->name }}</h2>
            @foreach ($labels as $label) <span class="bxd-state {{ $dots[$label->look] ?? '' }}">{{ $label->name }}</span> @endforeach
            <span class="end bxd-bar" style="gap: .5rem">@foreach (array_filter(['note' => 'Note', 'task' => 'To do', 'label' => $rest->isNotEmpty() ? 'Labels' : null]) as $key => $name) <button type="button" class="bxd-key" aria-pressed="{{ $adds === $key ? 'true' : 'false' }}" wire:click="add('{{ $key }}')">{{ $name }}</button> @endforeach</span>
        </div>
        @if ($adds === 'note')
            <form class="bxd-step" wire:submit="note"><textarea wire:model="text" rows="3" maxlength="4000" aria-label="Note" placeholder="Only your team reads it"></textarea>@error('text') <p class="bad">{{ $message }}</p> @enderror
                <div class="bxd-bar"><label class="bxd-bar q"><input type="checkbox" wire:model="pinned"> Always on top</label><button type="submit" class="bxd-key go end">Keep the note</button></div></form>
        @elseif ($adds === 'task')
            <form class="bxd-step" wire:submit="task"><input type="text" wire:model="title" maxlength="200" aria-label="What has to be done" placeholder="What has to be done?">@error('title') <p class="bad">{{ $message }}</p> @enderror
                <div class="bxd-bar"><label class="bxd-bar q">Until <input type="date" wire:model="due" style="width: 11rem"></label><label class="bxd-bar q">Again <select wire:model="again" style="width: 10rem"><option value="">No</option>@foreach (\Paymenter\Extensions\Others\BloxentDesk\Models\Task::AGAIN as $key => $name) <option value="{{ $key }}">{{ $name }}</option> @endforeach</select></label><button type="submit" class="bxd-key go end">Put it on my list</button></div>@error('due') <p class="bad">{{ $message }}</p> @enderror</form>
        @elseif ($adds === 'label')
            <div class="bxd-bar">@foreach ($rest as $label) <button type="button" class="bxd-key" aria-pressed="{{ $labels->contains('id', $label->id) ? 'true' : 'false' }}" wire:click="label({{ $label->id }})">{{ $label->name }}</button> @endforeach</div>
        @endif
        @if ($cases->isNotEmpty() || $tasks->isNotEmpty() || $notes->isNotEmpty())
        <div @class(['bxd-cols' => $notes->isNotEmpty() && ($cases->isNotEmpty() || $tasks->isNotEmpty())])>
            @if ($notes->isNotEmpty()) <ul>@foreach ($notes as $note) <li wire:key="n{{ $note->id }}"><span class="txt">{{ $note->text }}</span><span class="bxd-bar q">{{ $note->staff?->name ?? 'Somebody' }}, {{ $note->created_at->isoFormat('LL') }}{{ $note->service ? ', about '.($note->service->product?->name ?? 'service').' '.$note->service_id : '' }}{{ $note->is_pinned ? ', on top' : '' }} <button type="button" style="cursor: pointer; text-decoration: underline" wire:click="pin({{ $note->id }})">{{ $note->is_pinned ? 'Not on top' : 'On top' }}</button><button type="button" style="cursor: pointer; text-decoration: underline" wire:click="dropNote({{ $note->id }})" wire:confirm="Delete this note?">Delete</button></span></li> @endforeach @if (! $all && $more > 0) <li><button type="button" class="bxd-key" style="width: fit-content" wire:click="$set('all', true)">{{ $more }} more</button></li> @endif</ul> @endif
            @if ($cases->isNotEmpty() || $tasks->isNotEmpty()) <ul>
                @foreach ($cases as $case) <li wire:key="c{{ $case->id }}"><a href="{{ \Paymenter\Extensions\Others\BloxentDesk\Cases::team($case) }}">{{ $case->topic?->called('en') ?? 'Case' }}, {{ $case->code }}</a><span class="bxd-state {{ $case->holds() ? 'b' : 'w' }}">{{ $case->holds() ? 'Holds a service' : \Paymenter\Extensions\Others\BloxentDesk\Models\Matter::STATES[$case->state] }}{{ $case->customer_id === $user->id ? '' : ', written by this customer' }}</span></li> @endforeach
                @foreach ($tasks as $task) @php $late = $task->due_on?->lt(today()); @endphp <li wire:key="t{{ $task->id }}"><span class="bxd-bar"><span>{{ $task->title }}</span><button type="button" class="bxd-key end" wire:click="done({{ $task->id }})">Done</button></span><span class="bxd-state {{ $late ? 'b' : ($task->due_on?->isToday() ? 'w' : '') }}">{{ $task->due_on ? ($task->due_on->isToday() ? 'Today' : $task->due_on->isoFormat('LL')) : 'Any time' }}{{ $task->staff ? ', '.$task->staff->name : '' }}</span></li> @endforeach
            </ul> @endif
        </div>
        @endif
    </section>
</div>
