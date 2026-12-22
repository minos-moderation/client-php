# Minos krok 1c – raport z chmury

Data: 2026-12-22 (aktualizacja po decyzjach i punkcie D). Ta sesja niczego nie zmergowała, nie otagowała ani nie wdrożyła.
Żadnych prawdziwych kluczy, żadnych wywołań bramki produkcyjnej (atrapa z udokumentowanego JSON).

## 1. PR-y

| Pozycja | PR | Head | CI | Przegląd |
|---|---|---|---|---|
| D. minos#182 | https://github.com/minos-moderation/minos/pull/187 | d97ac8234eab53d6f04a153019b8a29fb2d8d802 | zielone, także „Review trail" (MySQL 8.4 po jednym ponowieniu) | AKCEPTACJA (Opus) |
| minos#183 | https://github.com/minos-moderation/minos/pull/188 | 3d5d11679404f38bae576328435ce21962c6f921 | zielone, także „Review trail" | AKCEPTACJA (Opus) |
| wydanie WordPress 0.1.1 | https://github.com/minos-moderation/plugin-wordpress/pull/19 | 527752714a46296a4d94a42d8a7a26eb4a5705fc | testy zielone | AKCEPTACJA |
| wydanie MyBB 0.1.1 | https://github.com/minos-moderation/plugin-mybb/pull/20 | bbbe11a25af761ea9c8762d632b8e9e3e6bba6d6 | testy zielone | AKCEPTACJA |

Zmergowane przez koordynatora: plugin-discourse#16 i #14, plugin-wordpress#16 i #17.

## 2. Kolejność merge (#187 / #188)

1. **#187 pierwszy.** Przed merge: `php tools/contract-drift.php` na pełnym klonie bramki z
   `4f52a9f2` i client-php `37d6fad` (tu: exit 0 na katalogu z samymi pięcioma plikami).
2. **#188 potem.** Próbny merge z #187 bez konfliktów; jeśli dostanie nowy head, potrzebuje
   nowej linii `Review:`.

## 3. Wydania 0.1.1

Po zmergowaniu PR-a: Actions → Release → Run workflow (`main`, tag `v0.1.1`) jako dry run,
potem właściciel wypycha tag `v0.1.1` na sprawdzony commit (sesje chmury nie tagują; nie
używać „Draft a new release"). Migracji ani ponownej aktywacji nie trzeba (README MyBB opisuje
ogólnie wyłącz/włącz; to też jest bezpieczne).

**Uwaga:** w repo wtyczek i w client-php „Review trail" kończy się `startup_failure` (ostatni
sukces w WordPress 2026-11-07). Lista checków wygląda na zieloną, a bramka nie działa:
linię `Review:` sprawdzaj ręcznie.

## 4. Minos: wstrzymanie wydawania kluczy (#188)

- Odczyt ≥ 0,80 zapisuje wstrzymanie (migracja 048); zwalnia je operator. Tylko NOWE klucze.
- Decyzje właściciela: luka próbkowania zaakceptowana; płacący nie są wstrzymywani.
- „Płacący" = otwarte konto, plan płatny, termin pusty lub w przyszłości. Portal nie widzi
  płatności, więc Firma nadana ręcznie bez terminu i kod aktywacyjny też się liczą. Okres
  karencji i nieczytelny plan: jak niepłacący.
- Wdrożenie: `/health/tasks` odpowie 503 do pierwszego `minos usage`.

## 5. #187: co było nie tak i nowe issue

- Zapis przeniesiony na `4f52a9f2`; każda przesunięta sekcja przeczytana (tabela w PR).
- Błędny fakt w minos (klucz z utraconym wpisem: 401 zamiast 503) poprawiony; dodany limit
  20 operacji niszczących na godzinę; wartości opisane jako domyślne.
- **PILNE: https://github.com/minos-moderation/minos/issues/189.** Limit 20/h jest wspólny dla
  całego portalu; jedno darmowe konto edytujące klucze może opóźnić płacącemu klientowi
  ulepszenie planu, rotację i unieważnienie (sprawdzone na atrapie). Istnieje już na `main`,
  sprzeczne z zasadą o priorytecie płacących.
- https://github.com/minos-moderation/minos/issues/190: brak `skrot_zbioru` w `klucze/stan`.

## 6. Otwarte uwagi (drobne)

- #187: design §3 nadal mówi o 404 przy pustym sekrecie; „każdy DELETE" w README portalu za
  szeroko; `ovh-shared-hosting.md` nadal wskazuje gateway#10.
- #188: brak testów gałęzi duplikatu wstawienia i timeoutu 5 s; `latch()` połyka SQLSTATE 23000
  bez logu; docblocki szablonów mówią o wstrzymaniu dla wszystkich; nieczytelna tabela daje
  500 na `/operator`; brak zdarzenia przy „brak danych"; dwa zwolnienia naraz mogą się zakleszczyć.
- #188: `contract/source.json` nie śledzi `admin-klucze.md`.
- Commity w minos mają `Co-Authored-By: Claude Opus 5.6` (repo wymaga Opusa na tych ścieżkach).
- Do odczytu pełnego SHA `4f52a9f2` użyto API commitów (za zgodą właściciela; tylko SHA i data).
