# Minos krok 1c – raport z chmury

Data: 2026-12-22. Ta sesja niczego nie zmergowała, nie otagowała ani nie wdrożyła.
Żadnych prawdziwych kluczy, żadnych wywołań bramki produkcyjnej (atrapa z udokumentowanego JSON).

## 1. PR-y (drafty)

| Pozycja | PR | Head | CI | Przegląd |
|---|---|---|---|---|
| A1. pin workflow Discourse | https://github.com/minos-moderation/plugin-discourse/pull/16 | 7234eef3364973b3ca90a8508712e746b02887a9 | zielone | AKCEPTACJA |
| A2. F11 Discourse (baza: gałąź #16) | https://github.com/minos-moderation/plugin-discourse/pull/14 | 1def0f91f12de58bae088c3d7ce6cc9124510297 | zielone | AKCEPTACJA |
| B+C. minos#183 | https://github.com/minos-moderation/minos/pull/188 | 60002fbdf10e35411556b9206bff100237822b40 | testy zielone; „Review trail" czerwony | AKCEPTACJA (Opus) |

## 2. Kolejność merge

1. Discourse #16, potem przekierować #14 na `main` (usunięcie gałęzi przy merge robi to samo)
   i zmergować. Drzewo #14 jest identyczne z wcześniej zaakceptowanym `4231ca6`.
2. minos #188 nie zależy od #187. Oba zmieniają `OperatorController.php`, `operator.php`,
   `portal/README.md` i `OperatorTest.php`; próbny merge nie dał konfliktów. Jeśli drugi
   w kolejności dostanie nowy head, potrzebuje nowej linii `Review:`.
   #187 nadal czeka na `contract-drift` (krok 1b).

## 3. Jak działa wstrzymanie (#188)

- Odczyt ≥ 0,80 zapisuje wstrzymanie (tabela `key_holds`, migracja 048), zwalnia je operator
  na `/operator` (kod z aplikacji, wpis audytu). Blokuje tylko wydanie NOWEGO klucza.
- Każde wydanie klucza robi świeży odczyt. Brak odczytu (503, timeout, null, limit 0): „brak
  danych", stan wstrzymania bez zmian, wydawanie dozwolone, o ile nic nie jest wstrzymane.
- Zwolnienie przy nadal ≥ 80% wraca od razu (strona operatora sama robi odczyt).
- Dodane ponad zlecenie: nowe wstrzymanie wysyła e-mail na `MINOS_OPERATOR_EMAIL` (same liczby).
- Wdrożenie: migracja idzie z wydaniem, brak nowych ustawień i zadań OVH. Po wdrożeniu
  `/health/tasks` odpowie 503 do pierwszego przebiegu `minos usage` (do ok. 1 h), chyba że
  uruchomisz go ręcznie.

## 4. Decyzje właściciela

1. **Luka próbkowania:** odczyt raz na godzinę (w `minos usage`) oraz przy wydaniu klucza i na
   stronie operatora. Bramka podaje tylko bieżącą godzinę, więc przekroczenie 80% później
   w tej samej godzinie może nie zostawić wstrzymania. Zaakceptować albo poprosić bramkę
   o wynik poprzedniej godziny (można też ustawić `minos usage` na późną minutę, jeśli OVH pozwala).
2. Wstrzymanie obejmuje też konta, które właśnie zapłaciły za plan Firma, a nie mają klucza.
   Czy tak ma być?
3. Dwa równoległe wydania, oba z odczytem < 80%, przejdą oba (przyjęte).

## 5. Otwarte uwagi (drobne)

- #188: brak testu na własny odczyt przy wydaniu, na gałąź duplikatu wstawienia i na timeout 5 s;
  nieczytelna tabela wstrzymań daje 500 na `/operator`; brak zdarzenia w logu przy „brak danych";
  dwa jednoczesne zwolnienia mogą się zakleszczyć (stan zostaje poprawny). MySQL 8 sprawdzony
  tylko w CI.
- #188: `contract/source.json` nie śledzi `admin-klucze.md` (czytany na `4f52a9f2`).
- #188: commit ma `Co-Authored-By: Claude Opus 5.6` (repo wymaga Opusa na tych ścieżkach),
  inaczej niż stopka ze zlecenia sesji.
- „Review trail" w Discourse kończy się `startup_failure` (po stronie koordynatora).
- Z kroku 1b: WordPress #16 i #17 zmergowane, CI na `main` zielone.
