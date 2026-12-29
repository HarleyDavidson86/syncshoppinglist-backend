# Einkaufsliste – Backend

Kleine REST-API für die Flutter-App „Einkaufsliste“ (Android, ggf. später Web). Plain PHP (>= 8.1), kein Framework,
keine Datenbank – die Einträge liegen in einer JSON-Datei.

## Einrichtung

1. API-Key erzeugen (mind. 32 Zeichen): `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`
2. `config.example.php` nach `config.php` kopieren und den Key eintragen –
   oder die Umgebungsvariable `SHOPPINGLIST_API_KEY` setzen (hat Vorrang).
3. Das Verzeichnis `data/` muss für den Webserver beschreibbar sein; die Datei wird automatisch angelegt.
4. Nur über HTTPS betreiben – der Key wird im Header `API-Key` übertragen.

**Apache:** in ein beliebiges Verzeichnis deployen, z. B. `/einkaufsliste` – die Basisadresse in der App ist dann
`https://example.org/einkaufsliste` (Pfade darunter: `/api/v1/…`). Liegt das Backend direkt in `/api`, ist die
Basisadresse `https://example.org`. Die `.htaccess` leitet alles über `index.php` und sperrt den direkten Zugriff auf andere Dateien.  
**Lokal:** `php -S localhost:8080 index.php`

## Endpunkte

| Methode  | Pfad                          | Body               | Antwort              |
|----------|-------------------------------|--------------------|----------------------|
| `GET`    | `/api/v1/shoppingitems`       | –                  | 200, Liste           |
| `POST`   | `/api/v1/shoppingitems`       | `{"name": "Milch"}`| 200, neuer Eintrag   |
| `GET`    | `/api/v1/shoppingitems/{id}`  | –                  | 200 / 404            |
| `PUT`    | `/api/v1/shoppingitems/{id}`  | `{"name": "Brot"}` und/oder `{"checked": true}` | 200 / 404 |
| `DELETE` | `/api/v1/shoppingitems/{id}`  | –                  | 204 / 404            |

Eintrag: `{"id": 1, "name": "Milch", "createDatetime": "2026-12-12 15:08:43", "checkedDatetime": null}` (Zeit in Europe/Berlin).

`checkedDatetime` ist der Zeitpunkt des Abhakens oder `null` (offen). Ihn setzt der Server, wenn `"checked": true`
gesendet wird; `false` macht den Eintrag wieder offen und verschiebt ihn ans Ende der Liste (in der App: nach oben). Beim `PUT` bleiben nicht gesendete Felder unverändert.
24 Stunden nach dem Abhaken entfernt der Server den Eintrag (ohne Cronjob: Abgelaufenes wird bei jeder Anfrage
ausgefiltert und beim nächsten Schreiben aus der Datei gelöscht).

Fehler: 400 (ungültiger Body), 401 (falscher Key), 404, 405 (falsche Methode), 413 (Body > 10 KB),
500 (Serverfehler, Details im PHP-Error-Log).

Beispiel:

```sh
curl -X POST -H "API-Key: $KEY" https://example.org/api/v1/shoppingitems -d '{"name": "Roter Wein"}'
```
