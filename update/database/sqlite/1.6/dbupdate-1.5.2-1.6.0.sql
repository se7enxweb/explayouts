--
-- explayouts 1.5 to 1.6, SQLite.
--
-- Adds the table explayouts_layout_version: one row for each published version
-- of a layout that a later publish replaced, with its zones, blocks and
-- collections as JSON (expLayoutsHistory). No existing table is changed.
--
-- Run it with  php extension/explayouts/bin/php/upgrade.php -s <siteaccess>
-- once per database. The script runs only the statements whose object is still
-- missing. Until then layouts are shown, edited and published as before, and no
-- old versions are kept.
--

CREATE TABLE explayouts_layout_version (
  archived INTEGER(11) NOT NULL DEFAULT '0',
  data LONGTEXT,
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  layout_created INTEGER(11) NOT NULL DEFAULT '0',
  layout_id INTEGER(11) NOT NULL DEFAULT '0',
  layout_identifier VARCHAR(255) NOT NULL DEFAULT '',
  name VARCHAR(255) NOT NULL DEFAULT '',
  published INTEGER(11) NOT NULL DEFAULT '0',
  version INTEGER(11) NOT NULL DEFAULT '0'
);
CREATE UNIQUE INDEX idx_layout_version_identifier_version ON explayouts_layout_version  ( layout_identifier, version );
