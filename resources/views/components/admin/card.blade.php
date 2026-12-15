@props(['title'])
<section {{ $attributes->merge(['class' => 'card']) }}><h2>{{ $title }}</h2>{{ $slot }}</section>
