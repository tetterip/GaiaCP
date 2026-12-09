{{-- App\Filament\Client\Pages\Affiliates: how it works, or the client's link and figures over their commissions. --}}
<x-filament-panels::page>
    @include('filament.dashboard.styles')
    @if ($this->affiliate() === null)
        <section class="fi-section gx-card">
            <div class="gx-hero-label">{{ __('Earn with your link') }}</div>
            <div class="gx-big">{{ $this->percent() }}</div>
            <div class="gx-muted">{{ __('Join and share your link. For each client who signs up through it, you earn :percent of the first payment of each service they order. After :days days it is added to your credit and pays your own payment notices.', ['percent' => $this->percent(), 'days' => \App\Affiliates\Affiliates::holdDays()]) }}</div>
        </section>

        {{-- A page with a table renders the action modals in the table; without one, Join needs them here --}}
        <x-filament-actions::modals />
    @else
        @if ($link = $this->link())
            <section class="fi-section gx-card" x-data="{ copied: false, link: @js($link) }">
                <div class="gx-hero-label">{{ __('Your link') }}</div>
                <div style="display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; margin-top: .5rem">
                    <x-filament::input.wrapper style="flex: 1 1 16rem; min-width: 0">
                        <x-filament::input type="text" readonly :value="$link" x-ref="link" x-on:focus="$event.target.select()" />
                    </x-filament::input.wrapper>
                    <x-filament::button icon="heroicon-o-clipboard-document" color="gray"
                        x-on:click="(window.navigator.clipboard ? window.navigator.clipboard.writeText(link) : Promise.reject()).catch(() => { $refs.link.select(); document.execCommand('copy') }); copied = true; setTimeout(() => copied = false, 2000)">
                        <span x-show="! copied">{{ __('Copy') }}</span>
                        <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                    </x-filament::button>
                </div>
                <div class="gx-muted" style="margin-top: .5rem">{{ __('You earn :percent of the first payment of each service of a client who signs up within :days days of opening it.', ['percent' => $this->percent(), 'days' => \App\Affiliates\Affiliates::cookieDays()]) }}</div>
            </section>
        @elseif (! $this->affiliate()->active)
            <section class="fi-section gx-card">
                <div class="gx-muted">{{ __('Your link is paused. Please contact us if you have a question.') }}</div>
            </section>
        @endif
        <div style="display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr))">
            @foreach ($this->figures() as $label => $figure)
                <section class="fi-section gx-card">
                    <div class="gx-hero-label">{{ $label }}</div>
                    <div class="gx-big">{{ $figure }}</div>
                </section>
            @endforeach
        </div>

        {{ $this->table }}
    @endif
</x-filament-panels::page>
