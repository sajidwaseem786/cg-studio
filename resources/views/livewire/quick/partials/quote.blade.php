{{-- Quotation before a paid AI request (Generate stays separate from Review / Approve).
     V1.41 AM-013: filmmakers see CG Coins only; the provider cost stays on the server. The quote is a server
     record — changing any setting needs a fresh quote; confirming uses it exactly once. --}}
@php $coins = $quoteCoins ?? \App\Support\Coins::of($quote); @endphp
@if ($quoting)
    <div class="resultcard" role="dialog" aria-label="Review {{ strtolower($label) }}">
        <h4>Review {{ strtolower($label) }}</h4>
        <p>{{ $detail }}</p>
        @if ($coins === null)
            <p class="note">No price is set for this model, so it cannot run. An administrator must set its price first.</p>
        @else
            <div class="quoteamount">{{ number_format($coins) }} <x-coin /></div>
            <p class="muted">One request, no automatic retry that spends coins. {{ config('cgstudio.coins.debit_generation') ? 'The coins are reserved when you confirm and returned if the job fails.' : 'Coins are shown for reference and are not debited until real payments exist.' }} Changing a setting needs a new quote.</p>
        @endif
        @unless (\App\Services\Ai\FalClient::configured() || \App\Services\Ai\Providers\RunwareClient::configured())<p class="note">{{ \App\Services\Generation\GenerationService::offMessage() }}</p>@endunless
        <div class="toolbar">
            <button type="button" wire:click="$set('quoting', false)">Cancel</button>
            <button type="button" class="primary" wire:click="confirm" wire:loading.attr="disabled" @disabled($coins === null || ! (\App\Services\Ai\FalClient::configured() || \App\Services\Ai\Providers\RunwareClient::configured()))>Confirm generation</button>
        </div>
    </div>
@endif
