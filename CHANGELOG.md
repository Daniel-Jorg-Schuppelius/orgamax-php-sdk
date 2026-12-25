# Änderungen

Was Aufrufer bemerken. Einzelheiten und Belege stehen in [docs/NOTES.md](docs/NOTES.md),
ältere Stände in den [Tags auf GitHub](https://github.com/daniel-jorg-schuppelius/orgamax-php-sdk/tags).

## 1.3.0 (2026-12-25)

### Voraussetzungen

- PHP 8.6 ist zugelassen.
- `php-api-toolkit` ab 2.14.
- Direkt genutzte Pakete und Erweiterungen (Guzzle, PSR, error-toolkit, ctype, json) sind
  deklariert.

### Schreiben

- Jeder 2xx-Status gilt als Erfolg. `null` oder eine leere Entity heißt „ausgeführt, Antwort
  nicht lesbar“ und steht als Warnung im Log. **Wer die ID braucht, liest nach und wiederholt
  nicht**, sonst entsteht der Vorgang doppelt.
- `lock()` und das Ändern von Kunden oder Lieferanten mit neuen Ansprechpartnern werden nicht
  mehr automatisch wiederholt.
- `addPayment()` verlangt einen endlichen Betrag über 0, eine bekannte Zahlungsart und ein
  Datum als `JJJJ-MM-TT`.
- Angebot und Auftrag kennen die Schreibfelder der Spezifikation, darunter
  `introductionText`, `conclusionText`, `title` und `validityDate`.
- Nur-Lese-Felder gehen nicht mehr mit hinaus. `update()` nimmt optional `$overrides`, um
  Felder ausdrücklich zu setzen oder zu leeren.
- Unterklassen, die `update()` überschreiben, müssen den neuen Parameter übernehmen.
- Eine leere ID, `.` und `..` werfen `InvalidArgumentException`; alle IDs werden kodiert.

### Lesen

- `searchAll()` endet auch auf Routen ohne Seiten und liest weiter, wenn der Server weniger
  Einträge liefert als verlangt. `getReturn()` liefert `false`, wenn `maxPages` das Ergebnis
  gekürzt hat.
- Einen unbekannten Enum-Wert liefert `getRawEnumValue()`.
- Listen ohne `data` in der Antwort sind leer statt ein Fehler.

### Anmeldung und Protokoll

- Eine abgelehnte oder leere Token-Antwort wirft `TokenRequestException`, eine Unterklasse
  von `UnauthorizedException`.
- `ownershipId`, E-Mail-Empfänger, Dateipfade und Dateiinhalte stehen nicht mehr im Log.
