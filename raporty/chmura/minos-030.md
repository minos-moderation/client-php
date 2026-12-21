# Minos 0.3.0 – raport z chmury (krok 1 z 3)

Data: 2026-12-21 (aktualizacja po v0.3.0). Ta sesja niczego nie zmergowała ani nie otagowała.
Właściciel wydał client-php v0.3.0 (37d6fad) i zmergował plugin #18 (8279dd3).
Żadnego prawdziwego klucza, żadnego wywołania bramki produkcyjnej (tylko mock i atrapy).

## 1. PR-y i CI

| Pozycja | PR | Stan | Przegląd (`przeglad-bezpieczenstwa`) |
|---|---|---|---|
| #16 503 magazynu kluczy (kontrakt, mock, F11) | https://github.com/minos-moderation/client-php/pull/21 | draft, CI zielone (7.4, 8.3, skrypty) | AKCEPTACJA @ 0b72cd9 |
| #18 pułap B2B z gateway-facts | https://github.com/minos-moderation/client-php/pull/22 | draft, CI zielone | AKCEPTACJA @ 170cf84 |
| #17 zgłoszenia + wycofanie zgody (kontrakt, wektor, mock, R1–R7) | https://github.com/minos-moderation/client-php/pull/23 | draft, CI zielone; oparty na #21 | AKCEPTACJA @ 05c17a8 |
| 0.3.0 wpis CHANGELOG (zawiera #21, #22, #23) | https://github.com/minos-moderation/client-php/pull/24 | draft, CI zielone | AKCEPTACJA @ 7281e24 |
| plugin: reguła F11 | https://github.com/minos-moderation/plugin-phpbb/pull/18 | draft, CI 5/5 zielone | AKCEPTACJA @ 7339c37 |
| plugin: R1–R7 | https://github.com/minos-moderation/plugin-phpbb/pull/19 | draft; konflikt z main rozwiązany merge'em `4c8160d` (bez rebase), CI 5/5 zielone, 732 testy | AKCEPTACJA @ 0db41c3 (7 rund) + AKCEPTACJA delty konfliktu @ 4c8160d |
| plugin: lock v0.3.0, `^0.3`, wersja 0.2.0, e2e na mocku 0.3.0 | https://github.com/minos-moderation/plugin-phpbb/pull/20 | draft, oparty na #19 (po jego merge'u przekierować na main); CI 5/5 zielone @ a74949d, 744 testy (12 e2e) | AKCEPTACJA @ a74949d |

Pozycja plugin #18 jest zmergowana przez właściciela (8279dd3); client-php #21–#24: zob. v0.3.0.

Uwagi:
- Zadanie „Review trail" w PR-ach pluginu kończy się `startup_failure` na każdym headzie
  (także wcześniejszych). Nie wynika ze zmian; do sprawdzenia przez koordynatora.
- Lokalnie tylko PHP 8.3; 7.4 pokrywa CI.

## 2. Co musi zrobić właściciel (stan po v0.3.0)

1. Zmergować plugin #19, potem przekierować #20 na main i zmergować (lock jest przesunięty na tag v0.3.0 w #20).
2. Wydanie pluginu **0.2.0**: workflow Release na `main` (Actions → Release → Run workflow, tag
   `v0.2.0`, najpierw dry run), potem właściciel wypycha tag `v0.2.0` (sesje chmury nie tagują);
   CI zbuduje `minos-moderation-0.2.0.zip`. Sprawdzone: paczka nie zawiera testów ani mocka.
3. Do sprawdzenia: zadanie „Review trail" kończy się `startup_failure` w PR-ach pluginu
   (także na wcześniejszych headach); nie wynika ze zmian.

## 3. Instalacja pluginu na testowym phpBB (krok 2)

1. Pobierz ZIP z wydania albo zbuduj: `bash bin/build-zip.sh` (wynik w `build/`).
2. Rozpakuj do `ext/` forum tak, by istniał katalog `ext/minos/moderation/`.
3. ACP → Dostosuj → Zarządzaj rozszerzeniami → „Minos — moderacja postów" → Włącz.
   Aktualizacja: wyłącz, podmień pliki, włącz (migracje idą przy włączeniu).
4. ACP → Rozszerzenia → Minos → Ustawienia moderacji: adres bramki, klucz i sekret B2B
   (klucz tylko tu, nie w repozytorium). Adres webhooka dla operatora: `app.php/minos/webhook`
   (publiczny HTTPS na domenie forum). Włącz ocenę.
5. Zgodę na zgłoszenia (R3) zostaw WYŁĄCZONĄ przy pierwszym teście.

## 4. Decyzje podjęte (bezpieczna opcja) i do potwierdzenia

- Dostęp tylko do odczytu do `wergiliusz-hq/gateway` (za zgodą): pobrano wyłącznie
  `public-api.v1.json`, `gateway-facts.v1.json`, `docs/api.md`. Nic nie zapisano.
- Wektor `public-api.v1.json` wzięty bajt w bajt; jego `sha256` to skrót po `body`, nie `sha256sum` pliku.
- Eksport bramki nie zawiera trzech kodów magazynu kluczy (różnica opisana w kontrakcie i CHANGELOG).
- 503 magazynu kluczy dotyczą wszystkich czterech tras B2B; nigdy nie unieważniają klucza.
- F3 rozszerzone: wyłączony plugin nadal wysyła wycofanie zgody (R6).
- Brak kontrolki ACP do wycofania pojedynczego postu (zadeklarowane odstępstwo).
- Ukrycie całego tematu wielopostowego nie jest zgłaszane; tematu jednopostowego – tak.
- Zmiana klucza w ACP jest odmawiana, dopóki nie potwierdzono wycofania tekstów wysłanych pod
  starym kluczem; wyjątek: wycofanie odrzucone `401 brak_klucza` (operator bramy).
- Zmiany bramki z #18 mogły nie być jeszcze wdrożone; klient czyta `ponow_za_s`.

## 5. Otwarte uwagi (drobne, niezałatwione)

- Plugin #19: `drop_undeliverable` może zapomnieć wycofanie W1 przed usunięciem późniejszego
  raportu; wtedy samo W2 zwalnia blokadę klucza (opisane w R6 i README). Brak testu na „odpowiedź
  503 po odmowie nie zwalnia blokady".
- Plugin #19, znane: wyłączenie zgody i zmiana klucza w jednym zapisie, gdy blokada nie działa,
  kolejkuje wycofanie pod nowym kluczem.
- Client-php: drobne uwagi z przeglądów #21–#24 (m.in. „both routes" w README i docblocku Intake,
  luźne `assertEquals` w teście odtworzenia przykładów, wiersz R7 bez klauzuli „nie blokuje").
- Plugin #18: sformułowanie wiersza F11 vs F5b; test e2e na mocku dopiero po locku.

## 5a. Otwarte uwagi z PR #20 (drobne)

- `docs/development.md`: wiersz `tests/Report` nadal mówi o mocku 0.2.1 bez tras zgłoszeń; sekcja Releasing
  mówi, że `composer.json` ma `0.1.0`.
- Test e2e 503 na wycofaniu nie sprawdza, że klucz i blokada zmiany klucza zostały nietknięte; test 401
  nie sprawdza blokady przed samym 401 (sprawdza ją fałszywkowy `ReviewFixesTest`).
- Na dysku zostały katalogi `/tmp/minos-phpbb-e2e-*` z wcześniejszej wersji testu (nie z commita).
- Współdzielony `.git/config` klona pluginu został przez równoległe `composer` przepisany na obce
  repozytoria; przywrócono `origin`. Żaden plik w PR-ach z tego nie pochodzi.

## 6. Nie zrobione

- Sprawdzenie reguły #16 w pozostałych trzech pluginach (poza zakresem).
- Uruchomienie na PHP 7.4 lokalnie.
