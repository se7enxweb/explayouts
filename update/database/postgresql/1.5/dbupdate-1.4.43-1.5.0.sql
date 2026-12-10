--
-- explayouts 1.4.43 to 1.5.0, PostgreSQL.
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

CREATE SEQUENCE IF NOT EXISTS explayouts_block_parameter_translation_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;
CREATE TABLE IF NOT EXISTS explayouts_block_parameter_translation (
  block_id integer DEFAULT 0 NOT NULL,
  id integer DEFAULT nextval('explayouts_block_parameter_translation_id_seq'::text) NOT NULL,
  language_code character varying(20) DEFAULT ''::character varying NOT NULL,
  modified integer DEFAULT 0 NOT NULL,
  name character varying(255) DEFAULT ''::character varying NOT NULL,
  outdated integer DEFAULT 0 NOT NULL,
  source_hash character(40) DEFAULT '' NOT NULL,
  value text
);
CREATE INDEX idx_block_parameter_translation_block ON explayouts_block_parameter_translation USING btree ( block_id );

CREATE UNIQUE INDEX idx_block_parameter_translation_block_name_language ON explayouts_block_parameter_translation USING btree ( block_id, name, language_code );

ALTER TABLE ONLY explayouts_block_parameter_translation ADD CONSTRAINT explayouts_block_parameter_translation_pkey PRIMARY KEY ( id );

ALTER TABLE explayouts_layout ADD COLUMN main_language_code character varying(20) DEFAULT ''::character varying NOT NULL;

ALTER TABLE explayouts_rule ADD COLUMN activate_with_layout character varying(255) DEFAULT ''::character varying NOT NULL;
