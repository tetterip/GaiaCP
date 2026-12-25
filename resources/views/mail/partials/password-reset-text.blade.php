{{-- The text of mail.password-reset. Not indented: Markdown. --}}
# {{ $greeting }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach
@if ($actionUrl)
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>
@endif

@foreach ($outroLines as $line)
{{ $line }}

@endforeach
{{ $salutation }}

@if ($actionUrl)
<x-mail::subcopy>
{{ __("If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\ninto your web browser:", ['actionText' => $actionText]) }} <x-mail::long-url :url="$actionUrl" />
</x-mail::subcopy>
@endif
