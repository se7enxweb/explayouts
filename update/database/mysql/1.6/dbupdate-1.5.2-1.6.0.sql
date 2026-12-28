--
-- explayouts 1.5 to 1.6, MySQL and MariaDB.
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
  archived int(11) NOT NULL DEFAULT '0',
  data longtext,
  id int(11) NOT NULL AUTO_INCREMENT,
  layout_created int(11) NOT NULL DEFAULT '0',
  layout_id int(11) NOT NULL DEFAULT '0',
  layout_identifier varchar(255) NOT NULL DEFAULT '',
  name varchar(255) NOT NULL DEFAULT '',
  published int(11) NOT NULL DEFAULT '0',
  version int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY idx_layout_version_identifier_version ( layout_identifier, version )
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4;
