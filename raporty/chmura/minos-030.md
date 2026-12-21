# Minos 0.3.0 – raport z chmury (krok 1 z 3)

Data: 2026-12-21. Nic nie zostało zmergowane ani otagowane. Żadnego prawdziwego klucza,
żadnego wywołania bramki produkcyjnej (tylko mock i atrapy).

## 1. PR-y i CI

| Pozycja | PR | Stan | Przegląd (`przeglad-bezpieczenstwa`) |
|---|---|---|---|
| #16 503 magazynu kluczy (kontrakt, mock, F11) | https://github.com/minos-moderation/client-php/pull/21 | draft, CI zielone (7.4, 8.3, skrypty) | AKCEPTACJA @ 0b72cd9 |
| #18 pułap B2B z gateway-facts | https://github.com/minos-moderation/client-php/pull/22 | draft, CI zielone | AKCEPTACJA @ 170cf84 |
| #17 zgłoszenia + wycofanie zgody (kontrakt, wektor, mock, R1–R7) | https://github.com/minos-moderation/client-php/pull/23 | draft, CI zielone; oparty na #21 | AKCEPTACJA @ 05c17a8 |
| 0.3.0 wpis CHANGELOG (zawiera #21, #22, #23) | https://github.com/minos-moderation/client-php/pull/24 | draft, CI zielone | AKCEPTACJA @ 7281e24 |
| plugin: reguła F11 | https://github.com/minos-moderation/plugin-phpbb/pull/18 | draft, CI 5/5 zielone | AKCEPTACJA @ 7339c37 |
| plugin: R1–R7 | https://github.com/minos-moderation/plugin-phpbb/pull/19 | draft, CI 5/5 zielone @ 0db41c3 | AKCEPTACJA @ 0db41c3 (po 7 rundach) |

Uwagi:
- Zadanie „Review trail" w PR-ach pluginu kończy się `startup_failure` na każdym headzie
  (także wcześniejszych). Nie wynika ze zmian; do sprawdzenia przez koordynatora.
- Lokalnie tylko PHP 8.3; 7.4 pokrywa CI.

## 2. Co musi zatwierdzić / otagować właściciel

1. Zmergować #21, #22, #23 po kolei albo samo #24 (zawiera wszystko; wtedy zamknąć #21–#23).
2. Otagować `v0.3.0` na commicie merge (ta sesja nie tworzy tagów):
   `git tag -a v0.3.0 -m v0.3.0 <commit>` i `git push origin v0.3.0`.
3. Dopiero po tagu: osobny PR pluginu przenosi `composer.json` na `^0.3`, lock na v0.3.0,
   podnosi `version`. Do tego czasu wiersze F11/R1–R7 w pluginie mają „0.3.0 (pending)",
   a testy używają atrap, nie mocka 0.3.0. Po locku dojdą testy e2e na mocku.
4. Zmergować plugin #18 i #19 (po locku albo przed nim; nie zależą od kodu klienta).
5. Propozycja wydania pluginu: **0.2.0** (nowa funkcja + migracja). Workflow Release na `main`
   (Actions → Release → Run workflow, tag `v0.2.0`, najpierw dry run), potem właściciel
   wypycha tag `v0.2.0`; CI buduje `minos-moderation-0.2.0.zip`.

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

## 6. Nie zrobione

- Sprawdzenie reguły #16 w pozostałych trzech pluginach (poza zakresem).
- Podniesienie locka pluginu (wymaga tagu v0.3.0).
- Testy e2e pluginu na mocku 0.3.0 (po locku).
- Uruchomienie na PHP 7.4 lokalnie.
