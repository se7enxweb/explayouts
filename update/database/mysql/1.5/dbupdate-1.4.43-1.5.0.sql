--
-- explayouts 1.4.43 to 1.5.0, MySQL.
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
  block_id int(11) NOT NULL DEFAULT '0',
  id int(11) NOT NULL AUTO_INCREMENT,
  language_code varchar(20) NOT NULL DEFAULT '',
  modified int(11) NOT NULL DEFAULT '0',
  name varchar(255) NOT NULL DEFAULT '',
  outdated int(11) NOT NULL DEFAULT '0',
  source_hash char(40) NOT NULL DEFAULT '',
  value text,
  PRIMARY KEY ( id ),
  KEY idx_block_parameter_translation_block ( block_id ),
  UNIQUE KEY idx_block_parameter_translation_block_name_language ( block_id, name, language_code )
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4;

ALTER TABLE explayouts_layout ADD COLUMN main_language_code varchar(20) NOT NULL DEFAULT '' AFTER layout_type;

ALTER TABLE explayouts_rule ADD COLUMN activate_with_layout varchar(255) NOT NULL DEFAULT '' FIRST;
