{{-- Quotation before a paid fal.ai request (Generate stays separate from Review / Approve). --}}
@php $usd = $quote; $coins = \App\Services\Voice\VoiceStudio::coins($usd); @endphp
@if ($quoting)
    <div class="resultcard" role="dialog" aria-label="Review {{ strtolower($label) }}">
        <h4>Review {{ strtolower($label) }}</h4>
        <p>{{ $detail }}</p>
        @if ($usd === null)
            <p class="note">No price is set for this model, so it cannot run. Set the price in config/cgstudio.php or .env.</p>
        @else
            <div class="quoteamount">{{ number_format($coins) }} <x-coin /></div>
            <p class="muted">fal.ai price ${{ number_format($usd, 4) }} · one request, no automatic retry · coins are shown for reference and are not debited until real payments exist.</p>
        @endif
        @unless (\App\Services\Ai\FalClient::configured())<p class="note">{{ \App\Services\Generation\GenerationService::offMessage() }}</p>@endunless
        <div class="toolbar">
            <button type="button" wire:click="$set('quoting', false)">Cancel</button>
            <button type="button" class="primary" wire:click="confirm" wire:loading.attr="disabled" @disabled($usd === null || ! \App\Services\Ai\FalClient::configured())>Confirm generation</button>
        </div>
    </div>
@endif
