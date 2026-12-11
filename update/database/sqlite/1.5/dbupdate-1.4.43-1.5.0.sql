--
-- explayouts 1.4.43 to 1.5.0, SQLite.
--
-- Adds the table explayouts_block_parameter_translation, which holds the
-- translations of block parameters, and the column
-- explayouts_layout.main_language_code, which names the language of the
-- values in explayouts_block_parameter.
-- Adds the column explayouts_rule.activate_with_layout, the identifier of
-- the layout whose publication enables a waiting rule.
--
-- Run it with  php extension/explayouts/bin/php/upgrade.php -s <siteaccess>
-- once per database. The script runs only the statements whose object is
-- still missing and then fills the main language of the existing layouts.
-- Running this file by hand a second time fails on the first statement,
-- because the table already exists.
--

CREATE TABLE explayouts_block_parameter_translation (
  block_id INTEGER(11) NOT NULL DEFAULT '0',
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  language_code varchar(20) NOT NULL DEFAULT '',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  name varchar(255) NOT NULL DEFAULT '',
  outdated INTEGER(11) NOT NULL DEFAULT '0',
  source_hash char(40) NOT NULL DEFAULT '',
  value text
);
CREATE INDEX idx_block_parameter_translation_block ON explayouts_block_parameter_translation ( block_id );
CREATE UNIQUE INDEX idx_block_parameter_translation_block_name_language ON explayouts_block_parameter_translation ( block_id, name, language_code );

ALTER TABLE explayouts_layout ADD COLUMN main_language_code varchar(20) NOT NULL DEFAULT '';

ALTER TABLE explayouts_rule ADD COLUMN activate_with_layout varchar(255) NOT NULL DEFAULT '';
