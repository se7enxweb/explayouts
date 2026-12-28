--
-- explayouts 1.5 to 1.6, PostgreSQL.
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

CREATE SEQUENCE IF NOT EXISTS explayouts_layout_version_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;
CREATE TABLE IF NOT EXISTS explayouts_layout_version (
  archived integer DEFAULT 0 NOT NULL,
  data text,
  id integer DEFAULT nextval('explayouts_layout_version_id_seq'::text) NOT NULL,
  layout_created integer DEFAULT 0 NOT NULL,
  layout_id integer DEFAULT 0 NOT NULL,
  layout_identifier character varying(255) DEFAULT ''::character varying NOT NULL,
  name character varying(255) DEFAULT ''::character varying NOT NULL,
  published integer DEFAULT 0 NOT NULL,
  version integer DEFAULT 0 NOT NULL
);
CREATE UNIQUE INDEX idx_layout_version_identifier_version ON explayouts_layout_version USING btree ( layout_identifier, version );

ALTER TABLE ONLY explayouts_layout_version ADD CONSTRAINT explayouts_layout_version_pkey PRIMARY KEY ( id );
