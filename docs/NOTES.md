# Hinweise zur orgaMAX-API

Dokumentierte Abweichungen und Eigenheiten der offiziellen OpenAPI-Spec
(https://api.orgamax.de/openapi/documentation/, Kopie unter
[docs/OpenAPI/orgamax-openapi.json](OpenAPI/orgamax-openapi.json), Stand
12.10.2026), die beim SDK-Design berücksichtigt wurden.

## Authentifizierung

- Zweistufiger Flow: API-Key + API-Secret als **Basic-Auth** an
  `POST /auth/token` (Body: `{"ownershipId": "..."}`) liefert ein JWT, das als
  **Bearer-Token** für alle übrigen Routen dient.
- Die `ownershipId` stammt aus der Callback-URL der Erweiterung
  (Query-Parameter `iid`).
- Im SDK: `Client::fromCredentials($apiKey, $apiSecret, $ownershipId)` führt den
  kompletten Flow aus; `new Client($token)` nutzt ein vorhandenes Token.
- Scheitert der Token-Abruf, geht kein Request ohne Token hinaus. Fehlende oder
  abgelehnte Zugangsdaten und eine Antwort ohne Token enden als
  `TokenRequestException` (eine `UnauthorizedException`, Ursache in
  `getPrevious()`); Netz- und Serverfehler der Auth-Route kommen unverändert an.
  Nach einem 401 trotz Token meldet der Client diesen 401; warum die Erneuerung
  scheiterte, sagt `OwnershipTokenAuthentication::getLastError()`.

## Request-/Response-Konventionen

- **Request-Bodies sind flache Objekte** — die in der Spec teils angegebenen
  Wrapper (`{"article": {...}}`) bzw. `{meta, data}`-Envelopes für Requests
  widersprechen sämtlichen Spec-Beispielen und werden vom SDK nicht gesendet.
- **Antworten sind enveloped**: Einzelobjekte als `{"meta": {}, "data": {...}}`,
  Listen als `{"meta": {count, totalCount?, filter?}, "data": [...]}`.
  Create-/Update-Antworten liefern meist nur `{"meta": {}, "data": {"id": "90"}}`
  (im SDK: `ResourceResponse`); `POST /customer/` liefert dagegen den ganzen
  Kunden.
- Paginierung über `offset`, `limit`, `orderBy`, `desc`, `search`
  (Query-Parameter der `search()`-Methoden). Für `limit` nennt die Spec die
  Vorgabe 20 und **keinen Höchstwert**; die Grenze 250
  (`PagedEndpointAbstract::MAX_PAGE_SIZE`) setzt das SDK, sie ist nicht live
  belegt. `searchAll()` rechnet deshalb mit den gelieferten Einträgen: Kappt
  der Server, folgt eine weitere Seite.
- `meta.totalCount` führen laut Spec nur `article`, `customer`, `supplier`,
  `invoice`, `file` und `expense`. Ohne Gesamtzahl (`order`, `offer`,
  `deliveryNote`, `todo`) fragt `searchAll()` nach einer kurzen ersten Seite
  einmal nach, ob noch etwas kommt.
- **Nicht paginiert** sind `GET /tags`, `GET /user` und
  `GET /bookkeeping/getchartofaccounts`; `searchAll()` ruft sie genau einmal ab.
- IDs im Pfad kodiert das SDK als ein Segment; eine leere ID, `.` und `..`
  weist es vor dem Senden ab (`InvalidArgumentException`).

## Ergebnis von Schreibvorgängen

- **Jeder 2xx-Status gilt als ausgeführt.** Kehrt eine Schreibmethode normal
  zurück, hat orgaMAX den Vorgang angenommen. Ist die Antwort leer oder nicht
  lesbar, fehlen nur die Daten: Die Methode liefert `null`, `getData() === null`
  oder eine leere Liste, dazu eine Warnung im Log. Fehlende Daten sind kein Grund,
  den Vorgang zu wiederholen — den Stand liefert `get()` bzw. `search()`.
- Eine Ausnahme heißt: abgelehnt (4xx), oder der Ausgang ist offen (5xx,
  Verbindungsabbruch nach dem Senden). `InvalidArgumentException` heißt: nichts
  gesendet.
- `PUT /invoice/{id}/lock` ist laut Spec nicht umkehrbar; der Client wiederholt
  den Aufruf nicht von selbst. Dasselbe gilt für `PUT /customer/{id}` und
  `PUT /supplier/{id}` mit Ansprechpartnern ohne `id`, denn die werden dabei
  angelegt.
- **Lesefelder** (vergebene IDs, `balance`, `totalSales`, Summen, Zeitstempel)
  sendet das SDK beim Anlegen und Ändern nicht mit (`toWriteArray()` der
  Entity). Angebot und Auftrag senden nur die Felder ihrer Schreibschemata.
- **Feld leeren:** `null` in einer Entity heißt „nicht senden“. Die
  `update()`-Methoden nehmen als letzten Parameter `$overrides`; diese Werte
  gehen unverändert in den Body, auch `null` und `''`. Welcher der beiden ein
  Feld bei orgaMAX leert, sagt die Spec nicht (offen, live zu klären).

## Inkonsistenzen der Spec

- **Statuscodes** variieren ohne erkennbares System: Create liefert je nach
  Ressource 200 (`expense`, `todo`, Settings) oder 201 (`article`,
  `customer`, `supplier`, `file/upload`, `offer`); Update liefert 200 oder 204
  (`PUT /expense/{id}`, `PUT /setting/deliveryCondition/{id}`). `POST /order/`
  war bis 07/2026 mit 200 dokumentiert, seit der Spec vom 12.10.2026 mit 201.
  Das SDK nimmt bei Schreibvorgängen deshalb jeden 2xx an (siehe oben).
- `POST /offer/` und `PUT /offer/{id}` antworten laut Spec mit `OfferData`, das
  `data` als **Liste** führt. Das SDK liest diese Form, den üblichen Envelope und
  das Angebot ohne Envelope.
- `POST /order/` kennt laut `OrderCreateData` **kein `notes`** (anders als
  `POST /offer/`), und `GET /order` führt laut `OrderListData` keine Notiz; sie
  steht nur im Einzelabruf. Das SDK sendet `notes` weiter mit, wenn es gesetzt
  ist. Ob orgaMAX das Feld speichert, ist nicht live geprüft — wer einen Auftrag
  darüber wiederfinden will, nimmt ein belegtes Feld (`introductionText`,
  `conclusionText`) und prüft Kandidaten über `get()`.
- `PUT /expense/{id}` zeigt im Beispiel Felder, die im Schema fehlen
  (`fileIds`, `priceKind`, `totalGross`, `tags` als Liste, je Position `orderId`,
  `vatDefaultRate`, `vatOption`, `allowedVatRates`). Die Positionsfelder bildet
  das SDK nicht ab, sie gehen nur über `$overrides`.
- `PayCondition.isDefault` steht nur in den Beispielen der Schreibrouten, das
  Schema führt `isBasic`.
- `PUT /customer/{id}` (Spec vom 12.10.2026): Nur gesendete Felder ändern sich.
  `customerDefaultAddress` ersetzt die gespeicherte Adresse ganz — beide
  Adressen mit `id` senden; ohne `id` entsteht eine neue, leere Adresse.
- **Trailing Slashes** sind uneinheitlich (`POST /article/` mit,
  `POST /supplier` ohne). Das SDK folgt der Spec buchstabengetreu.
- `PUT /setting/payCondition/` trägt die ID **im Body**, nicht im Pfad.
- `POST /todo/message/{id}` **löscht** eine To-do-Message (trotz POST).
- `GET /todo/{id}` liefert die **Messages** eines To-dos, nicht das To-do.
- `GET /invoice/{id}/download` ist deprecated → `GET /invoice/document/{id}`.
- Tippfehler in der Spec, die reale Feldnamen sein können und daher im SDK
  beibehalten wurden: `mimetyp` (File), `tenantd` (TodoMessage),
  `documenthPath` (Invoice-Lock; das SDK mappt vorsorglich auch
  `documentPath`). `lastNAme` (ContactPersons) liest das SDK als `lastName`;
  geschrieben wird `lastName` wie in den Beispielen. Schema-Namen wie `Micellaneous` und Enum-Werte wie
  `accept` (statt `accepted`) stammen ebenfalls aus der Spec.
- Datumsfelder werden als Strings im Format `Y-m-d` geschrieben (z. B.
  `InvoicePayment.date`); reine Lese-Timestamps (`createdAt`, `updatedAt`,
  `sentAt`, `recordDate`) hydratisiert das SDK zu `DateTime`.
- `InvoicePayment` prüft vor dem Senden: `amount` größer 0, `type` aus
  `PaymentType`, `date` ein Kalendertag im Format `Y-m-d`.
- Kennt ein Enum des SDK einen gelieferten Wert nicht (der Listenfilter für
  Rechnungen nennt etwa `dunned`, das Zustandsschema nicht), liefert der Getter
  `null` und die Hydration läuft weiter. `getRawEnumValue('state')` gibt den
  Wert, wie die API ihn geschickt hat, und trennt damit „kein Wert“ von
  „unbekannter Wert“.

## Felder außerhalb der Spec

Die Entities bilden ausschließlich dokumentierte Felder ab; alles andere geht
bei der Hydration verloren. Wo eine Anwendung auf undokumentierte Felder
angewiesen ist (z. B. die freigeschalteten API-Zugriffe eines Mandanten),
liefert `Settings\AccountSettingEndpoint::raw()` die Antwort unverändert als
Array.

## Transport

`Client` akzeptiert als letzten Konstruktorparameter einen vorkonfigurierten
Guzzle-Client (Tests mit `MockHandler`, Proxy, eigene Timeouts). Die Ziel-URL
baut der Client vollständig selbst (`baseUrl` + `/openapi` + Pfad) — eine
`base_uri` am injizierten Transport ist nicht nötig und wird nicht ausgewertet.
