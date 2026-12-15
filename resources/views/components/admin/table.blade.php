@props(['headers', 'empty' => false])
<div class="tablewrap"><table><thead><tr>@foreach ($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead><tbody>
@if ($empty)<tr><td colspan="{{ count($headers) }}" class="empty">No matching records</td></tr>@else{{ $slot }}@endif
</tbody></table></div>
