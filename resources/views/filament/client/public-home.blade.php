{{-- App\Filament\Client\Pages\PublicHome: the welcome card with the domain search, then what can be ordered by product
     group (styled by filament.themes.client). --}}
@php
    use App\Filament\Client\Pages\AnnouncementPage;
    use App\Filament\Client\Pages\Announcements;
    use App\Filament\Client\Pages\DomainPrices;
    use App\Filament\Client\Pages\SearchDomains;
    use App\Support\ProductIcons;
    use App\Support\PublicArea;

    $text = PublicArea::welcomeText();
    $sections = $this->sections();
    $news = $this->news();
@endphp
<x-filament-panels::page>
    <section class="gcp-card gcp-public-hero">
        <h1 class="gcp-public-title">{{ PublicArea::welcomeTitle() }}</h1>
        @if ($text)
            <div class="gcp-public-text">{{ $text }}</div>
        @endif

        @if (PublicArea::domainSearch())
            <form method="get" action="{{ SearchDomains::getUrl() }}" class="gcp-domain-search" x-data="{ busy: false }" x-on:submit="busy = true" x-on:pageshow.window="busy = false">
                <x-filament::input.wrapper prefix-icon="heroicon-o-globe-alt" class="gcp-domain-search-input">
                    <x-filament::input type="search" name="q" :placeholder="__('Find your domain, e.g. myshop.gr')" autocomplete="off" />
                </x-filament::input.wrapper>
                <x-filament::button type="submit" icon="heroicon-o-magnifying-glass" wire:target="gcpGoToSearch" x-bind:class="{ 'fi-loading fi-disabled': busy }">{{ __('Search') }}</x-filament::button>
            </form>
            @include('filament.client.spotlight-prices', ['prices' => \App\Support\DomainSearch::spotlightPrices(\App\Support\Currencies::forClient(filament()->auth()->user()?->client))])
        @endif

        {{-- The way in for a visitor who came to sign up (an affiliate's link opens this page) --}}
        @if (\App\Actions\ClientSignup::enabled())
            <div class="gcp-public-actions gcp-public-way-in">
                <x-filament::button tag="a" :href="filament()->getRegistrationUrl()" icon="heroicon-o-user-plus">{{ __('Sign up') }}</x-filament::button>
                <x-filament::button tag="a" :href="filament()->getLoginUrl()" color="gray" icon="heroicon-o-arrow-right-end-on-rectangle">{{ __('Log in') }}</x-filament::button>
            </div>
        @endif
    </section>

    @foreach ($sections as $group)
        <section class="gcp-public-group">
            <h2 class="gcp-public-group-title">{!! ProductIcons::svg($group['icon']) !!}<a {{ \Filament\Support\generate_href_html($group['url']) }}>{{ $group['name'] }}</a></h2>
            @if (filled($group['description']))
                <p class="gcp-home-note">{{ $group['description'] }}</p>
            @endif
            <div class="gcp-public-cards">
                @foreach ($group['products'] as $product)
                    <div class="gcp-card gcp-public-product" @if ($product['color']) data-gcp-color="{{ $product['color'] }}" @endif>
                        @if ($product['image'])
                            <img class="gcp-public-product-image" src="{{ $product['image'] }}" alt="" loading="lazy">
                        @endif
                        <div class="gcp-public-product-name">{!! $product['image'] ? '' : ProductIcons::svg($product['icon']) !!}<span>{{ $product['name'] }}</span>@include('filament.client.product-badges', ['soldOut' => $product['sold_out'] ?? false, 'sale' => $product['sale'], 'popular' => $product['popular'], 'badges' => $product['badges']])</div>
                        <div class="gcp-public-product-price">
                            @foreach ($product['price'] as $line)
                                <div @class(['gcp-public-price-main' => $loop->first, 'gcp-home-note' => ! $loop->first])>{{ $line }}</div>
                            @endforeach
                        </div>
                        @if ($product['sold_out'] ?? false)
                            <x-filament::button color="gray" icon="heroicon-o-no-symbol" disabled>{{ __('Out of stock') }}</x-filament::button>
                        @else
                            <x-filament::button tag="a" :href="$product['url']" icon="heroicon-o-shopping-cart">{{ __('Order') }}</x-filament::button>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach

    @if ($this->sellsDomains())
        <section class="gcp-public-group">
            <h2 class="gcp-public-group-title">{!! ProductIcons::svg('globe') !!}{{ __('Domain names') }}</h2>
            <div class="gcp-card gcp-public-domains">
                <p>{{ __('Register a new domain or transfer one you have elsewhere.') }}</p>
                <div class="gcp-public-actions">
                    @if (PublicArea::domainSearch())
                        <x-filament::button tag="a" :href="SearchDomains::getUrl()" icon="heroicon-o-magnifying-glass">{{ __('Search for a domain') }}</x-filament::button>
                    @endif
                    @if (PublicArea::domainPrices())
                        <x-filament::button tag="a" :href="DomainPrices::getUrl()" color="gray" icon="heroicon-o-tag">{{ __('Domain prices') }}</x-filament::button>
                    @endif
                    @unless (PublicArea::domainSearch() || PublicArea::domainPrices())
                        <x-filament::button tag="a" :href="$this->domainUrl()" icon="heroicon-o-shopping-cart">{{ __('Order') }}</x-filament::button>
                    @endunless
                </div>
            </div>
        </section>
    @endif

    @if ($news->isNotEmpty())
        <section class="gcp-public-group">
            <h2 class="gcp-public-group-title">{!! ProductIcons::svg('chat') !!}<a {{ \Filament\Support\generate_href_html(Announcements::getUrl()) }}>{{ __('News') }}</a></h2>
            <div class="gcp-public-cards">
                @foreach ($news as $announcement)
                    <div class="gcp-card gcp-public-product">
                        <a class="gcp-news-title" {{ \Filament\Support\generate_href_html(AnnouncementPage::getUrl(['slug' => $announcement->slug])) }}>{{ $announcement->title() }}</a>
                        <p class="gcp-home-note">{{ $announcement->published_at->timezone(config('app.timezone'))->format(\App\Support\Region::dateFormat()) }}</p>
                        <p class="gcp-news-excerpt">{{ $announcement->excerpt(160) }}</p>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</x-filament-panels::page>
