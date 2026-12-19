@extends('Layout.master')

@section('content')
    <div class="rules-page">
        <div class="rules-header">
            <div class="rules-header__eyebrow">KOMPENDIUM</div>
            <h1 class="rules-header__title">Zasady ogólne</h1>
        </div>

        @if($current === null)
            <p class="rules-empty">Brak dokumentów zasad.</p>
        @else
            <nav class="rules-tabs" aria-label="Dokumenty zasad">
                @foreach($documents as $document)
                    <a href="{{ route('rules.show', $document->slug) }}"
                       class="rules-tabs__item {{ $document->slug === $current->slug ? 'rules-tabs__item--active' : '' }}"
                       @if($document->slug === $current->slug) aria-current="page" @endif>
                        {{ $document->title }}
                    </a>
                @endforeach
            </nav>

            <div class="rules-layout">
                <article class="rules-content">
                    <div class="rules-legend">
                        <span class="home-rule__badge">Home rule</span>
                        oznacza zasadę dodaną przez nas albo różniącą się od podręcznika.
                    </div>
                    {!! $current->html !!}
                </article>

                <aside class="rules-aside">
                    @if($current->toc !== [])
                        <div class="rules-aside__title">SPIS TREŚCI</div>
                        <ul class="rules-toc">
                            @foreach($current->toc as $entry)
                                <li class="rules-toc__item rules-toc__item--l{{ $entry['level'] }}">
                                    <a href="#{{ $entry['id'] }}">{{ $entry['title'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if($current->pdf)
                        <a href="{{ route('rules.pdf', $current->slug) }}" class="rules-pdf">
                            Pobierz PDF
                        </a>
                    @endif
                </aside>
            </div>
        @endif
    </div>
@endsection
