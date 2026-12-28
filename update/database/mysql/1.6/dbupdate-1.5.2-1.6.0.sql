--
-- explayouts 1.5 to 1.6, MySQL and MariaDB.
--
-- Adds the table explayouts_layout_version: one row for each published version
-- of a layout that a later publish replaced, with its zones, blocks and
-- collections as JSON (expLayoutsHistory).
--
-- Adds columns to three tables: the description of a layout; the view type and
-- the settings (visibility) of a collection item; the settings (visibility,
-- cache) and the two language flags of a block. A row without settings behaves
-- as before. The columns of explayouts_block come last: the extension uses the
-- new columns when they are there.
--
-- Run it with  php extension/explayouts/bin/php/upgrade.php -s <siteaccess>
-- once per database. The script runs only the statements whose object is still
-- missing. Until then layouts are shown, edited and published as before, without
-- old versions and without the new settings.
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

ALTER TABLE explayouts_layout ADD COLUMN description longtext;
ALTER TABLE explayouts_collection_item ADD COLUMN view_type varchar(255) NOT NULL DEFAULT '';
ALTER TABLE explayouts_collection_item ADD COLUMN config longtext;
ALTER TABLE explayouts_block ADD COLUMN translatable int(11) NOT NULL DEFAULT '1';
ALTER TABLE explayouts_block ADD COLUMN always_available int(11) NOT NULL DEFAULT '1';
ALTER TABLE explayouts_block ADD COLUMN config longtext;
