<?php

/*
 * Trafienia krytyczne — WFRP 2 ed., podręcznik główny, str. 138–140 (tabele 6-3 do 6-7).
 * Opisy efektów są streszczone; wszystkie modyfikatory i testy jak w podręczniku.
 */

$bleeding = 'Bez pomocy medycznej może się wykrwawić: na początku każdej swojej tury rzut k100, wynik 20 lub mniej = śmierć.';
$suddenDeath = 'Przy następnych trafieniach krytycznych obowiązuje Nagła Śmierć.';
$armour = fn (string $location): string => "Osłona {$location} spada o 1 PZ (naprawa: test rzemiosła (płatnerstwo)). "
    . 'Bez zbroi lub przy uproszczonych zasadach pancerzy zastosuj efekt nr 2.';
$drops = 'Upuszcza to, co trzymał w tej ręce, także tarczę, chyba że jest przypięta do przedramienia.';

return [
    // Tabela 6-3: górna granica rzutu k100 => numer efektu dla Wartości Krytycznej +1 … +10.
    'severity' => [
        10 => [5, 7, 9, 10, 10, 10, 10, 10, 10, 10],
        20 => [5, 6, 8, 9, 10, 10, 10, 10, 10, 10],
        30 => [4, 6, 8, 9, 9, 10, 10, 10, 10, 10],
        40 => [4, 5, 7, 8, 9, 9, 10, 10, 10, 10],
        50 => [3, 5, 7, 8, 8, 9, 9, 10, 10, 10],
        60 => [3, 4, 6, 7, 8, 8, 9, 9, 10, 10],
        70 => [2, 4, 6, 7, 7, 8, 8, 9, 9, 10],
        80 => [2, 3, 5, 6, 7, 7, 8, 8, 9, 9],
        90 => [1, 3, 5, 6, 6, 7, 7, 8, 8, 9],
        100 => [1, 2, 4, 5, 6, 6, 7, 7, 8, 8],
    ],

    // Lokacje trafienia (str. 133). Zakresy dotyczą odwróconych cyfr rzutu na trafienie.
    'locations' => [
        ['key' => 'head', 'label' => 'Głowa', 'from' => 1, 'to' => 15, 'table' => 'head'],
        ['key' => 'rightArm', 'label' => 'Prawa ręka', 'from' => 16, 'to' => 35, 'table' => 'arm'],
        ['key' => 'leftArm', 'label' => 'Lewa ręka', 'from' => 36, 'to' => 55, 'table' => 'arm'],
        ['key' => 'body', 'label' => 'Korpus', 'from' => 56, 'to' => 80, 'table' => 'body'],
        ['key' => 'rightLeg', 'label' => 'Prawa noga', 'from' => 81, 'to' => 90, 'table' => 'leg'],
        ['key' => 'leftLeg', 'label' => 'Lewa noga', 'from' => 91, 'to' => 100, 'table' => 'leg'],
    ],

    // Tabele 6-4 do 6-7: efekty od 1 do 10.
    'effects' => [
        'head' => [
            'Chwilowa utrata orientacji: w następnej turze tylko jedna akcja (bez akcji podwójnych).',
            'Zamroczenie: przez 1 rundę żadnych akcji.',
            'Rozcięta skóra, krew zalewa oczy: −10 do WW do zatamowania krwawienia.',
            'Wgnieciony hełm. ' . $armour('głowy'),
            'Pada na ziemię oszołomiony: przez 1 rundę wszystkie testy z −30. Musi wykonać akcję „wstawanie”.',
            'Cios w czoło, przyklęka: ogłuszony przez 1k10 rund.',
            "Cios w skroń, pada i traci przytomność na 1k10 minut. {$suddenDeath}",
            'Zmasakrowana twarz: pada, do pomocy medycznej bezbronny. Na początku każdej swojej tury rzut k100, '
                . 'wynik 20 lub mniej = śmierć z wykrwawienia. Po walce test Odporności, porażka = utrata oka.',
            'Roztrzaskana czaszka: śmierć na miejscu.',
            'Ścięta głowa: natychmiastowa śmierć.',
        ],
        'body' => [
            'Brak tchu: przez 1 rundę −20 do wszystkich testów i ataków.',
            'Cios w krocze: przez 1 rundę żadnych akcji.',
            'Złamane żebra: −10 do WW do udzielenia pomocy medycznej.',
            'Przecięta zbroja, rana piersi. ' . $armour('korpusu'),
            'Pada na ziemię bez tchu: przez 1 rundę wszystkie testy z −30. Musi wykonać akcję „wstawanie”.',
            'Porażony siłą ciosu: ogłuszony przez 1k10 rund.',
            "Krwotok wewnętrzny, po chwili pada na ziemię. {$bleeding} {$suddenDeath}",
            "Złamany kręgosłup: pada, do pomocy medycznej bezbronny. {$suddenDeath} "
                . 'Po walce test Odporności, porażka = paraliż od pasa w dół.',
            'Rozcięty brzuch: śmierć po kilku sekundach męczarni.',
            'Wypatroszony: natychmiastowa śmierć.',
        ],
        'arm' => [
            $drops,
            'Ręka drętwieje: bezwładna przez 1 rundę.',
            "Bolesny cios: dłoń bezwładna do pomocy medycznej. {$drops}",
            'Uszkodzony element zbroi. ' . $armour('ręki'),
            "Rana do kości: ramię bezwładne do pomocy medycznej. {$drops}",
            "Złamana ręka. {$drops} {$bleeding} {$suddenDeath}",
            "Zmiażdżona dłoń. {$drops} {$bleeding} {$suddenDeath} Po walce test Odporności, porażka = amputacja dłoni.",
            "Zmiażdżona ręka, wypuszcza wszystko (poza przypiętą tarczą). {$bleeding} {$suddenDeath} "
                . 'Po walce test Odporności, porażka = amputacja ręki.',
            'Ręka niemal odcięta, pada na ziemię: śmierć niemal natychmiastowa.',
            'Odrąbana ręka: śmierć.',
        ],
        'leg' => [
            'Utrata równowagi: w następnej turze tylko jedna akcja (bez akcji podwójnych).',
            'Utrata czucia w nodze: przez 1 rundę bez uników, −20 do Zręczności, Szybkość spada do 1.',
            'Przecięte ścięgna lub złamana kość: Szybkość spada do 1, bez uników, −20 do Zręczności.',
            'Przecięty pancerz. ' . $armour('nogi'),
            'Podcięty, pada na ziemię: przez 1 rundę wszystkie testy z −30. Musi wykonać akcję „wstawanie”.',
            "Rozerwane mięśnie i złamane kości: bezbronny. {$bleeding} {$suddenDeath}",
            "Zmasakrowana noga, pada na ziemię. {$bleeding} {$suddenDeath} "
                . 'Po walce test Odporności, porażka = amputacja stopy.',
            "Noga w strzępach: do pomocy medycznej bezbronny. {$suddenDeath} "
                . 'Po walce test Odporności, porażka = amputacja nogi.',
            'Przecięta tętnica udowa: śmierć po kilku chwilach.',
            'Odcięta noga: śmierć po kilku chwilach męczarni.',
        ],
    ],

    'permanentInjuries' => [
        'Utrata dłoni' => '−20 do testów wymagających obu rąk, bez broni dwuręcznej. Tarczę można przymocować do kikuta.',
        'Utrata ręki' => 'Jak utrata dłoni, ale nie można też używać tarczy.',
        'Utrata oka' => '−20 do US i testów związanych ze wzrokiem (zwłaszcza spostrzegawczości).',
        'Utrata stopy' => 'Szybkość o połowę, −20 do testów związanych z poruszaniem się (także uników).',
        'Utrata nogi' => 'Jak utrata stopy, ale w ogóle nie można unikać ciosów.',
    ],
];
