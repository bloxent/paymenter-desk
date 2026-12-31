@php use Paymenter\Extensions\Others\BloxentDesk\Admin\Pages\Year; use Paymenter\Extensions\Others\BloxentDesk\Models\Matter; @endphp
<x-filament-panels::page>
@include('bxdesk::look')
<div class="bxd">
    <div class="bxd-bar"><div class="bxd-tabs" role="group" aria-label="Year">@foreach ($years as $one) <button type="button" aria-pressed="{{ $one === $year ? 'true' : 'false' }}" wire:click="$set('year', {{ $one }})">{{ $one }}</button> @endforeach</div><button type="button" class="bxd-key end" wire:click="save">Save as a table (CSV)</button></div>
    <div class="bxd-box bxd-facts">
        @foreach (['Came in' => $is['came'], 'Reports among them' => $is['reports'], 'Still open' => $is['open'], 'Until the first answer' => Year::said($is['first']), 'Until the end' => Year::said($is['closed']), 'Services paused' => $is['paused'], 'Paused by the program alone' => $is['alone'], 'Customers who did not agree' => $is['objects']] as $name => $number) <p><strong>{{ $number }}</strong><span class="q">{{ $name }}</span></p> @endforeach
    </div>
    @if ($is['came']) <div class="bxd-box bxd-table" tabindex="0" role="region" aria-label="By topic"><table>
        <thead><tr><th scope="col">About</th><th scope="col">Came</th><th scope="col">Open</th>@foreach (Matter::RESULTS as $name) <th scope="col">{{ $name }}</th> @endforeach<th scope="col">First answer</th><th scope="col">End</th></tr></thead>
        <tbody>@foreach ($is['rows'] as $row) <tr><td>{{ $row['topic'] }}<br><span class="q">{{ $row['kind'] === 'report' ? 'Report' : 'Contact' }}</span></td><td>{{ $row['came'] }}</td><td>{{ $row['open'] ?: '' }}</td>@foreach ($row['results'] as $n) <td>{{ $n ?: '' }}</td> @endforeach<td>{{ $row['first'] === null ? '' : Year::said($row['first']) }}</td><td>{{ $row['closed'] === null ? '' : Year::said($row['closed']) }}</td></tr> @endforeach</tbody>
    </table></div> @endif
    <p class="q">Times are the middle of all cases. Larger platforms in the EU have to publish such numbers once a year; ask somebody who knows the law whether you are one of them.</p>
</div>
</x-filament-panels::page>
