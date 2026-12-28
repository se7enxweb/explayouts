# Layout-Änderungen von einem anderen Server

Englisch: [several-servers.md](several-servers.md)

Exponential hält das Layout jeder Seite in einem Cache. Beim Veröffentlichen wird der Cache des Servers geleert, auf dem
veröffentlicht wurde. Diese Seite ist für Websites, bei denen ein Layout auch an anderer Stelle geändert werden kann:

- **mehrere Exponential-Server mit einer Datenbank**, jeder mit eigenem `var`-Verzeichnis, oder
- **eine Exponential Platform, die die Layouts bearbeitet**, und zwar in den Tabellen von Exponential.

Jeder Server sucht in der Datenbank nach solchen Änderungen und leert dann dieselben Caches wie beim Veröffentlichen: die
für die Seiten gefundenen Layouts und die Cache-Blöcke des Seitenlayouts. Es muss nichts installiert oder eingerichtet
werden, auch kein Cronjob. Eine Änderung ist nach etwa zwei Sekunden sichtbar, beim nächsten Seitenaufruf auf dem
jeweiligen Server.

Nach dem Veröffentlichen in einer Exponential Platform erledigt außerdem einer der Exponential-Server, was in Exponential
auf das Veröffentlichen folgt: Er schaltet die Regeln ein, die auf das Layout warten, und sendet die Ereignisse
`explayouts/layout/change` und `explayouts/rule/change` (darauf reagiert die Erweiterung `exp_proxy_purge`) sowie das
GraphQL-Ereignis `layout.publish`.

## Einstellungen

In `explayouts.ini`, zum Beispiel in `settings/override/explayouts.ini.append.php`:

```ini
[ServerSyncSettings]
CheckForChanges=enabled
CheckInterval=2
ServerName=
```

| Einstellung | Bedeutung |
|---|---|
| `CheckForChanges` | `enabled` (Standard) oder `disabled`. Bei `disabled` sucht dieser Server nicht nach Änderungen und teilt den anderen auch seine eigenen nicht mit. |
| `CheckInterval` | Sekunden zwischen zwei Abfragen der Datenbank, 1 bis 60. Standard: 2. |
| `ServerName` | Der Name dieses Servers, auf jedem Server ein anderer. Leer (Standard): der Hostname. Tragen Sie einen Namen ein, wenn der Hostname nach jedem Start neu ist, wie bei Containern: Jeder neue Name leert die Caches einmal. |

Leeren Sie nach einer Änderung den INI-Cache: `php bin/php/ezcache.php --clear-tag=ini`.

Soll die Funktion auf **allen** Servern einer Website abgeschaltet werden, während eine Exponential Platform die Layouts
weiter bearbeitet, dann schalten Sie sie überall ab und löschen danach die Zeile `explayouts_server_sync` aus der Tabelle
`ezsite_data`. Die Platform weiß dann, dass niemand ihre Änderungen liest.

## Die Adresse `explayouts/check_changes`

Optional. Ein Server sucht nach Änderungen, wenn eine Seite bei ihm aufgerufen wird. Auf einer Website mit wenigen
Besuchern würden die Regeln und Ereignisse nach dem Veröffentlichen in der Platform auf den nächsten Besucher warten. Die
Platform kann deshalb gleich nach dem Veröffentlichen diese Adresse jedes Exponential-Servers aufrufen:

```yaml
# Exponential Platform, config/packages/netgen_layouts.yaml
netgen_layouts:
    exponential_change_check_urls:
        - 'https://www.example.com/explayouts/check_changes'
```

- Bei mehreren Servern tragen Sie für jeden eine Adresse ein, die direkt zu ihm führt, nicht über den Load Balancer.
- Die Adresse braucht keine Anmeldung, nimmt keine Daten an und gibt keine heraus: Die Antwort ist immer
  `204 No Content`, ob es eine Änderung gab oder nicht. Häufige Aufrufe schaden nicht, die Datenbank wird trotzdem nur
  einmal je `CheckInterval` abgefragt.
- Antwortet ein Server nicht, schreibt die Platform eine Warnung in ihr Protokoll. Der Server findet die Änderung beim
  nächsten Seitenaufruf.

## So funktioniert es

- Eine Änderung ist eine Zeile in der Kernel-Tabelle `ezpending_actions`, geschrieben in derselben Transaktion wie die
  Änderung selbst: `explayouts_change` für jeden Server, `explayouts_once` für die Arbeit, die nur ein Server erledigt.
  Solange er daran arbeitet, heißt die Zeile `explayouts_once_claimed`; bricht er ab, übernimmt nach fünf Minuten ein
  anderer, nach drei Versuchen wird aufgegeben. Ein Ereignis kann in diesem Fall zweimal gesendet werden.
- Andere Teile von Exponential, die diese Tabelle nutzen (Indizierung, statischer Cache), lesen nur Zeilen ihrer eigenen
  Art.
- Jeder Server merkt sich die IDs der Zeilen, die er kennt, unter `var/<site>/explayouts/servers/` in einer Datei mit
  seinem Namen. Die Server dürfen sich das `var`-Verzeichnis teilen. Ihre Uhren müssen nicht übereinstimmen.
- Viele Änderungen auf einmal leeren die Caches nur einmal. Nur die neuesten 100 bis 200 Zeilen bleiben erhalten; ein
  Server, der länger ausgeschaltet war, leert seine Caches einmal, wenn er wieder da ist.
- Nachdem eine Datenbank aus einer Sicherung wiederhergestellt wurde, leeren Sie wie bisher die Caches jedes Servers:
  `php bin/php/ezcache.php --clear-all`.
- Zwischen zwei Abfragen der Datenbank liest eine Seite nur die Zeit einer Datei.
- Exponential Platform kann die INI-Dateien nicht lesen. Wie viele alte Versionen eines Layouts aufbewahrt werden
  (`[HistorySettings] KeepVersions`) und ob Kopien der Anzeige-Einstellungen geschrieben werden (`[ExtraFieldSettings]
  OlderServers`), steht deshalb auch in der Zeile `explayouts_shared_settings` von `ezsite_data`, als JSON. Eine
  geänderte Einstellung steht dort etwa eine Minute später, mit dem nächsten Seitenaufruf. Die Werte müssen auf allen
  Servern gleich sein. Mit `CheckForChanges=disabled` wird die Zeile nicht geschrieben; die Platform bewahrt dann jede
  Version auf, und die nächste Veröffentlichung in Exponential entfernt die ältesten.

## Wenn etwas nicht stimmt

Seiten werden immer ausgeliefert. Fehlt die Tabelle, darf der Datenbankbenutzer nicht schreiben oder ist die Festplatte
voll, steht **eine** Zeile in `error.log` („the check for layout changes of other servers …“). Der nächste Versuch folgt
nach zehn Sekunden, danach alle fünf Minuten, und eine weitere Zeile meldet, wenn es wieder funktioniert. Bis dahin ist eine Änderung von anderer
Stelle erst sichtbar, wenn die Caches ablaufen.

| Was Sie sehen | Was zu prüfen ist |
|---|---|
| Eine Änderung aus der Platform erscheint nicht in Exponential | `CheckForChanges` auf diesem Server, `error.log` und ob `ezsite_data` die Zeile `explayouts_server_sync` enthält. Sie entsteht beim ersten Seitenaufruf nach dem Update. |
| Die Platform lehnt das Veröffentlichen ab, weil eine Zuordnung wartet | In Exponential ist eine ältere Version dieser Erweiterung installiert, oder seit dem letzten Veröffentlichen wurde dort keine Seite aufgerufen. Rufen Sie eine Seite von Exponential auf und veröffentlichen Sie erneut. |
| Dateien alter Server unter `var/<site>/explayouts/servers/` | Sie stammen von früheren Hostnamen und können gelöscht werden. Setzen Sie `ServerName`. |
