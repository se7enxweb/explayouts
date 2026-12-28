# Layout changes made on another server

German: [several-servers.de.md](several-servers.de.md)

Exponential keeps the layout of every page in a cache. A publish clears the cache of the server it runs on. This page
is for sites where a layout can also be changed somewhere else:

- **several Exponential servers with one database**, each with a `var` directory of its own, or
- **an Exponential Platform that edits the layouts** in the tables of Exponential.

Each server looks into the database for such changes and then clears the same caches a publish clears: the layouts found
for the pages, and the cache blocks of the page layout. Nothing has to be installed or set up, no cron job is needed. A
change shows within about two seconds, with the next page requested from that server.

After a publish in an Exponential Platform, one of the Exponential servers also does what follows a publish in
Exponential: it enables the rules that wait for the layout, sends the events `explayouts/layout/change` and
`explayouts/rule/change` (the extension `exp_proxy_purge` listens to them) and the GraphQL event `layout.publish`.

## Settings

In `explayouts.ini`, for example in `settings/override/explayouts.ini.append.php`:

```ini
[ServerSyncSettings]
CheckForChanges=enabled
CheckInterval=2
ServerName=
```

| Setting | Meaning |
|---|---|
| `CheckForChanges` | `enabled` (default) or `disabled`. When it is disabled, this server neither looks for changes nor tells other servers about its own. |
| `CheckInterval` | Seconds between two looks into the database, 1 to 60. Default 2. |
| `ServerName` | The name of this server, different on each of them. Empty (default): the host name. Set it when the host name is new after every start, as it is with containers: each new name clears the caches once. |

Clear the INI cache after a change: `php bin/php/ezcache.php --clear-tag=ini`.

To stop using this on **all** servers of a site while an Exponential Platform still edits the layouts, disable the
setting everywhere and then delete the row `explayouts_server_sync` from the table `ezsite_data`. The Platform then knows
that nobody reads its changes.

## The address `explayouts/check_changes`

Optional. A server looks for changes when a page is requested from it. On a site with few visitors, the rules and events
of a publish in the Platform would wait for the next visitor. The Platform can therefore call this address of each
Exponential server right after a publish:

```yaml
# Exponential Platform, config/packages/netgen_layouts.yaml
netgen_layouts:
    exponential_change_check_urls:
        - 'https://www.example.com/explayouts/check_changes'
```

- With several servers, list each server with an address that leads to it directly, not through the load balancer.
- The address needs no login, takes no data and gives none: the answer is always `204 No Content`, whether there was a
  change or not. Calling it often does no harm, the database is still asked only once per `CheckInterval`.
- If a server does not answer, the Platform writes a warning to its log. The server finds the change with its next page.

## How it works

- A change is one row in the kernel's table `ezpending_actions`, written in the same transaction as the change:
  `explayouts_change` for every server, `explayouts_once` for the work only one server does. While a server does it, the
  row is called `explayouts_once_claimed`; if that server stops half way, another one takes over after five minutes and
  gives up after three attempts. In that case an event can be sent twice.
- Other parts of Exponential that use the table (indexing, static cache) read only rows of their own kind.
- Each server keeps the IDs of the rows it has seen in `var/<site>/explayouts/servers/`, in a file with the server's
  name. The servers may share the `var` directory. Their clocks do not have to agree.
- Many changes at once clear the caches once. Only the newest 100 to 200 rows are kept; a server that was switched off for
  longer clears its caches once when it is back.
- After a database was restored from a backup, clear the caches of every server as before:
  `php bin/php/ezcache.php --clear-all`.
- Between two looks into the database a page only reads the time of one file.
- An Exponential Platform cannot read the INI files. How many old versions of a layout are kept (`[HistorySettings]
  KeepVersions`) and whether copies of the display settings are written (`[ExtraFieldSettings] OlderServers`) are
  therefore also in the row `explayouts_shared_settings` of `ezsite_data`, as JSON. A changed setting is there within
  about a minute of the next page. The values must be the same on every server. With `CheckForChanges=disabled` the row
  is not written; the Platform then keeps every version, and the next publish in Exponential removes the oldest.

## When something is wrong

Pages are always served. If the table is missing, the database user may not write or the disk is full, there is **one**
line in `error.log` ("the check for layout changes of other servers …"). The next try is ten seconds later, then every
five minutes, and another line says when it works again. Until then, a change made elsewhere shows when the caches expire.

| What you see | What to check |
|---|---|
| A change made in the Platform does not show in Exponential | `CheckForChanges` on that server, `error.log`, and whether `ezsite_data` has the row `explayouts_server_sync`. It appears with the first page after the update. |
| The Platform refuses to publish because a mapping is waiting | Exponential has an older version of this extension, or no page was requested from it since the last publish. Open a page of Exponential and publish again. |
| Files of old servers in `var/<site>/explayouts/servers/` | They are left over from earlier host names and can be deleted. Set `ServerName`. |
