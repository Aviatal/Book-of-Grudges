<?php

/*
 * Rzucanie zaklęć — WFRP 2 ed., podręcznik główny, str. 147–152 i 167.
 * Opisy efektów są streszczone; liczby i testy jak w podręczniku.
 */

// Zaklęcia zadające obrażenia: k10 + Siła. `hits`: liczba, „magic” (tyle, ile Magia)
// albo „k10_min_magic”. `missile` — magiczny pocisk (działa na nie „Morderczy pocisk”).
$missile = fn (int $strength, int|string $hits = 1, ?string $note = null): array => [
    'strength' => $strength, 'hits' => $hits, 'missile' => true, 'note' => $note,
];
// Obszarowe: każdy cel dostaje osobny rzut, a czat nie wie, ilu ich jest — pokazujemy sam wzór.
$area = fn (int $strength, string $note): array => [
    'strength' => $strength, 'hits' => 0, 'missile' => false, 'note' => $note,
];

return [
    'damage_spells' => [
        'Magiczne żądło' => $missile(3),
        'Sztylety cienia' => $missile(3, 'magic', 'Ignorują niemagiczną zbroję.'),
        'Srebrzyste strzały Arha' => $missile(3, 'magic'),
        'Błyskawica' => $missile(5),
        'Ogień U\'zhul' => $missile(4),
        'Ognista kula' => $missile(3, 'magic'),
        'Ognisty podmuch' => $missile(4, 'k10_min_magic'),
        'Gorejący wzrok' => $missile(6),
        'Paląca krew' => $missile(4, 'magic'),
        'Bicz wodny' => $missile(4, 1, 'Trafiony zdaje test Krzepy albo pada.'),
        'Kometa Sigmara' => $missile(6),
        'Wieczny odpoczynek' => ['strength' => 8, 'hits' => 1, 'missile' => false, 'note' => 'Tylko ożywieńcy, czar dotykowy.'],

        'Ognisty dech' => $area(8, 'Każdy w stożku; udany test SW obniża Siłę do 4.'),
        'Nawałnica' => $area(5, 'Każdy w promieniu 5 m.'),
        'Pożoga zagłady' => $area(4, 'Każdy w promieniu 5 m dostaje tyle trafień, ile wynosi Magia.'),
        'Kolumna światłości' => $area(4, 'Każdy w promieniu 5 m.'),
        'Uczta kruków' => $area(3, 'Każdy w promieniu 5 m, trafienie w głowę.'),
        'Gejzer' => $area(4, 'Każdy w promieniu 3 m.'),
        'Zlodowacenie' => $area(4, 'Każdy w promieniu 5 m.'),
        'Słowo bólu' => $area(8, 'Każdy w promieniu 10 m od rzucającego.'),
        'Z prochu powstałeś...' => $area(5, 'Ożywieńcy w promieniu 5 m.'),
        'Płomień wiary' => $area(3, 'Każdy w promieniu 10 m, demony i ożywieńcy Siłą 5. Zbroja nie chroni.'),
        'Lodowa zamieć' => $area(5, 'Każdy w promieniu 5 m.'),
        'Próba ognia' => $area(8, 'Co rundę na winnym.'),
    ],

    // Każda tabela: górna granica rzutu k100 => [nazwa, efekt, opcjonalnie dodatkowy rzut w innej tabeli]
    'manifestations' => [
        'minor' => [
            'label' => 'Pomniejsza manifestacja Chaosu',
            'results' => [
                10 => ['Aura wiedźmy', 'W promieniu 10 m warzy się mleko, kwaśnieje wino i psuje jedzenie.'],
                20 => ['Krwotok', 'Krwawisz z nosa; udany test Odporności tamuje krwawienie (raz na rundę).'],
                30 => ['Dech Chaosu', 'Okolicę omiata nienaturalnie lodowaty wiatr.'],
                40 => ['Dreszcze', 'Dokuczliwy chłód przez 1k10 rund.'],
                50 => ['Widmowe światło', 'Świecisz upiornym światłem przez 1k10 rund.'],
                60 => ['Nienaturalna aura', 'Zwierzęta w promieniu 10 m uciekają w popłochu (chyba że udany test tresury).'],
                70 => ['Nawiedzenie', 'Jeśli czar się udał, przez czas jego trwania słychać upiorne wycie i jęki.'],
                80 => ['Porażenie Eterem', 'Tracisz 1 punkt Żywotności, bez względu na Wytrzymałość i zbroję.'],
                90 => ['Blokada umysłu', 'Magia spada o 1 na 1k10 minut.'],
                95 => ['Kaprys demonów', 'MG wybiera dowolny wynik z tej tabeli lub wymyśla własny.'],
                100 => ['Figiel losu', 'Rzut w tabeli poważnej manifestacji.', 'major'],
            ],
        ],
        'major' => [
            'label' => 'Poważna manifestacja Chaosu',
            'results' => [
                10 => ['Oczy wiedźmy', 'Oczy lśnią czerwonym blaskiem do następnego świtu.'],
                20 => ['Wyciszenie', 'Tracisz głos na 1k10 rund.'],
                30 => ['Przeciążenie umysłu', 'Przez rundę jesteś ogłuszony.'],
                40 => ['Demoniczny posłaniec', 'Pojawia się demoniczny chochlik i w następnej rundzie atakuje.'],
                50 => ['Wizja Chaosu', '1 Punkt Obłędu. Możesz później wydać 200 PD na magię czarnoksięską (Chaos).'],
                60 => ['Atak Eteru', 'Tracisz 1k10 punktów Żywotności, bez względu na Wytrzymałość i zbroję.'],
                70 => ['Osłabienie', 'Odporność spada o 10 na 1k10 minut.'],
                80 => ['Otępienie umysłu', 'Magia spada o 1 na 24 godziny.'],
                90 => ['Opętanie', 'Przez minutę steruje Tobą demon (MG); nie pamiętasz, co robiłeś.'],
                95 => ['Perwersyjna rozkosz', 'MG wybiera dowolny wynik z tej tabeli lub wymyśla własny.'],
                100 => ['Pech', 'Rzut w tabeli katastrofalnej manifestacji.', 'catastrophic'],
            ],
        ],
        'catastrophic' => [
            'label' => 'Katastrofalna manifestacja Chaosu',
            'results' => [
                10 => ['Dzika magia', 'Wszyscy w promieniu 30 m, Ty też, tracą 1 punkt Żywotności bez względu na Wytrzymałość i zbroję.'],
                20 => ['Usychanie', 'Odporność spada o 20 na 1k10 godzin.'],
                30 => ['Bicz Tzeentcha', 'Tracisz przytomność na 1k10 minut.'],
                40 => ['Sztorm Eteru', 'Trafienie krytyczne w losową część ciała.'],
                50 => ['Heretycka wizja', '1k10 Punktów Obłędu. Możesz później wydać 100 PD na magię czarnoksięską (Chaos).'],
                60 => ['Martwica umysłu', 'Magia spada do 0; wraca po 1 punkcie na 24 godziny.'],
                70 => ['Nieproszone towarzystwo', 'Atakują Cię pomniejsze demony (tyle, ile Magia), 12 m od Ciebie.'],
                80 => ['Demoniczny cyrograf', 'Na ciele pojawia się runa Chaosu; tracisz 1k10 punktów Żywotności bez względu na Wytrzymałość i zbroję.'],
                90 => ['Zaginiony pośród pustki', 'Wciąga Cię Domena Chaosu. Bez Punktu Przeznaczenia postać przepada.'],
                100 => ['Mroczne natchnienie', 'MG wybiera dowolny wynik z tej tabeli lub wymyśla własny.'],
            ],
        ],
        'divine' => [
            'label' => 'Gniew Boży',
            'results' => [
                15 => ['Boska wizja', 'Bóstwo zsyła symboliczną wizję; przez rundę jesteś ogłuszony.'],
                30 => ['Udowodnij swoje oddanie', 'Rzucanie trwa o dodatkową akcję dłużej (dodatkowe modlitwy).'],
                45 => ['Nadużywasz mojej cierpliwości', 'Przez następne 1k10 rund nie możesz rzucać czarów.'],
                60 => ['Twa sprawa jest niegodna mej uwagi', 'Czar się nie udaje, nawet przy wystarczającej mocy.'],
                75 => ['Pokuta', 'Czar się nie udaje, a Siła Woli spada o 10 na minutę.'],
                90 => ['Co jesteś w stanie poświęcić za tę łaskę?', 'Tracisz 1k10 punktów Żywotności, bez względu na Wytrzymałość i zbroję.'],
                99 => ['Zgrzeszyłeś przeciwko mnie', 'Padasz na kolana; przez 1k10 rund jesteś bezbronny.'],
                100 => ['Słyszę cię, śmiertelniku', 'Odpowiada ktoś inny: rzut w tabeli poważnej manifestacji Chaosu.', 'major'],
            ],
        ],
    ],

    // Gniew Boży: rzuty, przy których czar przepada mimo wystarczającej mocy
    'divine_failure' => ['from' => 46, 'to' => 75],

    // Tabela 7-6 — efekty uboczne Dhar, osobne zakresy dla obu tradycji
    'dark_side_effects' => [
        'chaos' => [5 => 'Alergia', 15 => 'Deformacja', 25 => 'Drgawki', 40 => 'Mutacja', 50 => 'Niechęć', 65 => 'Obłęd', 70 => 'Odór', 80 => 'Osłabienie', 90 => 'Ułomność', 100 => 'Wstręt'],
        'necromancy' => [10 => 'Alergia', 20 => 'Deformacja', 35 => 'Drgawki', 45 => 'Niechęć', 50 => 'Obłęd', 60 => 'Odór', 70 => 'Osłabienie', 80 => 'Trupi wygląd', 90 => 'Ułomność', 100 => 'Wstręt'],
    ],
];
