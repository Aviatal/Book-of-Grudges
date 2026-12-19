@extends('Layout.master')

@php
    $effectTables = ['head' => 'Głowa', 'body' => 'Korpus', 'arm' => 'Ręka', 'leg' => 'Noga'];
    $d100 = fn (int $value): string => $value === 100 ? '00' : sprintf('%02d', $value);
@endphp

@section('content')
    <div class="rules-page">
        <div class="rules-header">
            <div class="rules-header__eyebrow">KOMPENDIUM · MISTRZ GRY</div>
            <h1 class="rules-header__title">Trafienia krytyczne</h1>
        </div>

        <div class="rules-layout">
            <article class="rules-content">
                <h2 id="jak-rzucac">Jak rzucać</h2>
                <ol>
                    <li>Trafienie krytyczne następuje, gdy obrażenia przekraczają aktualną Żywotność. Nadwyżka to <strong>Wartość Krytyczna</strong> (od +1 do +10). Ofiara dostaje 1 Punkt Obłędu.</li>
                    <li>Ustal <strong>lokację</strong>: odwróć cyfry rzutu na trafienie (np. 37 → 73, korpus).</li>
                    <li>Atakujący (lub MG za potwora i BN-a) rzuca <strong>k100</strong>.</li>
                    <li>W tabeli 6-3 znajdź <strong>numer efektu</strong> na przecięciu rzutu i Wartości Krytycznej.</li>
                    <li>Odczytaj efekt o tym numerze z tabeli dla trafionej lokacji.</li>
                </ol>
                <p>Przykład: 2 punkty Żywotności i 9 obrażeń w głowę to Wartość +7. Rzut 85 w kolumnie +7 daje efekt nr 7 z tabeli „Głowa”.</p>
                <p>Kto przeżyje, ma 0 Żywotności, a każdy kolejny celny cios to następne trafienie krytyczne.</p>
                <p><strong>Nagła Śmierć:</strong> sprawdzasz tylko numer efektu z tabeli 6-3. 1–5: trafiony żyje, 6–10: ginie.</p>

                <h2 id="lokacje">Lokacje trafienia</h2>
                <table>
                    <thead>
                        <tr><th>Wynik</th><th>Lokacja</th></tr>
                    </thead>
                    <tbody>
                        @foreach($criticalHits['locations'] as $location)
                            <tr>
                                <td>{{ $d100($location['from']) }}–{{ $d100($location['to']) }}</td>
                                <td>{{ $location['label'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <h2 id="tabela-6-3">Tabela 6-3: numer efektu</h2>
                <table>
                    <thead>
                        <tr>
                            <th>k100</th>
                            @foreach(range(1, 10) as $value)
                                <th>+{{ $value }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($criticalHits['severity'] as $to => $row)
                            <tr>
                                <th>{{ $d100($to - 9) }}–{{ $d100($to) }}</th>
                                @foreach($row as $effectNumber)
                                    <td>{{ $effectNumber }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @foreach($effectTables as $key => $label)
                    <h2 id="efekty-{{ $key }}">Efekty: {{ $label }}</h2>
                    <table>
                        <thead>
                            <tr><th>Nr</th><th>Efekt</th></tr>
                        </thead>
                        <tbody>
                            @foreach($criticalHits['effects'][$key] as $index => $effect)
                                <tr>
                                    <td>{{ $index + 1 }}</td>
                                    <td>{{ $effect }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endforeach

                <h2 id="stany">Stany</h2>
                <ul>
                    <li><strong>Ogłuszony:</strong> żadnych akcji ani uników, atakujący wręcz mają +20 do WW.</li>
                    <li><strong>Bezbronny:</strong> nie może się bronić, ataki trafiają automatycznie i zadają dodatkowe 1k10 obrażeń.</li>
                </ul>

                <h2 id="trwale-efekty">Trwałe efekty zranień</h2>
                <ul>
                    @foreach($criticalHits['permanentInjuries'] as $name => $effect)
                        <li><strong>{{ $name }}:</strong> {{ $effect }}</li>
                    @endforeach
                </ul>

                <p>Źródło: podręcznik główny WFRP 2 ed., str. 133 i 138–140. Opisy efektów są streszczone.</p>
            </article>

            <aside class="rules-aside">
                <div class="rules-aside__title">SPIS TREŚCI</div>
                <ul class="rules-toc">
                    <li class="rules-toc__item"><a href="#jak-rzucac">Jak rzucać</a></li>
                    <li class="rules-toc__item"><a href="#lokacje">Lokacje trafienia</a></li>
                    <li class="rules-toc__item"><a href="#tabela-6-3">Tabela 6-3</a></li>
                    @foreach($effectTables as $key => $label)
                        <li class="rules-toc__item"><a href="#efekty-{{ $key }}">Efekty: {{ $label }}</a></li>
                    @endforeach
                    <li class="rules-toc__item"><a href="#stany">Stany</a></li>
                    <li class="rules-toc__item"><a href="#trwale-efekty">Trwałe efekty</a></li>
                </ul>
            </aside>
        </div>
    </div>
@endsection
