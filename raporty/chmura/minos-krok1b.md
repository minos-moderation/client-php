# Minos krok 1b – raport z chmury

Data: 2026-12-22. Ta sesja niczego nie zmergowała, nie otagowała ani nie wdrożyła.
Żadnych prawdziwych kluczy, żadnych wywołań bramki produkcyjnej.

## 1. PR-y (wszystkie drafty)

| Pozycja | PR | Head | CI | Przegląd |
|---|---|---|---|---|
| 1. drobiazgi client-php | https://github.com/minos-moderation/client-php/pull/25 | 5183248a16df76060f2d9bf656a0dda013270153 | zielone | AKCEPTACJA |
| 1. drobiazgi phpBB | https://github.com/minos-moderation/plugin-phpbb/pull/21 | ca9181d878915e44624a84d7c8ad4b65b39b457a | zielone | AKCEPTACJA |
| 2. F11 MyBB | https://github.com/minos-moderation/plugin-mybb/pull/18 | f88b68f48aae22ebf51a27d5647b4ec85d17e027 | zielone | AKCEPTACJA |
| 2. F11 WordPress | https://github.com/minos-moderation/plugin-wordpress/pull/16 | bd8ff4277d20215a92f611522cb8d6c682411a36 | **1 job czerwony** (WP 7.2) do czasu #17 | AKCEPTACJA |
| 2. naprawa WP 7.2 (dodatkowy) | https://github.com/minos-moderation/plugin-wordpress/pull/17 | 342a94306ce30f5a1b62780b1e4165121c136a29 | zielone | AKCEPTACJA |
| 2. F11 Discourse | https://github.com/minos-moderation/plugin-discourse/pull/14 | 4231ca648626ae9946058da43e8946d947256e1c | zielone | AKCEPTACJA |
| 3. minos#182 | https://github.com/minos-moderation/minos/pull/187 | 91c4a0d290c303b81eb51fc71b79f0ecebb40322 | testy zielone; „Review trail" czerwony | AKCEPTACJA z warunkiem |
| 3. minos#183 | brak PR | – | – | zatrzymane (pkt 3) |

F11 w MyBB, WordPress i Discourse nie wymagał zmian w zachowaniu: dodane testy i wiersze w tabelach.

## 2. Decyzje i kroki właściciela

1. **WordPress: najpierw zmergować #17, potem ponowić CI #16** (ponowne uruchomienie albo
   zamknięcie i otwarcie draftu). #17 to poprawka błędu spoza F11: na WordPress 7.2 zamaskowany
   komentarz z cudzysłowem lub apostrofem nie był publikowany (zostawał wstrzymany).
2. **minos#187, warunek przed merge:** `tools/contract-drift.php` na pełnym klonie bramki
   z `7dd42725` (client-php `37d6fad`), wynik wpisać w PR. Skróty `limity.md`, `dane-osobowe.md`
   i `konfiguracja.md` pochodzą jeszcze z `88bbc50`. Każde znalezisko = nowy head i nowy przegląd.
   PR dotyczy ścieżek, dla których repo żąda Opusa; kod napisał Sonnet, przegląd zrobił Opus.
3. **minos#183 zablokowane.** Potrzebna trasa `GET /api/v1/admin/klucze/obciazenie`
   (gateway#39 pkt 4) jest opisana tylko w `gateway/docs/admin-klucze.md`, którego nie wolno mi
   było czytać. Brakuje: skali `wykorzystanie`/`wypelnienie` (ułamek czy %), typów `okno*`,
   układu JSON, kodów błędów i odpowiedzi przy wyłączonym B2B; wdrożenie na produkcji
   niepotwierdzone. Nowe poświadczenie raczej niepotrzebne (nagłówek, który portal już wysyła).
   Do wyboru: zgoda na odczyt tej sekcji albo publikacja schematu w `api.md`/`public-api.v1.json`.
   Do ustalenia też: wstrzymywanie nowych kluczy przy ≥ 80% automatycznie czy ręcznie, które okno.
4. **Discourse #14** przesuwa też przypięty workflow `discourse/.github` (inaczej CI nie
   startuje, także na `main`). Repo chce takich zmian w osobnym PR: zostawić razem czy rozdzielić.
5. **Wersje (nic nie podniesione):** MyBB 0.1.1, WordPress 0.1.1, Discourse bez zmiany (0.1.0
   jeszcze bez tagu).
6. Za Twoją zgodą otworzyłem issue na reguły R1–R7:
   https://github.com/minos-moderation/plugin-mybb/issues/19,
   https://github.com/minos-moderation/plugin-wordpress/issues/18,
   https://github.com/minos-moderation/plugin-discourse/issues/15.
   Te trzy pluginy nie mają jeszcze zgłoszeń ani zgody (R1–R7).

## 3. Otwarte uwagi (drobne)

- phpBB #21: wiersz F11 nie wymienia `3xx` jako błędu konfiguracji.
- WordPress #17: po aktualizacji ponownie dostarczony werdykt ze starą maską wstrzymuje
  komentarz (bezpiecznie); nazwa testu `testAMaskTooLongToStoreIsNeverWritten` nieaktualna.
- minos#187: README i docblock `Accounts.php` podają wartości jako bieżące, a bramka publikuje
  je jako domyślne. Pozycja strony produktowej z #182 (repo `homepage`) nie jest zrobiona.
- minos, przy okazji: portal nie wysyła `?skrot_zbioru=` do `klucze/stan` (gateway#92 pkt 3);
  nie sprawdzono, czy jest na to issue.
- Discourse: F11 udowodnione na atrapach w specach, bo CI przypina mock 0.2.0; test na mocku
  po przesunięciu pinu na 0.3.0 (wtedy potrzebne wiersze R1–R7).
- Lokalnie tylko PHP 8.3; 7.4 pokrywa CI.
